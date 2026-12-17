<?php

namespace App\Http\Requests\TaskMonitoring;

use Illuminate\Foundation\Http\FormRequest;

class SaveSubtaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $title = $this->route('subtask')
            ? ['sometimes', 'required', 'string', 'max:200']
            : ['required', 'string', 'max:200'];

        return [
            'title'   => $title,
            'is_done' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Subtask title is required.',
        ];
    }
}
