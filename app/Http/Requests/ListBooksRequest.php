<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListBooksRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'category' => ['sometimes', 'string', 'exists:categories,slug'],
            // decimal:0,2 aceita "20" e "20.50", mas recusa "1e3" e "10.999".
            'min_price' => ['sometimes', 'numeric', 'decimal:0,2', 'min:0'],
            'max_price' => [
                'sometimes', 'numeric', 'decimal:0,2', 'min:0',
                // Só quando min_price vem: sem ele, o gte do Laravel compara com null e reprova.
                Rule::when($this->filled('min_price'), ['gte:min_price']),
            ],
            'min_rating' => ['sometimes', 'integer', 'between:1,5'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
