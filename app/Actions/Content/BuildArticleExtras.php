<?php

namespace App\Actions\Content;

use App\Data\Content\ArticleCtaData;
use App\Data\Content\ArticleExtrasData;
use App\Data\Content\ArticleLinkData;
use App\Data\Content\ArticleSeriesData;
use App\Data\Content\ArticleSeriesPartData;
use App\Data\Content\LeadMagnetOfferData;
use App\Enums\Module;
use App\Models\ArticleCta;
use App\Models\ArticleTranslation;
use App\Repositories\Content\ArticleRepository;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Services\Content\ArticleHeadings;
use App\Services\Content\ReadingTime;
use App\Services\Localization\LocalizationConfig;
use App\Services\Localization\LocalizedUrlGenerator;

/**
 * Reading time, update date, contents, series, related and neighbouring
 * articles, author switch and call to action of one article translation. Only articles visible in the
 * same language are listed.
 */
class BuildArticleExtras
{
    private const int RELATED = 3;

    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly SiteSettingsRepository $settings,
        private readonly ReadingTime $readingTime,
        private readonly ArticleHeadings $headings,
        private readonly LocalizationConfig $config,
        private readonly LocalizedUrlGenerator $urls,
    ) {}

    /**
     * A preview shows nothing that links elsewhere: the previewed article
     * may not be public.
     */
    public function handle(ArticleTranslation $translation, ?string $bodyHtml, ?string $bodyMarkdown, bool $preview = false): ArticleExtrasData
    {
        $display = $this->settings->articleDisplay();
        $minutes = $display['reading_time'] ? $this->readingTime->minutes($bodyHtml, $bodyMarkdown) : null;

        $headings = $display['toc'] ? $this->headings->of($bodyHtml, $bodyMarkdown) : [];

        $updatedAt = $display['updated_at'] ? $this->updatedAt($translation) : null;

        if ($preview) {
            return new ArticleExtrasData(readingMinutes: $minutes, headings: $headings, updatedAt: $updatedAt, showAuthor: $display['author']);
        }

        $related = [];
        if ($display['related']) {
            foreach ($this->articles->related($translation, self::RELATED) as $other) {
                $related[] = $this->link($other);
            }
        }

        $previous = $display['neighbours'] ? $this->articles->neighbour($translation, newer: false) : null;
        $next = $display['neighbours'] ? $this->articles->neighbour($translation, newer: true) : null;

        return new ArticleExtrasData(
            readingMinutes: $minutes,
            series: $this->series($translation),
            related: $related,
            previous: $previous === null ? null : $this->link($previous),
            next: $next === null ? null : $this->link($next),
            headings: $headings,
            cta: $this->cta($translation),
            updatedAt: $updatedAt,
            showAuthor: $display['author'],
        );
    }

    /**
     * Fixes made within a day of publication are not an update.
     */
    private function updatedAt(ArticleTranslation $translation): ?string
    {
        $published = $translation->published_at;
        $updated = $translation->updated_at;

        return $published !== null && $updated !== null && $updated->greaterThan($published->addDay())
            ? $updated->toIso8601String()
            : null;
    }

    /**
     * The first enabled box in the reader's language that shares a tag with
     * the article, otherwise the default one. A box that offers a material
     * nobody can get is left out of the choice, so the article falls back to
     * the next matching or the default box.
     */
    private function cta(ArticleTranslation $translation): ?ArticleCtaData
    {
        $locale = $translation->locale;
        $boxes = ArticleCta::query()->where('enabled', true)->with(['tags', 'leadMagnet.file'])->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (ArticleCta $cta): bool => isset($cta->content[$locale]))
            ->filter(fn (ArticleCta $cta): bool => $this->offersMaterial($cta));
        $tagIds = $translation->article->tags->modelKeys();

        $chosen = $boxes->first(fn (ArticleCta $cta): bool => array_intersect($cta->tags->modelKeys(), $tagIds) !== [])
            ?? $boxes->first(fn (ArticleCta $cta): bool => $cta->is_default);

        if ($chosen === null) {
            return null;
        }

        // A box that offers a material may have no address and no button label.
        /** @var array<string, string> $content */
        $content = $chosen->content[$locale];
        $magnet = $chosen->leadMagnet;

        return new ArticleCtaData(
            $content['title'],
            $content['text'],
            $content['button_label'] ?? '',
            $content['url'] ?? '',
            $magnet === null ? null : LeadMagnetOfferData::fromModel($magnet, $locale),
        );
    }

    /**
     * A box with a material is shown only while the module is on and the
     * material can be delivered (switched on, scanned file).
     */
    private function offersMaterial(ArticleCta $cta): bool
    {
        if ($cta->lead_magnet_id === null) {
            return true;
        }

        return Module::LeadMagnets->isEnabled() && $cta->leadMagnet?->isDeliverable() === true;
    }

    private function series(ArticleTranslation $translation): ?ArticleSeriesData
    {
        $series = $translation->article->series;

        if ($series === null) {
            return null;
        }

        $parts = [];
        foreach ($this->articles->seriesParts($series, $translation->locale) as $part) {
            $parts[] = new ArticleSeriesPartData(
                part: (int) $part->article->series_part,
                title: $part->title,
                url: $this->url($part),
                isCurrent: $part->id === $translation->id,
            );
        }

        return count($parts) < 2
            ? null
            : new ArticleSeriesData($series->nameIn($translation->locale, $this->config->getPublicDefault()), $parts);
    }

    private function link(ArticleTranslation $translation): ArticleLinkData
    {
        return new ArticleLinkData(
            title: $translation->title,
            url: $this->url($translation),
            publishedAt: $translation->published_at?->toIso8601String(),
        );
    }

    private function url(ArticleTranslation $translation): string
    {
        return $this->urls->url('articles.show', ['slug' => $translation->slug], $translation->locale);
    }
}
