<?php

namespace App\Http\Requests\Task;

use Illuminate\Foundation\Http\FormRequest;

final class CreateTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $changes = [];
        foreach (['task_name', 'description'] as $field) {
            if ($this->exists($field) && is_string($this->input($field))) {
                $changes[$field] = trim($this->input($field)) ?: null;
            }
        }
        foreach (['priority', 'task_status'] as $field) {
            if ($this->exists($field) && is_string($this->input($field))) {
                $changes[$field] = strtoupper(trim($this->input($field)));
            }
        }
        $this->merge($changes);
    }

    public function rules(): array
    {
        return [
            'project_id' => ['required', 'uuid'],
            'section_id' => ['required', 'uuid'],
            'task_name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'assignee_user_id' => ['nullable', 'uuid'],
            'collaborator_user_ids' => ['sometimes', 'array', 'max:20'],
            'collaborator_user_ids.*' => ['required', 'uuid', 'distinct'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => array_filter([
                'nullable', 'date_format:Y-m-d',
                $this->filled('start_date') ? 'after_or_equal:start_date' : null,
            ]),
            'priority' => ['sometimes', 'in:LOW,MEDIUM,HIGH,URGENT'],
            'task_status' => ['sometimes', 'in:TODO,IN_PROGRESS,COMPLETED'],
        ];
    }
}
