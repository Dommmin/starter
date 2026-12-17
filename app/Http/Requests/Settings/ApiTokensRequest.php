<?php

namespace App\Http\Requests\Settings;

use App\Models\Article;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The token screen and revoking: for accounts that write articles.
 */
class ApiTokensRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Article::class) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
