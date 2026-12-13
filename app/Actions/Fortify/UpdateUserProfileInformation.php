<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\EmailRules;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

/**
 * Players may change their name and email. Mobile number and leaderboard name
 * are changed by admins only.
 */
class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {
        $input['email'] = strtolower(trim((string) ($input['email'] ?? '')));

        Validator::make($input, [
            'full_name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => EmailRules::for($user),
        ])->validateWithBag('updateProfileInformation');

        $email = strtolower(trim($input['email']));

        $user->fill([
            'full_name' => trim($input['full_name']),
            'email' => $email,
        ]);

        $emailChanged = $user->isDirty('email');
        if ($emailChanged && $user instanceof MustVerifyEmail) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged && $user instanceof MustVerifyEmail) {
            $user->sendEmailVerificationNotification();
        }
    }
}
