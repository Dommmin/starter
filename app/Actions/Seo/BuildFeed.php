<?php

namespace App\Actions\Seo;

use App\Models\ArticleTranslation;
use App\Repositories\Content\ArticleRepository;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Services\Localization\LocalizationConfig;
use App\Services\Localization\LocalizedUrlGenerator;
use DateTimeInterface;

/**
 * Build the RSS 2.0 feed of the newest published articles in one public
 * locale: title, canonical link, plain-text excerpt and publication date.
 * The channel is empty while the site is in coming soon or noindex mode.
 */
class BuildFeed
{
    public const LIMIT = 30;

    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly SiteSettingsRepository $siteSettings,
        private readonly LocalizationConfig $config,
        private readonly LocalizedUrlGenerator $urls,
    ) {}

    /**
     * Absolute URL of the feed of a locale; the default locale has none in the path.
     */
    public function url(string $locale): string
    {
        return $locale === $this->config->getPublicDefault()
            ? url('/feed.xml')
            : url('/'.$locale.'/feed.xml');
    }

    public function handle(string $locale): string
    {
        $siteName = $this->siteSettings->siteName();
        // Like llms.txt: a site that hides itself publishes no articles here.
        $items = $this->siteSettings->isNoindex() || $this->siteSettings->isComingSoon()
            ? collect()
            : $this->articles->latestPublished($locale, self::LIMIT);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">'."\n  <channel>\n";
        $xml .= '    <title>'.$this->escape($siteName)."</title>\n";
        $xml .= '    <link>'.$this->escape($this->urls->url('articles.index', [], $locale))."</link>\n";
        $xml .= '    <description>'.$this->escape($this->siteSettings->defaultDescription() ?? $siteName)."</description>\n";
        $xml .= '    <language>'.$this->escape($locale)."</language>\n";
        $xml .= '    <atom:link href="'.$this->escape($this->url($locale)).'" rel="self" type="application/rss+xml"/>'."\n";

        foreach ($items as $item) {
            $xml .= $this->item($item);
        }

        return $xml."  </channel>\n</rss>\n";
    }

    private function item(ArticleTranslation $translation): string
    {
        $link = $this->urls->url('articles.show', ['slug' => $translation->slug], $translation->locale);
        $summary = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($translation->excerpt ?: $translation->meta_description))) ?? '');

        $xml = "    <item>\n";
        $xml .= '      <title>'.$this->escape($translation->title)."</title>\n";
        $xml .= '      <link>'.$this->escape($link)."</link>\n";
        $xml .= '      <guid isPermaLink="true">'.$this->escape($link)."</guid>\n";

        if ($summary !== '') {
            $xml .= '      <description>'.$this->escape($summary)."</description>\n";
        }

        if ($translation->published_at !== null) {
            $xml .= '      <pubDate>'.$translation->published_at->format(DateTimeInterface::RSS)."</pubDate>\n";
        }

        return $xml."    </item>\n";
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
