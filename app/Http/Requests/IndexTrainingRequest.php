<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexTrainingRequest extends FormRequest
{
    public const SORTABLE = ['id', 'name', 'starts_at', 'price', 'free_spots'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $sorts = array_merge(self::SORTABLE, array_map(fn ($f) => '-'.$f, self::SORTABLE));

        return [
            'search' => ['nullable', 'string', 'max:100'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'max_price' => ['nullable', 'integer', 'min:0'],
            'available' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'string', Rule::in($sorts)],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }
}
