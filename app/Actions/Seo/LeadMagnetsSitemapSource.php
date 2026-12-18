<?php

namespace App\Actions\Seo;

use App\Contracts\Seo\SitemapSource;
use App\Enums\Module;
use App\Models\LeadMagnet;
use App\Services\Localization\LocalizationConfig;
use App\Services\Localization\LocalizedUrlGenerator;
use DateTimeInterface;

/**
 * Pages of the switched-on materials, one entry per language they exist in,
 * linked to each other as hreflang alternates. Nothing while the module is
 * off.
 */
class LeadMagnetsSitemapSource implements SitemapSource
{
    public function __construct(
        private readonly LocalizationConfig $config,
        private readonly LocalizedUrlGenerator $urls,
    ) {}

    /**
     * @return iterable<array{loc: string, alternates: array<string, string>, lastmod: string|null}>
     */
    public function entries(): iterable
    {
        if (! Module::LeadMagnets->isEnabled()) {
            return;
        }

        $default = $this->config->getPublicDefault();
        $locales = $this->config->getPublicLocales();

        foreach (LeadMagnet::query()->where('enabled', true)->orderBy('id')->get() as $magnet) {
            $available = array_values(array_filter(
                $locales,
                fn (string $locale): bool => isset($magnet->content[$locale]),
            ));

            if ($available === []) {
                continue;
            }

            $urls = [];
            foreach ($available as $locale) {
                $urls[$locale] = $this->urls->url('lead-magnets.show', ['slug' => $magnet->slug], $locale);
            }

            $alternates = count($urls) > 1 ? $urls : [];
            if (isset($alternates[$default])) {
                $alternates['x-default'] = $alternates[$default];
            }

            foreach ($urls as $locale => $url) {
                yield [
                    'loc' => $url,
                    'alternates' => $alternates,
                    'lastmod' => $magnet->updated_at?->format(DateTimeInterface::ATOM),
                ];
            }
        }
    }
}
