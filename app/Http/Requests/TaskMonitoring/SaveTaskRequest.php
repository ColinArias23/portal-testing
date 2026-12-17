<?php

namespace App\Http\Requests\TaskMonitoring;

use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $title = $this->isMethod('POST')
            ? ['required', 'string', 'max:200']
            : ['sometimes', 'required', 'string', 'max:200'];

        return [
            'title'           => $title,
            'description'     => ['nullable', 'string', 'max:5000'],
            'type'            => ['sometimes', Rule::in(Task::TYPES)],
            'status'          => ['sometimes', Rule::in(Task::STATUSES)],
            'priority'        => ['sometimes', Rule::in(Task::PRIORITIES)],
            'points'          => ['sometimes', 'integer', Rule::in(Task::POINTS)],
            'progress'        => ['sometimes', 'integer', 'between:0,100'],
            'estimated_hours' => ['sometimes', 'integer', 'between:0,999'],
            'start_date'      => ['nullable', 'date_format:Y-m-d'],
            'due_date'        => ['nullable', 'date_format:Y-m-d'],
            'assigned_to'     => ['nullable', 'integer', 'exists:employees,id'],
            'department_id'   => ['nullable', 'integer', 'exists:departments,id'],
            'sprint_id'       => ['nullable', 'integer', 'exists:task_sprints,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required'      => 'Title is required.',
            'assigned_to.exists'  => 'The selected assignee does not exist.',
            'sprint_id.exists'    => 'The selected sprint does not exist.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $start = $this->input('start_date');
            $due   = $this->input('due_date');

            if ($start && $due && $start > $due) {
                $v->errors()->add('due_date', 'Due date must be on or after the start date.');
            }
        });
    }
}
