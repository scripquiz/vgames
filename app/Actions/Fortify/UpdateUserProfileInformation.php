<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

/**
 * Players may change their name, email and WhatsApp consent. Mobile number and
 * leaderboard name are changed by admins only.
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
        Validator::make($input, [
            'full_name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'whatsapp_opt_in' => ['nullable', 'boolean'],
        ])->validateWithBag('updateProfileInformation');

        $email = strtolower(trim($input['email']));
        $optIn = filter_var($input['whatsapp_opt_in'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $user->fill([
            'full_name' => trim($input['full_name']),
            'email' => $email,
            'whatsapp_opt_in' => $optIn,
        ]);

        if ($optIn && ! $user->getOriginal('whatsapp_opt_in')) {
            $user->whatsapp_opt_in_at = now();
        } elseif (! $optIn) {
            $user->whatsapp_opt_in_at = null;
        }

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
