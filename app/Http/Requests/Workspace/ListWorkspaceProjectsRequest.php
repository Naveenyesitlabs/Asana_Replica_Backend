<?php

namespace App\Http\Requests\Workspace;

use Illuminate\Foundation\Http\FormRequest;

class ListWorkspaceProjectsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'workspace_id' => ['required', 'uuid'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'project_status' => ['sometimes', 'in:ON_TRACK,AT_RISK,OFF_TRACK,ON_HOLD,COMPLETED'],
            'visibility' => ['sometimes', 'in:PRIVATE,WORKSPACE,TEAM'],
            'default_view' => ['sometimes', 'in:LIST,BOARD,CALENDAR'],
            'team_id' => ['sometimes', 'uuid'],
            'owner_user_id' => ['sometimes', 'uuid'],
            'archive_status' => ['sometimes', 'in:ACTIVE,ARCHIVED,ALL'],
            'sort_by' => ['sometimes', 'in:created_at,updated_at,project_name,start_date,due_date,project_status'],
            'sort_direction' => ['sometimes', 'in:asc,desc'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $changes = [];

        foreach (['project_status', 'visibility', 'default_view', 'archive_status'] as $field) {
            if ($this->exists($field) && is_string($this->input($field))) {
                $changes[$field] = strtoupper(trim($this->input($field)));
            }
        }

        foreach (['sort_by', 'sort_direction'] as $field) {
            if ($this->exists($field) && is_string($this->input($field))) {
                $changes[$field] = strtolower(trim($this->input($field)));
            }
        }

        if ($this->exists('search') && is_string($this->input('search'))) {
            $changes['search'] = trim($this->input('search'));
        }

        $this->merge($changes);
    }
}
