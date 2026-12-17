<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('full_name')) {
            $fullName = $this->input('full_name');
            $this->merge(['full_name' => is_string($fullName) ? trim($fullName) : $fullName]);
        }
        if ($this->exists('email') && is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'full_name' => ['sometimes', 'required', 'string', 'max:200'],
            'contact_number' => ['sometimes', 'nullable', 'string', 'max:20'],
            'designation' => ['sometimes', 'nullable', 'string', 'max:120'],
            'profile_picture' => ['sometimes', 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'email' => ['sometimes', 'required', 'email', 'max:254', Rule::unique('users', 'email_normalized')->ignore($this->user()->getKey(), 'user_id')],
        ];
    }

}
