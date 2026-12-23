<?php

namespace App\Http\Requests\Task;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateTaskRequest extends FormRequest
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
            'task_id' => ['required', 'uuid'],
            'task_name' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'assignee_user_id' => ['sometimes', 'nullable', 'uuid'],
            'collaborator_user_ids' => ['sometimes', 'array', 'max:20'],
            'collaborator_user_ids.*' => ['required', 'uuid', 'distinct'],
            'clear_collaborators' => ['sometimes', 'boolean'],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'priority' => ['sometimes', 'in:LOW,MEDIUM,HIGH,URGENT'],
            'task_status' => ['sometimes', 'in:TODO,IN_PROGRESS,COMPLETED'],
            'section_id' => ['sometimes', 'uuid'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $fields = ['task_name', 'description', 'assignee_user_id', 'collaborator_user_ids',
                'start_date', 'due_date', 'priority', 'task_status', 'section_id'];
            if (! collect($fields)->contains(fn (string $field): bool => $this->exists($field))
                && ! $this->boolean('clear_collaborators')) {
                $validator->errors()->add('task', 'Provide at least one field to update.');
            }
            if ($this->boolean('clear_collaborators') && $this->exists('collaborator_user_ids')) {
                $validator->errors()->add('collaborator_user_ids', 'Use either collaborator_user_ids or clear_collaborators.');
            }
        });
    }
}
