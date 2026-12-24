<?php

namespace App\Http\Requests\Subtask;

use App\Http\Requests\Task\CreateTaskRequest;

final class CreateSubtaskRequest extends CreateTaskRequest
{
    public function rules(): array
    {
        return array_merge(
            array_diff_key(parent::rules(), array_flip(['project_id', 'section_id'])),
            ['parent_task_id' => ['required', 'uuid']],
        );
    }
}
