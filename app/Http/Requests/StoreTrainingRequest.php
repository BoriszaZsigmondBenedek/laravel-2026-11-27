<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTrainingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'trainer' => ['required', 'string', 'max:100'],
            'starts_at' => ['required', 'date', 'after:now'],
            'duration' => ['required', 'integer', 'between:15,180'],
            'price' => ['required', 'integer', 'min:0'],
            'free_spots' => ['nullable', 'integer', 'between:0,50'],
        ];
    }

    public function messages(): array
    {
        return [
            'starts_at.after' => 'The training must start in the future.',
        ];
    }
}
