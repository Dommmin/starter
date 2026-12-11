<?php

namespace App\Data\Settings;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\Hidden;

/**
 * Validated texts of the site settings for one public locale. Empty values
 * are null; a locale with all values null has no translation.
 */
#[Hidden]
class SiteSettingTranslationInputData extends Data
{
    public function __construct(
        public ?string $tagline,
        public ?string $footerText,
        public ?string $seoTitle,
        public ?string $seoDescription,
        public ?string $autoReplyText = null,
        public ?string $announcementText = null,
        public ?string $announcementLinkLabel = null,
        public ?string $cookieBannerTitle = null,
        public ?string $cookieBannerDescription = null,
    ) {}

    public function isEmpty(): bool
    {
        return $this->tagline === null
            && $this->footerText === null
            && $this->seoTitle === null
            && $this->seoDescription === null
            && $this->autoReplyText === null
            && $this->announcementText === null
            && $this->announcementLinkLabel === null
            && $this->cookieBannerTitle === null
            && $this->cookieBannerDescription === null;
    }
}
