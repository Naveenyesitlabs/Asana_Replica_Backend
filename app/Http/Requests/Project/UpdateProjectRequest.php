<?php

namespace App\Http\Requests\Project;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $changes = [];

        foreach (['project_name', 'description'] as $field) {
            if ($this->exists($field) && is_string($this->input($field))) {
                $value = trim($this->input($field));
                $changes[$field] = $field === 'description' && $value === '' ? null : $value;
            }
        }

        foreach (['default_view', 'visibility', 'project_status'] as $field) {
            if ($this->exists($field) && is_string($this->input($field))) {
                $changes[$field] = strtoupper(trim($this->input($field)));
            }
        }

        $this->merge($changes);
    }

    public function rules(): array
    {
        return [
            'project_id' => ['required', 'uuid'],
            'project_name' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'owner_workspace_member_id' => ['sometimes', 'required', 'uuid'],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'default_view' => ['sometimes', 'in:LIST,BOARD,CALENDAR'],
            'visibility' => ['sometimes', 'in:PRIVATE,WORKSPACE,TEAM'],
            'project_status' => ['sometimes', 'in:ON_TRACK,AT_RISK,OFF_TRACK,ON_HOLD,COMPLETED'],
        ];
    }
}
