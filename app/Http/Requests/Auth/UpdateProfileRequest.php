<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $fullName = $this->input('full_name');

        $this->merge([
            'full_name' => is_string($fullName) ? trim($fullName) : $fullName,
        ]);
    }

    public function rules(): array
    {
        return [
            'full_name' => ['sometimes', 'required', 'string', 'max:200'],
            'contact_number' => ['sometimes', 'nullable', 'string', 'max:20'],
            'designation' => ['sometimes', 'nullable', 'string', 'max:120'],
            'profile_picture' => ['sometimes', 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->exists('email')) {
                $validator->errors()->add('email', 'Email changes require a separate verification flow.');
            }
        });
    }
}
