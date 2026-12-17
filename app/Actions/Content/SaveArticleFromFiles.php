<?php

namespace App\Actions\Content;

use App\Data\Content\ArticleTranslationInputData;
use App\Models\Article;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Create an article sent from outside the panel, or update the given one,
 * through the same actions as the editor. Unknown tag names are created; the
 * cover and the comments switch stay what the panel set.
 */
class SaveArticleFromFiles
{
    public function __construct(
        private readonly CreateArticle $create,
        private readonly UpdateArticle $update,
    ) {}

    /**
     * @param  array<string, ArticleTranslationInputData>  $translations  Keyed by locale.
     * @param  list<string>|null  $tagNames  Null keeps the current tags.
     * @param  array{id: int|null, part: int|null}|null  $series  Null keeps the current series.
     */
    public function handle(User $actor, ?Article $existing, array $translations, ?array $tagNames, ?array $series): Article
    {
        return DB::transaction(function () use ($actor, $existing, $translations, $tagNames, $series): Article {
            $tagIds = $tagNames === null ? null : array_map(fn (string $name): int => Tag::query()->firstOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => array_fill_keys(array_keys($translations), $name)],
            )->id, $tagNames);

            return $existing === null
                ? $this->create->handle($actor, null, $translations, $tagIds ?? [], null, $series)
                : $this->update->handle($existing, $actor, $existing->cover_media_id, $translations, array_keys($translations), (string) $existing->updated_at?->toIso8601String(), $tagIds, null, $series);
        });
    }
}
