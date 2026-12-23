<?php

namespace App\Http\Requests\Project;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('section_name'))) {
            $this->merge(['section_name' => trim($this->input('section_name'))]);
        }
    }

    public function rules(): array
    {
        return [
            'project_id' => ['required', 'uuid'],
            'section_id' => ['required', 'uuid'],
            'section_name' => ['required', 'string', 'max:120'],
        ];
    }
}
