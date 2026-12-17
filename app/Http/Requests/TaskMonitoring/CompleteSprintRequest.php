<?php

namespace App\Http\Requests\TaskMonitoring;

use Illuminate\Foundation\Http\FormRequest;

class CompleteSprintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'target_sprint_id' => ['nullable', 'integer', 'exists:task_sprints,id'],
        ];
    }
}
