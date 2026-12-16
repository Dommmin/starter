<?php

namespace App\Http\Requests\Settings;

use App\Models\Article;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreApiTokenRequest extends FormRequest
{
    /** @var list<int> */
    public const array LIFETIMES = [30, 90, 365];

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->canUseContentApi()
            && $user->can('create', Article::class)
            && (! $this->boolean('publish') || $user->can('publish', Article::class));
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'days' => ['required', 'integer', Rule::in(self::LIFETIMES)],
            'publish' => ['required', 'boolean'],
        ];
    }
}
