<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'account_preferences' => ['sometimes', 'array:language,timezone,date_format', 'min:1'],
            'account_preferences.language' => ['sometimes', 'string', 'max:10'],
            'account_preferences.timezone' => ['sometimes', 'timezone'],
            'account_preferences.date_format' => ['sometimes', 'string', 'in:ISO,MM/DD/YYYY,DD-MM-YYYY,YYYY-MM-DD'],
            'notification_preferences' => ['sometimes', 'array:in_app,email', 'min:1'],
            'notification_preferences.in_app' => ['sometimes', 'array:assignment,mention,invitation,due_date', 'min:1'],
            'notification_preferences.in_app.assignment' => ['sometimes', 'boolean'],
            'notification_preferences.in_app.mention' => ['sometimes', 'boolean'],
            'notification_preferences.in_app.invitation' => ['sometimes', 'boolean'],
            'notification_preferences.in_app.due_date' => ['sometimes', 'boolean'],
            'notification_preferences.email' => ['sometimes', 'array:assignment,mention,invitation,due_date', 'min:1'],
            'notification_preferences.email.assignment' => ['sometimes', 'boolean'],
            'notification_preferences.email.mention' => ['sometimes', 'boolean'],
            'notification_preferences.email.invitation' => ['sometimes', 'boolean'],
            'notification_preferences.email.due_date' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if (! $this->exists('account_preferences') && ! $this->exists('notification_preferences')) {
                $validator->errors()->add('preferences', 'Provide account or notification preferences to update.');
            }
        });
    }
}
