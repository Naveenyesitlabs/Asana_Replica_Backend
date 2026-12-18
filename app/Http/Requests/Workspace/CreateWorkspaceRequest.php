<?php

namespace App\Http\Requests\Workspace;

use Illuminate\Foundation\Http\FormRequest;

class CreateWorkspaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('workspace_name');
        $description = $this->input('description');
        $type = $this->input('workspace_type');

        $this->merge([
            'workspace_name' => is_string($name) ? trim($name) : $name,
            'description' => is_string($description) ? (trim($description) ?: null) : $description,
            'workspace_type' => is_string($type) ? mb_strtoupper(trim($type)) : $type,
        ]);
    }

    public function rules(): array
    {
        return [
            'workspace_name' => ['required', 'string', 'max:150'],
            'workspace_type' => ['required', 'string', 'in:PERSONAL,TEAM'],
            'description' => ['nullable', 'string', 'max:5000'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }
}
