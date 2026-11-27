<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'training_id' => ['required', 'integer', 'exists:trainings,id'],
            'member_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:100'],
            'persons' => ['nullable', 'integer', 'between:1,4'],
        ];
    }
}
