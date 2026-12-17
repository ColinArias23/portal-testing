<?php

namespace App\Http\Requests\TaskMonitoring;

use Illuminate\Foundation\Http\FormRequest;

class StartSprintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'start_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'end_at'   => ['nullable', 'date_format:Y-m-d\TH:i'],
        ];
    }

    public function messages(): array
    {
        return [
            'start_at.date_format' => 'Start must be a valid date and time.',
            'end_at.date_format'   => 'End must be a valid date and time.',
        ];
    }
}
