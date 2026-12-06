<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use App\Rules\LeaderboardName;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Propaganistas\LaravelPhone\PhoneNumber;
use Propaganistas\LaravelPhone\Rules\Phone;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('vgames:make-super-admin {email : Email of an existing user to promote, or of the new account}')]
#[Description('Promote a user to super admin, or create a new super-admin account')]
class MakeSuperAdmin extends Command
{
    public function handle(): int
    {
        $this->callSilently('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);

        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::withTrashed()->where('email', $email)->first();

        if ($user === null) {
            $user = $this->createUser($email);

            if ($user === null) {
                return self::FAILURE;
            }
        }

        if ($user->trashed()) {
            $user->restore();
        }

        if (blank($user->leaderboard_name)) {
            $user->leaderboard_name = $this->askLeaderboardName($user);
        }

        $user->status = UserStatus::Approved;
        $user->approved_at ??= now();
        $user->email_verified_at ??= now();
        $user->save();

        $user->assignRole(Role::SuperAdmin->value);

        $this->components->info("{$user->email} is now a super admin. Set up 2FA from the admin profile page after logging in.");

        return self::SUCCESS;
    }

    private function createUser(string $email): ?User
    {
        $this->components->info("No account for {$email} yet, creating one.");

        $data = [
            'email' => $email,
            'full_name' => text('Full name', required: true),
            'mobile_e164' => text('Mobile number (international, e.g. +919876543210)', required: true),
            'country_code' => strtoupper(text('Country code (ISO, e.g. IN)', default: 'IN', required: true)),
            'password' => password('Password', required: true),
        ];

        $validator = Validator::make($data, [
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'full_name' => ['required', 'string', 'min:2', 'max:255'],
            'mobile_e164' => ['required', (new Phone)->international()->mobile(), 'unique:users,mobile_e164'],
            'country_code' => ['required', 'string', 'size:2'],
            'password' => ['required', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return null;
        }

        $data['mobile_e164'] = (new PhoneNumber($data['mobile_e164']))->formatE164();
        $data['privacy_accepted_at'] = now();

        return User::create($data);
    }

    private function askLeaderboardName(User $user): string
    {
        return text(
            'Leaderboard name',
            required: true,
            validate: function (string $value) use ($user): ?string {
                $validator = Validator::make(['name' => $value], ['name' => ['required', 'max:30', new LeaderboardName($user->id)]]);

                return $validator->fails() ? $validator->errors()->first('name') : null;
            },
        );
    }
}
