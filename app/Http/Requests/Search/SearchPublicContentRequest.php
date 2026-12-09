<?php

namespace App\Http\Requests\Search;

use App\Actions\Search\SearchPublicContent;
use Illuminate\Foundation\Http\FormRequest;

class SearchPublicContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * The phrase to search: stripped of LIKE wildcards, possibly empty.
     */
    public function term(): string
    {
        $term = $this->validated('q');

        return SearchPublicContent::normalize(is_string($term) ? $term : '');
    }
}
