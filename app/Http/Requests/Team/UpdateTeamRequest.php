<?php

namespace App\Http\Requests\Team;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->exists('team_name')) {
            $name = $this->input('team_name');
            $updates['team_name'] = is_string($name) ? trim($name) : $name;
        }

        if ($this->exists('description')) {
            $description = $this->input('description');
            $description = is_string($description) ? trim($description) : $description;
            $updates['description'] = $description === '' ? null : $description;
        }

        $this->merge($updates);
    }

    public function rules(): array
    {
        return [
            'team_id' => ['required', 'uuid'],
            'team_name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
