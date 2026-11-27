<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTrainingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'trainer' => ['sometimes', 'required', 'string', 'max:100'],
            'starts_at' => ['sometimes', 'required', 'date', 'after:now'],
            'duration' => ['sometimes', 'required', 'integer', 'between:15,180'],
            'price' => ['sometimes', 'required', 'integer', 'min:0'],
            'free_spots' => ['sometimes', 'required', 'integer', 'between:0,50'],
        ];
    }

    public function messages(): array
    {
        return [
            'starts_at.after' => 'The training must start in the future.',
        ];
    }
}
