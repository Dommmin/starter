<?php

namespace App\Data\Admin\Settings;

use App\Models\SiteSettingTranslation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Editable texts of the site settings in one public locale.
 */
#[TypeScript]
class SiteSettingTranslationFormData extends Data
{
    public function __construct(
        public ?string $tagline,
        public ?string $footerText,
        public ?string $seoTitle,
        public ?string $seoDescription,
        public ?string $autoReplyText,
        public ?string $announcementText,
        public ?string $announcementLinkLabel,
        public ?string $cookieBannerTitle,
        public ?string $cookieBannerDescription,
    ) {}

    public static function blank(): self
    {
        return new self(
            tagline: null,
            footerText: null,
            seoTitle: null,
            seoDescription: null,
            autoReplyText: null,
            announcementText: null,
            announcementLinkLabel: null,
            cookieBannerTitle: null,
            cookieBannerDescription: null,
        );
    }

    public static function fromTranslation(SiteSettingTranslation $translation): self
    {
        return new self(
            tagline: $translation->tagline,
            footerText: $translation->footer_text,
            seoTitle: $translation->seo_title,
            seoDescription: $translation->seo_description,
            autoReplyText: $translation->auto_reply_text,
            announcementText: $translation->announcement_text,
            announcementLinkLabel: $translation->announcement_link_label,
            cookieBannerTitle: $translation->cookie_banner_title,
            cookieBannerDescription: $translation->cookie_banner_description,
        );
    }
}
