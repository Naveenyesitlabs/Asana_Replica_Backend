<?php

namespace App\Http\Requests\Admin;

use App\Services\Common\ModulePermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SetModulePermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->user_role === 'Administrator';
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:254'],
            'module' => ['required', Rule::in(ModulePermissions::MODULES)],
            'read' => ['required', 'boolean'],
            'write' => ['required', 'boolean'],
        ];
    }
}
