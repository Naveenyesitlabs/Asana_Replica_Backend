<?php

namespace App\Http\Requests\Project;

use Illuminate\Foundation\Http\FormRequest;

class CreateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('project_name');
        $description = $this->input('description');
        $view = $this->input('default_view');
        $visibility = $this->input('visibility');

        $changes = [];

        if ($this->exists('project_name')) {
            $changes['project_name'] = is_string($name) ? trim($name) : $name;
        }
        if ($this->exists('description')) {
            $changes['description'] = is_string($description) ? (trim($description) ?: null) : $description;
        }
        if ($this->exists('default_view')) {
            $changes['default_view'] = is_string($view) ? strtoupper(trim($view)) : $view;
        }
        if ($this->exists('visibility')) {
            $changes['visibility'] = is_string($visibility) ? strtoupper(trim($visibility)) : $visibility;
        }

        $this->merge($changes);
    }

    public function rules(): array
    {
        return [
            'workspace_id' => ['required', 'uuid'],
            'project_name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'owner_workspace_member_id' => ['nullable', 'uuid'],
            'workspace_member_ids' => ['sometimes', 'array'],
            'workspace_member_ids.*' => ['required', 'uuid', 'distinct'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => array_filter([
                'nullable', 'date_format:Y-m-d',
                $this->filled('start_date') ? 'after_or_equal:start_date' : null,
            ]),
            'default_view' => ['sometimes', 'in:LIST,BOARD,CALENDAR'],
            'visibility' => ['sometimes', 'in:PRIVATE,WORKSPACE,TEAM'],
            'team_id' => ['nullable', 'uuid', 'required_if:visibility,TEAM', 'prohibited_unless:visibility,TEAM'],
        ];
    }
}
