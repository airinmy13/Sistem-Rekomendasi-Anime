<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RecommendationsByGenresRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'genres' => ['required', 'string', 'max:200'],
            'exclude_id' => ['nullable', 'integer', 'min:1'],
            'exclude_title' => ['nullable', 'string', 'max:150'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:24'],
        ];
    }
}
