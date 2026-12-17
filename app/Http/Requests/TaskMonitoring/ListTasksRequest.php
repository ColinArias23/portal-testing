<?php

namespace App\Http\Requests\TaskMonitoring;

use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListTasksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'sprint'        => ['nullable', 'regex:/^(backlog|\d+)$/'],
            'status'        => ['nullable', Rule::in(Task::STATUSES)],
            'priority'      => ['nullable', Rule::in(Task::PRIORITIES)],
            'assigned_to'   => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'q'             => ['nullable', 'string', 'max:100'],
            'per_page'      => ['nullable', 'integer', 'between:1,500'],
        ];
    }
}
