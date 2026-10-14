<?php

namespace App\Http\Requests\Dtr;

use Illuminate\Foundation\Http\FormRequest;

class SaveScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'department_id'          => ['required', 'integer', 'exists:departments,id'],
            'month'                  => ['required', 'integer', 'between:1,12'],
            'year'                   => ['required', 'integer', 'between:2000,2100'],
            'entries'                => ['present', 'array', 'max:6000'],
            'entries.*.employee_id'  => ['required', 'integer'],
            'entries.*.work_date'    => ['required', 'date_format:Y-m-d'],
            'entries.*.shift_id'     => ['required', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'entries.max'         => 'A schedule can hold up to 6000 entries.',
            'department_id.exists' => 'The selected department does not exist.',
        ];
    }
}