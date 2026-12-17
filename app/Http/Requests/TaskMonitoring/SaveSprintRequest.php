<?php

namespace App\Http\Requests\TaskMonitoring;

use Illuminate\Foundation\Http\FormRequest;

class SaveSprintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $name = $this->route('sprint')
            ? ['sometimes', 'required', 'string', 'max:80']
            : ['nullable', 'string', 'max:80'];

        $department = $this->route('sprint')
            ? ['prohibited']
            : ['required', 'integer', 'exists:departments,id'];

        return [
            'name'          => $name,
            'department_id' => $department,
            'goal'          => ['nullable', 'string', 'max:500'],
            'start_at'      => ['nullable', 'date_format:Y-m-d\TH:i'],
            'end_at'        => ['nullable', 'date_format:Y-m-d\TH:i'],
        ];
    }

    public function messages(): array
    {
        return [
            'department_id.required' => 'Choose a department for the sprint.',
            'name.required'        => 'Sprint name is required.',
            'start_at.date_format' => 'Start must be a valid date and time.',
            'end_at.date_format'   => 'End must be a valid date and time.',
        ];
    }
}
