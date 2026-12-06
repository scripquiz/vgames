<?php

namespace App\Actions\Fortify;

use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Countries;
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
        $input['country'] = strtoupper(trim((string) ($input['country'] ?? '')));

        Validator::make($input, [
            'full_name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'country' => ['required', 'string', 'size:2', Rule::in(Countries::codes())],
            'mobile' => ['required', 'string', 'max:32', (new Phone)->countryField('country')->mobile()],
            'password' => $this->passwordRules(),
            'whatsapp_opt_in' => ['nullable', 'boolean'],
            'privacy' => ['accepted'],
        ], [
            'privacy.accepted' => 'You must accept the privacy policy and terms.',
        ])->validate();

        $mobile = (new PhoneNumber($input['mobile'], $input['country']))->formatE164();

        // Keyed as "mobile" so the error shows under the form field.
        Validator::make(['mobile' => $mobile], [
            'mobile' => [Rule::unique(User::class, 'mobile_e164')],
        ], [
            'mobile.unique' => 'This mobile number is already registered.',
        ])->validate();

        $optIn = filter_var($input['whatsapp_opt_in'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $user = new User([
            'full_name' => trim($input['full_name']),
            'email' => strtolower(trim($input['email'])),
            'password' => $input['password'],
            'mobile_e164' => $mobile,
            'country_code' => $input['country'],
            'whatsapp_opt_in' => $optIn,
            'whatsapp_opt_in_at' => $optIn ? now() : null,
            'privacy_accepted_at' => now(),
        ]);
        $user->status = UserStatus::Pending;
        $user->save();

        return $user;
    }
}
