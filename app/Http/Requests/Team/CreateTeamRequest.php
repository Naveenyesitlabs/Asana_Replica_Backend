<?php

namespace App\Http\Requests\Team;

use Illuminate\Foundation\Http\FormRequest;

class CreateTeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('team_name');
        $description = $this->input('description');

        $this->merge([
            'team_name' => is_string($name) ? trim($name) : $name,
            'description' => is_string($description) ? (trim($description) ?: null) : $description,
        ]);
    }

    public function rules(): array
    {
        return [
            'workspace_id' => ['required', 'uuid'],
            'team_name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
