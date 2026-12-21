<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreContactRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $guestOnly = $this->user() ? 'exclude' : 'required';

        return [
            'name' => [$guestOnly, 'string', 'max:120'],
            'email' => [$guestOnly, 'string', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }

    /** People never see this field, so only a bot fills it in. */
    public function isSpam(): bool
    {
        return $this->filled('leave_blank');
    }
}
