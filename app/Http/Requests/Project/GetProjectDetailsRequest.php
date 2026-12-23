<?php

namespace App\Http\Requests\Project;

use Illuminate\Foundation\Http\FormRequest;

class GetProjectDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['project_id' => ['required', 'uuid']];
    }
}
