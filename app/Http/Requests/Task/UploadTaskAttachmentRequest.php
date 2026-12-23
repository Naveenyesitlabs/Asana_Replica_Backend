<?php

namespace App\Http\Requests\Task;

use Illuminate\Foundation\Http\FormRequest;

final class UploadTaskAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'task_id' => ['required', 'uuid'],
            'attachment' => ['required', 'file', 'max:10240',
                'mimes:pdf,jpg,jpeg,png,webp,txt,csv,doc,docx,xls,xlsx,ppt,pptx',
                static function ($attribute, $value, $fail): void {
                    if ($value instanceof \Illuminate\Http\UploadedFile && $value->getSize() === 0) {
                        $fail('The attachment cannot be empty.');
                    }
                },
            ],
        ];
    }
}
