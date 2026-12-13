<?php

namespace App\Actions\Fortify;

use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Countries;
use App\Support\EmailRules;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Propaganistas\LaravelPhone\PhoneNumber;
use Propaganistas\LaravelPhone\Rules\Phone;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user. New users start as "pending"
     * until an admin approves them and assigns a leaderboard name.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        $input['email'] = strtolower(trim((string) ($input['email'] ?? '')));
        $input['email_confirmation'] = strtolower(trim((string) ($input['email_confirmation'] ?? '')));
        $input['country'] = strtoupper(trim((string) ($input['country'] ?? '')));

        Validator::make($input, [
            'full_name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => [...EmailRules::for(), 'confirmed'],
            'country' => ['required', 'string', 'size:2', Rule::in(Countries::codes())],
            'mobile' => ['nullable', 'string', 'max:32', (new Phone)->countryField('country')->mobile()],
            'password' => $this->passwordRules(),
            'privacy' => ['accepted'],
        ], [
            'email.confirmed' => 'The email addresses do not match.',
            'privacy.accepted' => 'You must accept the privacy policy and terms.',
        ])->validate();

        $mobile = null;

        if (filled($input['mobile'] ?? null)) {
            $mobile = (new PhoneNumber($input['mobile'], $input['country']))->formatE164();

            // Keyed as "mobile" so the error shows under the form field.
            Validator::make(['mobile' => $mobile], [
                'mobile' => [Rule::unique(User::class, 'mobile_e164')],
            ], [
                'mobile.unique' => 'This mobile number is already registered.',
            ])->validate();
        }

        $user = new User([
            'full_name' => trim($input['full_name']),
            'email' => strtolower(trim($input['email'])),
            'password' => $input['password'],
            'mobile_e164' => $mobile,
            'country_code' => $input['country'],
            'privacy_accepted_at' => now(),
        ]);
        $user->status = UserStatus::Pending;
        $user->save();

        return $user;
    }
}
