<?php

namespace App\Http\Requests\Task;

use Illuminate\Foundation\Http\FormRequest;

final class ListTasksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $changes = [];
        foreach (['task_status', 'priority'] as $field) {
            if ($this->exists($field) && is_string($this->input($field))) {
                $changes[$field] = strtoupper(trim($this->input($field)));
            }
        }
        foreach (['sort_by', 'sort_direction'] as $field) {
            if ($this->exists($field) && is_string($this->input($field))) {
                $changes[$field] = strtolower(trim($this->input($field)));
            }
        }
        if ($this->exists('search') && is_string($this->input('search'))) {
            $changes['search'] = trim($this->input('search'));
        }
        $this->merge($changes);
    }

    public function rules(): array
    {
        return [
            'project_id' => ['required', 'uuid'],
            'section_id' => ['sometimes', 'uuid'],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
            'assignee_user_id' => ['sometimes', 'uuid'],
            'assigned_to_me' => ['sometimes', 'boolean'],
            'task_status' => ['sometimes', 'in:TODO,IN_PROGRESS,COMPLETED'],
            'priority' => ['sometimes', 'in:LOW,MEDIUM,HIGH,URGENT'],
            'overdue' => ['sometimes', 'boolean'],
            'due_date_from' => ['sometimes', 'date_format:Y-m-d'],
            'due_date_to' => array_filter([
                'sometimes', 'date_format:Y-m-d',
                $this->filled('due_date_from') ? 'after_or_equal:due_date_from' : null,
            ]),
            'sort_by' => ['sometimes', 'in:position,task_name,due_date,priority,created_at'],
            'sort_direction' => ['sometimes', 'in:asc,desc'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->boolean('assigned_to_me') && $this->filled('assignee_user_id')) {
                $validator->errors()->add('assignee_user_id', 'Use either assignee_user_id or assigned_to_me.');
            }
        });
    }
}
