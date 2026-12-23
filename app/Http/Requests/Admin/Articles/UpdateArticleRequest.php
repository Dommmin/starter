<?php

namespace App\Http\Requests\Admin\Articles;

use App\Data\Content\ArticleTranslationInputData;
use App\Models\Article;
use Illuminate\Foundation\Http\FormRequest;

class UpdateArticleRequest extends FormRequest
{
    /**
     * The route checks `update`; publishing any translation and changing a
     * published article, also back to a draft, additionally require `publish`.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $article = $this->route('article');

        if ($user === null || ! $article instanceof Article || ! $user->can('updateContent', $article)) {
            return false;
        }

        return ! $this->inputRules()->requestsPublication($this)
            || $user->can('publish', Article::class);
    }

    /**
     * `updated_at` is the version the form was loaded with (optimistic locking).
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var Article $article */
        $article = $this->route('article');

        return [
            'updated_at' => ['required', 'string', 'date'],
            ...$this->inputRules()->rules($this, $article->id),
        ];
    }

    public function coverMediaId(): ?int
    {
        return $this->inputRules()->coverMediaId($this->validated());
    }

    /**
     * New tag set, or null when the request does not send `tag_ids` (the
     * article keeps its tags).
     *
     * @return list<int>|null
     */
    public function tagIds(): ?array
    {
        return $this->has('tag_ids') ? $this->inputRules()->tagIds($this->validated()) : null;
    }

    /** Null when the form does not send the switch (module off). */
    public function commentsEnabled(): ?bool
    {
        return $this->has('comments_enabled') ? $this->boolean('comments_enabled') : null;
    }

    /**
     * @return array{id: int|null, part: int|null}|null
     */
    public function series(): ?array
    {
        return $this->inputRules()->series($this->validated());
    }

    /**
     * @return array<string, ArticleTranslationInputData>
     */
    public function translations(): array
    {
        return $this->inputRules()->toInput($this->validated());
    }

    public function expectedUpdatedAt(): string
    {
        return $this->string('updated_at')->toString();
    }

    private function inputRules(): ArticleInputRules
    {
        return app(ArticleInputRules::class);
    }
}
