<?php

namespace App\Http\Requests;

use App\Models\Feedback;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'min:3', 'max:2000'],
            'category' => ['nullable', Rule::in(array_keys(Feedback::CATEGORIES))],
            'email' => ['nullable', 'email', 'max:255'],
            'page_url' => ['nullable', 'string', 'max:2048'],
        ];
    }
}
