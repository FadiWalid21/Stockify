<?php

namespace App\Http\Requests\Api\V1\Audit;

use Illuminate\Foundation\Http\FormRequest;

class ActivityLogIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],

            'event' => ['sometimes', 'nullable', 'string', 'max:100'],
            'module' => ['sometimes', 'nullable', 'string', 'max:100'],
            'user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],

            'subject_type' => ['sometimes', 'nullable', 'string', 'max:255'],
            'subject_id' => ['sometimes', 'nullable', 'integer', 'min:1'],

            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => [
                'sometimes',
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:date_from',
            ],

            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],

            'sort_by' => [
                'sometimes',
                'nullable',
                'in:occurred_at,event,module,actor_name,created_at',
            ],

            'sort_direction' => [
                'sometimes',
                'nullable',
                'in:asc,desc',
            ],
        ];
    }
}