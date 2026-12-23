<?php

namespace App\Http\Requests\Project;

use Illuminate\Foundation\Http\FormRequest;

class ArchiveRestoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('action'))) {
            $this->merge(['action' => strtoupper(trim($this->input('action')))]);
        }
    }

    public function rules(): array
    {
        return [
            'project_id' => ['required', 'uuid'],
            'action' => ['required', 'in:ARCHIVE,RESTORE'],
        ];
    }
}
