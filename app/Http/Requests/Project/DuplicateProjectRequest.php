<?php

namespace App\Http\Requests\Project;

use Illuminate\Foundation\Http\FormRequest;

class DuplicateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('project_name'))) {
            $this->merge(['project_name' => trim($this->input('project_name'))]);
        }
    }

    public function rules(): array
    {
        return [
            'source_project_id' => ['required', 'uuid'],
            'project_name' => ['sometimes', 'required', 'string', 'max:150'],
        ];
    }
}
