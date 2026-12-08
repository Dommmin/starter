<?php

use App\Actions\Content\BuildArticleExtras;
use App\Models\Article;
use App\Models\ArticleCta;
use App\Models\ArticleTranslation;
use App\Models\Tag;

function ctaArticle(string $locale = 'en', ?Tag $tag = null): ArticleTranslation
{
    $article = Article::factory()->create();

    if ($tag !== null) {
        $article->tags()->attach($tag);
    }

    return ArticleTranslation::factory()->published(now()->subDay())->locale($locale)->create(['article_id' => $article->id]);
}

/** @param array<string, mixed> $attributes */
function ctaNamed(string $title, array $attributes = [], ?Tag $tag = null, array $locales = ['en']): ArticleCta
{
    $content = [];
    foreach ($locales as $locale) {
        $content[$locale] = ['title' => "{$title} {$locale}", 'text' => 'Text', 'button_label' => 'Go', 'url' => '/go'];
    }

    $cta = ArticleCta::factory()->create(['content' => $content, ...$attributes]);

    if ($tag !== null) {
        $cta->tags()->attach($tag);
    }

    return $cta;
}

function ctaTitle(ArticleTranslation $translation, bool $preview = false): ?string
{
    return app(BuildArticleExtras::class)->handle($translation->fresh(), null, 'Text', $preview)->cta?->title;
}

test('a tag match wins by order and the default is the fallback', function () {
    $tag = Tag::factory()->create();
    ctaNamed('Default', ['is_default' => true]);
    ctaNamed('Second', ['sort_order' => 2], $tag);
    ctaNamed('First', ['sort_order' => 1], $tag);
    ctaNamed('Off', ['sort_order' => 0, 'enabled' => false], $tag);

    expect(ctaTitle(ctaArticle(tag: $tag)))->toBe('First en')
        ->and(ctaTitle(ctaArticle()))->toBe('Default en')
        ->and(ctaTitle(ctaArticle(tag: Tag::factory()->create())))->toBe('Default en');
});

test('no box is shown without a match, a default or the language of the reader', function () {
    $tag = Tag::factory()->create();
    ctaNamed('English only', ['is_default' => true], $tag);

    expect(ctaTitle(ctaArticle('pl', $tag)))->toBeNull();

    ctaNamed('Both', ['sort_order' => 5], $tag, ['en', 'pl']);

    expect(ctaTitle(ctaArticle('pl', $tag)))->toBe('Both pl');
});

test('an article without boxes or in a preview has none', function () {
    expect(ctaTitle(ctaArticle()))->toBeNull();

    ctaNamed('Default', ['is_default' => true]);

    expect(ctaTitle(ctaArticle(), preview: true))->toBeNull();
});

test('deleting the matched tag leaves the article working', function () {
    $tag = Tag::factory()->create();
    ctaNamed('Tagged', tag: $tag);
    $translation = ctaArticle(tag: $tag);
    $tag->delete();

    $this->get("/articles/{$translation->slug}")->assertOk();
    expect(ctaTitle($translation))->toBeNull();
});
