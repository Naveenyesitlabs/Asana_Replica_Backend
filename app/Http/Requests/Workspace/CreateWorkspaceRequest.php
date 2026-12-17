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

        $this->merge([
            'workspace_name' => is_string($name) ? trim($name) : $name,
            'description' => is_string($description) ? (trim($description) ?: null) : $description,
        ]);
    }

    public function rules(): array
    {
        return [
            'workspace_name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }
}
