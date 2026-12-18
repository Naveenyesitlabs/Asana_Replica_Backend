<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class VerifyRegistrationEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->exists('email_verification_token') && $this->exists('token')) {
            $this->merge(['email_verification_token' => $this->input('token')]);
        }
    }

    public function rules(): array
    {
        return [
            'email_verification_token' => ['required', 'string', 'size:64', 'regex:/^[A-Za-z0-9]+$/'],
        ];
    }
}
