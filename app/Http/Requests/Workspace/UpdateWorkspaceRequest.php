<?php

namespace App\Http\Requests\Workspace;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWorkspaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('workspace_name') && is_string($this->input('workspace_name'))) {
            $this->merge(['workspace_name' => trim($this->input('workspace_name'))]);
        }

        if ($this->exists('description') && is_string($this->input('description'))) {
            $this->merge(['description' => trim($this->input('description')) ?: null]);
        }

        if ($this->exists('workspace_type') && is_string($this->input('workspace_type'))) {
            $this->merge(['workspace_type' => mb_strtoupper(trim($this->input('workspace_type')))]);
        }
    }

    public function rules(): array
    {
        return [
            'workspace_id' => ['required', 'uuid', 'exists:workspaces,workspace_id'],
            'workspace_name' => ['sometimes', 'required', 'string', 'max:150'],
            'workspace_type' => ['sometimes', 'required', 'string', 'in:PERSONAL,TEAM'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'logo' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }
}
