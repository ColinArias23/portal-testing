<?php

namespace App\Http\Requests\Dtr;

use Illuminate\Foundation\Http\FormRequest;

class StoreChangeOffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'work_date'   => ['required', 'date_format:Y-m-d'],
            'shift_id'    => ['required', 'integer', 'exists:dtr_shifts,id'],
            'reason'      => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Give a reason for the change-off.',
        ];
    }
}
