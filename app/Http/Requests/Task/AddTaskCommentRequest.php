<?php

namespace App\Http\Requests\Task;

use Illuminate\Foundation\Http\FormRequest;

final class AddTaskCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('comment_text'))) {
            $this->merge(['comment_text' => trim($this->input('comment_text'))]);
        }
    }

    public function rules(): array
    {
        return [
            'task_id' => ['required', 'uuid'],
            'comment_text' => ['required', 'string', 'max:5000',
                static function ($attribute, $value, $fail): void {
                    if (is_string($value) && $value !== strip_tags($value)) {
                        $fail('HTML is not allowed in comments.');
                    }
                },
            ],
        ];
    }
}
