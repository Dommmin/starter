<?php

namespace App\Data\Admin\Settings;

use App\Data\Settings\OpeningHoursDayData;
use App\Enums\AnnouncementDisplay;
use App\Enums\AnnouncementTone;
use App\Enums\ContentFormat;
use App\Enums\LeadReminderDelay;
use App\Enums\SocialNetwork;
use App\Enums\ThemePreference;
use App\Enums\Weekday;
use App\Models\SiteSetting;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Form state of the site settings screen. `updatedAt` is null until the
 * settings are saved for the first time and must be sent back on update
 * (optimistic locking). `socialLinks` lists every allowed network (empty
 * string = no link) and `translations` every active public locale.
 * `openingHours` lists every Weekday with `HH:MM` times (empty strings =
 * closed); `theme` is null while `APP_THEME` applies.
 * The announcement dates are `YYYY-MM-DD` days in the application timezone
 * (null = no limit).
 */
#[TypeScript]
class SiteSettingsFormData extends Data
{
    /**
     * @param  array<string, string>  $socialLinks
     * @param  array<string, SiteSettingTranslationFormData>  $translations
     * @param  array<string, array{opens: string, closes: string}>  $openingHours
     * @param  list<string>  $contactRecipients
     * @param  array{reading_time: bool, toc: bool, related: bool, neighbours: bool, updated_at: bool, author: bool}  $articleDisplay
     */
    public function __construct(
        public ?string $updatedAt,
        public string $siteName,
        public ?int $logoMediaId,
        public ?int $ogImageMediaId,
        public ?string $contactEmail,
        public ?string $contactPhone,
        public ?string $addressLine,
        public ?string $postalCode,
        public ?string $city,
        public ?string $countryCode,
        public ?string $contactRecipientEmail,
        #[LiteralTypeScriptType('{ [network in App.Enums.SocialNetwork]: string }')]
        public array $socialLinks,
        public array $translations,
        public ?string $theme,
        public ThemePreference $defaultTheme,
        public ?int $faviconMediaId,
        public ?int $appIconMediaId,
        public ?string $taxId,
        public ?string $mapUrl,
        public ?float $mapLatitude,
        public ?float $mapLongitude,
        #[LiteralTypeScriptType('{ [day in App.Enums.Weekday]: { opens: string; closes: string } }')]
        public array $openingHours,
        public ?string $googleSiteVerification,
        public ?string $plausibleDomain,
        public array $contactRecipients,
        public bool $contactAutoReply,
        public LeadReminderDelay $leadReminder,
        public ContentFormat $defaultContentFormat,
        public bool $showLoginLink,
        public bool $stickyHeader,
        public ?string $opsAlertEmails,
        public ?string $opsReportEmails,
        public bool $announcementEnabled,
        public array $articleDisplay,
        public AnnouncementTone $announcementTone,
        public AnnouncementDisplay $announcementDisplay,
        public ?string $announcementLinkUrl,
        public ?string $announcementStartsOn,
        public ?string $announcementEndsOn,
        public ?string $ga4Id = null,
        public ?string $gtmId = null,
        public ?string $metaPixelId = null,
        public ?string $chatProvider = null,
        public ?string $chatWidgetId = null,
    ) {}

    /**
     * Form for settings that were never saved: the fallback site name and
     * empty fields.
     *
     * @param  list<string>  $locales
     */
    public static function blank(string $siteName, array $locales): self
    {
        $translations = [];

        foreach ($locales as $locale) {
            $translations[$locale] = SiteSettingTranslationFormData::blank();
        }

        return new self(
            updatedAt: null,
            siteName: $siteName,
            logoMediaId: null,
            ogImageMediaId: null,
            contactEmail: null,
            contactPhone: null,
            addressLine: null,
            postalCode: null,
            city: null,
            countryCode: null,
            contactRecipientEmail: null,
            socialLinks: self::socialLinks([]),
            translations: $translations,
            theme: null,
            defaultTheme: ThemePreference::System,
            faviconMediaId: null,
            appIconMediaId: null,
            taxId: null,
            mapUrl: null,
            mapLatitude: null,
            mapLongitude: null,
            openingHours: self::openingHours(null),
            googleSiteVerification: null,
            plausibleDomain: null,
            contactRecipients: [],
            contactAutoReply: false,
            leadReminder: LeadReminderDelay::Day,
            defaultContentFormat: ContentFormat::Tiptap,
            showLoginLink: true,
            stickyHeader: false,
            opsAlertEmails: null,
            opsReportEmails: null,
            announcementEnabled: false,
            articleDisplay: (new SiteSetting)->articleDisplay(),
            announcementTone: AnnouncementTone::Info,
            announcementDisplay: AnnouncementDisplay::Bar,
            announcementLinkUrl: null,
            announcementStartsOn: null,
            announcementEndsOn: null,
        );
    }

