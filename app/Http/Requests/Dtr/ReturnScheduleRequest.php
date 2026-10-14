<?php

namespace App\Http\Requests\Dtr;

use Illuminate\Foundation\Http\FormRequest;

class ReturnScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'remarks' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'remarks.required' => 'Tell the department head what needs to change.',
        ];
    }
}