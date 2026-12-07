<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BrowseAnimeRequest extends FormRequest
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
            'genre' => ['nullable', 'string', 'max:50'],
            'type' => ['nullable', 'string', 'max:30'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:24'],
            'sort' => ['sometimes', 'string', 'in:popular,score,newest'],
        ];
    }
}