    /**
     * Requires the `translations` relation to be eager loaded.
     *
     * @param  list<string>  $locales
     */
    public static function fromSettings(SiteSetting $settings, array $locales): self
    {
        $byLocale = $settings->translations->keyBy('locale');
        $translations = [];

        foreach ($locales as $locale) {
            $translation = $byLocale->get($locale);

            $translations[$locale] = $translation === null
                ? SiteSettingTranslationFormData::blank()
                : SiteSettingTranslationFormData::fromTranslation($translation);
        }

        return new self(
            updatedAt: $settings->updated_at?->toIso8601String(),
            siteName: $settings->site_name,
            logoMediaId: $settings->logo_media_id,
            ogImageMediaId: $settings->og_image_media_id,
            contactEmail: $settings->contact_email,
            contactPhone: $settings->contact_phone,
            addressLine: $settings->address_line,
            postalCode: $settings->postal_code,
            city: $settings->city,
            countryCode: $settings->country_code,
            contactRecipientEmail: $settings->contact_recipient_email,
            socialLinks: self::socialLinks($settings->social_links ?? []),
            translations: $translations,
            theme: $settings->theme,
            defaultTheme: $settings->default_theme,
            faviconMediaId: $settings->favicon_media_id,
            appIconMediaId: $settings->app_icon_media_id,
            taxId: $settings->tax_id,
            mapUrl: $settings->map_url,
            mapLatitude: $settings->map_latitude,
            mapLongitude: $settings->map_longitude,
            openingHours: self::openingHours(OpeningHoursDayData::week($settings->opening_hours)),
            googleSiteVerification: $settings->google_site_verification,
            plausibleDomain: $settings->plausible_domain,
            contactRecipients: $settings->contact_recipients
                ?? ($settings->contact_recipient_email === null ? [] : [$settings->contact_recipient_email]),
            contactAutoReply: $settings->contact_auto_reply,
            leadReminder: $settings->lead_reminder_hours,
            defaultContentFormat: $settings->default_content_format,
            showLoginLink: $settings->show_login_link,
            stickyHeader: $settings->sticky_header,
            opsAlertEmails: $settings->ops_alert_emails,
            opsReportEmails: $settings->ops_report_emails,
            announcementEnabled: $settings->announcement_enabled,
            articleDisplay: $settings->articleDisplay(),
            announcementTone: $settings->announcement_tone,
            announcementDisplay: $settings->announcement_display,
            announcementLinkUrl: $settings->announcement_link_url,
            announcementStartsOn: $settings->announcement_starts_at?->toDateString(),
            announcementEndsOn: $settings->announcement_ends_at?->toDateString(),
            ga4Id: $settings->ga4_id,
            gtmId: $settings->gtm_id,
            metaPixelId: $settings->meta_pixel_id,
            chatProvider: $settings->chat_provider,
            chatWidgetId: $settings->chat_widget_id,
        );
    }

    /**
     * @param  list<OpeningHoursDayData>|null  $week
     * @return array<string, array{opens: string, closes: string}>
     */
    private static function openingHours(?array $week): array
    {
        $hours = [];

        foreach (Weekday::cases() as $index => $day) {
            $stored = $week === null ? null : $week[$index];
            $hours[$day->value] = ['opens' => $stored === null ? '' : ($stored->opens ?? ''), 'closes' => $stored === null ? '' : ($stored->closes ?? '')];
        }

        return $hours;
    }

    /**
     * @param  array<string, string>  $stored
     * @return array<string, string>
     */
    private static function socialLinks(array $stored): array
    {
        $links = [];

        foreach (SocialNetwork::cases() as $network) {
            $links[$network->value] = $stored[$network->value] ?? '';
        }

        return $links;
    }
}
