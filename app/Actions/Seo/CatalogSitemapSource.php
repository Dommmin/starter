<?php

namespace App\Actions\Seo;

use App\Contracts\Seo\SitemapSource;
use App\Services\Localization\LocalizationConfig;
use App\Services\Localization\LocalizedUrlGenerator;
use DateTimeInterface;

/**
 * Shared sitemap logic of the public services and projects: the default
 * language comes from the record, other languages from its translations. The
 * list and every record get one entry per language that exists, linked to the
 * others as hreflang alternates (none while only one language exists).
 */
abstract class CatalogSitemapSource implements SitemapSource
{
    public function __construct(
        private readonly LocalizationConfig $config,
        private readonly LocalizedUrlGenerator $urls,
    ) {}

    /**
     * Published records with their translation slugs per language; a version
     * hidden from search engines is left out (`slug` null for the default).
     *
     * @return iterable<array{slug: string|null, updatedAt: DateTimeInterface|null, translations: array<string, string>}>
     */
    abstract protected function records(): iterable;

    abstract protected function indexRoute(): string;

    abstract protected function showRoute(): string;

    /**
     * @return iterable<array{loc: string, alternates: array<string, string>, lastmod: string|null}>
     */
    public function entries(): iterable
    {
        $default = $this->config->getPublicDefault();
        $locales = array_flip($this->config->getPublicLocales());
        $listLocales = [$default => true];
        $records = [];

        foreach ($this->records() as $record) {
            $record['translations'] = array_intersect_key($record['translations'], $locales);
            $listLocales += array_fill_keys(array_keys($record['translations']), true);
            $records[] = $record;
        }

        yield from $this->localized(
            fn (string $locale): string => $this->urls->url($this->indexRoute(), [], $locale),
            array_keys($listLocales),
            null,
        );

        foreach ($records as $record) {
            $recordLocales = [...($record['slug'] === null ? [] : [$default]), ...array_keys($record['translations'])];

            if ($recordLocales === []) {
                continue;
            }

            yield from $this->localized(
                fn (string $locale): string => $this->urls->url(
                    $this->showRoute(),
                    ['slug' => $locale === $default ? (string) $record['slug'] : $record['translations'][$locale]],
                    $locale,
                ),
                $recordLocales,
                $record['updatedAt']?->format(DateTimeInterface::ATOM),
            );
        }
    }

    /**
     * @param  callable(string): string  $url
     * @param  list<string>  $locales
     * @return iterable<array{loc: string, alternates: array<string, string>, lastmod: string|null}>
     */
    private function localized(callable $url, array $locales, ?string $lastmod): iterable
    {
        $default = $this->config->getPublicDefault();
        $alternates = [];

        if (count($locales) > 1) {
            foreach ($locales as $locale) {
                $alternates[$locale] = $url($locale);
            }

            $alternates['x-default'] = $alternates[$default];
        }

        foreach ($locales as $locale) {
            yield ['loc' => $url($locale), 'alternates' => $alternates, 'lastmod' => $lastmod];
        }
    }
}
