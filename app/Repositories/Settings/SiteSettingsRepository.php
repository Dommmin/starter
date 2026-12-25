<?php

namespace App\Repositories\Settings;

use App\Data\Consent\MarketingIntegrationsData;
use App\Data\Consent\PlausibleData;
use App\Data\Media\MediaImageData;
use App\Data\Settings\OpeningHoursDayData;
use App\Data\Settings\SiteAnnouncementData;
use App\Data\Settings\SiteAppearanceData;
use App\Data\Settings\SiteContactData;
use App\Data\Settings\SiteSettingsData;
use App\Data\Settings\SiteSocialLinkData;
use App\Enums\AnnouncementDisplay;
use App\Enums\AnnouncementTone;
use App\Enums\ContentFormat;
use App\Enums\LeadReminderDelay;
use App\Enums\SocialNetwork;
use App\Enums\ThemePreference;
use App\Models\MediaAsset;
use App\Models\SiteSetting;
use App\Services\Localization\LocalizationConfig;
use App\Services\Media\ImageVariantGenerator;
use App\Themes\Stored\StoredTheme;
use App\Themes\ThemeCatalogue;
use App\Themes\ThemeResolver;
use App\Themes\ThemeStylesheet;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Read side of the site settings singleton.
 *
 * The row is cached forever under {@see self::CACHE_KEY} as a plain array
 * (no models): images are resolved to their public variant URLs when the
 * cache is built. UpdateSiteSettings and every change of a media asset
 * forget the key after commit. Removing or renaming a snapshot field needs a
 * new key version, or a rollback reads an array it cannot understand.
 *
 * Fallbacks: without a row the site name and default og:image come from
 * `config/seo.php`, the contact form recipient from `config/contact.php`,
 * the Plausible domain and script from `config/services.php`;
 * translated texts use the current locale, then the public fallback
 * locale, then the defaults in `lang/{locale}/public.php` (`site.*`) or the
 * site name.
 *
 * @phpstan-type TranslationRow array{tagline: string|null, footer_text: string|null, seo_title: string|null, seo_description: string|null, auto_reply_text: string|null, announcement_text: string|null, announcement_link_label: string|null, cookie_banner_title?: string|null, cookie_banner_description?: string|null}
 * @phpstan-type Snapshot array{
 *     exists: bool,
 *     site_name: string|null,
 *     logo: array<string, mixed>|null,
 *     og_image: string|null,
 *     contact_email: string|null,
 *     contact_phone: string|null,
 *     address_line: string|null,
 *     postal_code: string|null,
 *     city: string|null,
 *     country_code: string|null,
 *     recipient: string|null,
 *     recipients: list<string>,
 *     auto_reply: bool,
 *     social_links: array<string, string>,
 *     translations: array<string, TranslationRow>,
 *     theme: string|null,
 *     default_theme: string,
 *     favicon: array{url: string, type: string}|null,
 *     app_icons: list<array{src: string, sizes: string, type: string}>,
 *     tax_id: string|null,
 *     map_url: string|null,
 *     map_latitude: float|null,
 *     map_longitude: float|null,
 *     opening_hours: list<array{day: string, opens: string|null, closes: string|null}>|null,
 *     google_site_verification: string|null,
 *     plausible_domain: string|null,
 *     ga4_id: string|null,
 *     gtm_id: string|null,
 *     meta_pixel_id: string|null,
 *     chat_provider: string|null,
 *     chat_widget_id: string|null,
 *     coming_soon: bool,
 *     noindex: bool,
 *     maintenance: bool,
 *     maintenance_until: string|null,
 *     announcement: array{enabled: bool, tone: string, display?: string, link_url: string|null, starts_at: string|null, ends_at: string|null},
 *     article_display?: array{reading_time: bool, toc: bool, related: bool, neighbours: bool, updated_at: bool, author: bool},
 *     show_login_link?: bool,
 *     sticky_header?: bool,
 * }
 */
class SiteSettingsRepository
{
    public const string CACHE_KEY = 'site_settings:v9';

    /**
     * Snapshot memoized for the current process (one cache read per request).
     *
     * @var Snapshot|null
     */
    private ?array $snapshot = null;

    public function __construct(private readonly LocalizationConfig $localization) {}

    /**
     * Public settings in the given locale (default: the application locale).
     */
    public function current(?string $locale = null): SiteSettingsData
    {
        $snapshot = $this->snapshot();
        $locale ??= app()->getLocale();

        $social = [];
        foreach (SocialNetwork::cases() as $network) {
            $url = $snapshot['social_links'][$network->value] ?? null;

            if (is_string($url) && $url !== '') {
                $social[] = new SiteSocialLinkData(network: $network, label: $network->label(), url: $url);
            }
        }

        return new SiteSettingsData(
            name: $this->siteName(),
            isCustomized: $snapshot['exists'],
            logo: $snapshot['logo'] === null ? null : MediaImageData::from($snapshot['logo']),
            tagline: $this->translated('tagline', $locale),
            footerText: $this->translated('footer_text', $locale),
            contact: new SiteContactData(
                email: $snapshot['contact_email'],
                phone: $snapshot['contact_phone'],
                address: $this->address($snapshot),
                taxId: $snapshot['tax_id'],
                mapUrl: $snapshot['map_url'],
                mapLatitude: $snapshot['map_latitude'],
                mapLongitude: $snapshot['map_longitude'],
                openingHours: OpeningHoursDayData::week($snapshot['opening_hours']),
            ),
            social: $social,
            announcement: $this->announcement($locale),
            // Settings never saved, or a snapshot cached before this field.
            showLoginLink: $snapshot['show_login_link'] ?? true,
            stickyHeader: $snapshot['sticky_header'] ?? false,
        );
    }

    /**
     * Brand name: the saved setting, then `seo.site_name`, then the
     * translated catalog brand shown by the text logo.
     */
    public function siteName(): string
    {
        $configured = config('seo.site_name');

        return $this->snapshot()['site_name']
            ?? (is_string($configured) && $configured !== '' ? $configured : __('common.brand.name'));
    }

    /**
     * Default page title in the given locale. Saved settings without an SEO
     * title use the site name; before the first save `site.defaultTitle`
     * from the public catalog applies.
     */
    public function defaultTitle(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return $this->translated('seo_title', $locale)
            ?? ($this->exists() ? null : $this->catalogDefault('defaultTitle', $locale))
            ?? $this->siteName();
    }

    /**
     * Default meta description in the given locale; before the first save
     * `site.defaultDescription` from the public catalog.
     */
    public function defaultDescription(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();

        return $this->translated('seo_description', $locale)
            ?? ($this->exists() ? null : $this->catalogDefault('defaultDescription', $locale));
    }

    /**
     * Absolute URL of the default og:image: the saved DAM image or
     * `seo.default_image`.
     */
    public function defaultImageUrl(): ?string
    {
        $image = $this->snapshot()['og_image'];

        if ($image !== null) {
            return $image;
        }

        $configured = config('seo.default_image');

        return is_string($configured) && $configured !== '' ? url($configured) : null;
    }

    /**
     * Appearance of the document: the theme of this request, light or dark
     * before the visitor picks, the favicon and the verification token.
     */
    public function appearance(): SiteAppearanceData
    {
        $snapshot = $this->snapshot();
        $resolver = app(ThemeResolver::class);
        $stylesheet = app(ThemeStylesheet::class);
        $preview = $resolver->preview(request());
        $theme = $preview ?? $resolver->saved($snapshot['theme'] ?? null);
        $css = $stylesheet->css($theme);
        $customCss = $theme instanceof StoredTheme ? $theme->customCss() : null;
        $look = implode('|', [$theme->baseSlug(), $theme->documentSlug(), $theme->effect(), $theme->layout()->value, $css, $customCss]);

        return new SiteAppearanceData(
            theme: $theme->slug(),
            baseTheme: $theme->baseSlug(),
            documentTheme: $theme->documentSlug(),
            themeVersion: $theme->slug().'-'.substr(hash('xxh128', $look), 0, 12),
            themeEffect: $theme->effect(),
            themeCss: $css,
            themeCustomCss: $customCss,
            themeStylesheets: app(ThemeCatalogue::class)->stylesheets($theme),
            backgrounds: $stylesheet->backgrounds($theme),
            isThemePreview: $preview !== null,
            direction: $theme->layout(),
            defaultTheme: ThemePreference::tryFrom($snapshot['default_theme']) ?? ThemePreference::System,
            faviconUrl: $snapshot['favicon']['url'] ?? null,
            faviconType: $snapshot['favicon']['type'] ?? null,
            appleTouchIconUrl: $snapshot['app_icons'][0]['src'] ?? null,
            googleSiteVerification: $snapshot['google_site_verification'],
        );
    }

    /**
     * Icons of the web app manifest: the smallest PNG/JPEG variants of the
     * saved app icon that reach 192 and 512 px (the sizes installable web
     * apps need), or none before one is chosen.
     *
     * @return list<array{src: string, sizes: string, type: string}>
     */
    public function appIcons(): array
    {
        return $this->snapshot()['app_icons'];
    }

    /**
     * Schema.org description of the business for the home page JSON-LD:
     * `LocalBusiness` when a street address and opening hours are saved,
     * `Organization` otherwise. Empty values are omitted.
     *
     * @return array<string, mixed>
     */
    public function organizationSchema(): array
    {
        $snapshot = $this->snapshot();
        $configuredUrl = config('seo.organization.url');
        $configuredLogo = config('seo.organization.logo');
        $week = OpeningHoursDayData::week($snapshot['opening_hours']) ?? [];
        $openDays = array_values(array_filter($week, fn (OpeningHoursDayData $day): bool => $day->isOpen()));
        $isLocal = $snapshot['address_line'] !== null && $snapshot['city'] !== null && $openDays !== [];

        $address = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => $snapshot['address_line'],
            'postalCode' => $snapshot['postal_code'],
            'addressLocality' => $snapshot['city'],
            'addressCountry' => $snapshot['country_code'],
        ], fn (?string $value): bool => $value !== null && $value !== '');

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => $isLocal ? 'LocalBusiness' : 'Organization',
            'name' => $this->siteName(),
            'url' => is_string($configuredUrl) && $configuredUrl !== '' ? url($configuredUrl) : url('/'),
            'logo' => $snapshot['logo']['src'] ?? (is_string($configuredLogo) && $configuredLogo !== '' ? url($configuredLogo) : null),
            'email' => $snapshot['contact_email'],
            'telephone' => $snapshot['contact_phone'],
            'address' => count($address) > 1 ? $address : null,
            'taxID' => $snapshot['tax_id'],
            'hasMap' => $snapshot['map_url'],
            'geo' => $snapshot['map_latitude'] !== null && $snapshot['map_longitude'] !== null ? [
                '@type' => 'GeoCoordinates',
                'latitude' => $snapshot['map_latitude'],
                'longitude' => $snapshot['map_longitude'],
            ] : null,
            'openingHoursSpecification' => $openDays === [] ? null : array_map(fn (OpeningHoursDayData $day): array => [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => $day->day->schemaName(),
                'opens' => $day->opens,
                'closes' => $day->closes,
            ], $openDays),
            'sameAs' => array_values($snapshot['social_links']) ?: null,
        ];

        return array_filter($schema, fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * Plausible analytics of the public pages: the domain saved in the
     * panel, then `services.plausible.domain`, with the script URL from
     * `services.plausible.script_url` (environment only, it decides the CSP
     * origin). Null without a domain or when the script is not served over
     * https.
     */
    public function plausible(): ?PlausibleData
    {
        $domain = $this->snapshot()['plausible_domain'] ?? config('services.plausible.domain');
        $scriptUrl = config('services.plausible.script_url');

        return is_string($domain) && $domain !== '' && is_string($scriptUrl) && str_starts_with($scriptUrl, 'https://')
            ? new PlausibleData($domain, $scriptUrl)
            : null;
    }

    public function marketingIntegrations(): ?MarketingIntegrationsData
    {
        $snapshot = $this->snapshot();
        $ga4Id = $snapshot['ga4_id'];
        $gtmId = $snapshot['gtm_id'];
        $metaPixelId = $snapshot['meta_pixel_id'];
        $chatProvider = $snapshot['chat_provider'];
        $chatWidgetId = $snapshot['chat_widget_id'];

        if ($ga4Id === null && $gtmId === null && $metaPixelId === null && ($chatProvider === null || $chatWidgetId === null)) {
            return null;
        }

        return new MarketingIntegrationsData(
            ga4Id: $ga4Id,
            gtmId: $gtmId,
            metaPixelId: $metaPixelId,
            chatProvider: $chatProvider,
            chatWidgetId: $chatWidgetId,
        );
    }

    /**
     * Switches of the public article page.
     *
     * @return array{reading_time: bool, toc: bool, related: bool, neighbours: bool, updated_at: bool, author: bool}
     */
    public function articleDisplay(): array
    {
        // A snapshot cached before a switch existed has no key for it.
        return [...(new SiteSetting)->articleDisplay(), ...$this->snapshot()['article_display'] ?? []];
    }

    /**
     * Whether guests see the coming soon page instead of the public site.
     */
    public function isComingSoon(): bool
    {
        return $this->snapshot()['coming_soon'];
    }

    /**
     * Whether the whole site asks search engines not to index it (also
     * true while the coming soon page is on, and always on the public demo,
     * whose made-up companies must not turn up in search results).
     */
    public function isNoindex(): bool
    {
        return (bool) config('demo.enabled')
            || $this->snapshot()['noindex']
            || $this->snapshot()['coming_soon'];
    }

    /**
     * The site-wide noindex switch alone (without the coming soon page).
     */
    public function isNoindexSwitchOn(): bool
    {
        return $this->snapshot()['noindex'];
    }

    /**
     * Whether visitors without panel access get the maintenance page (503)
     * instead of the public site.
     */
    public function isMaintenance(): bool
    {
        return $this->snapshot()['maintenance'];
    }

    /**
     * Planned end of the maintenance works; null when not given or when
     * maintenance is off.
     */
    public function maintenanceUntil(): ?CarbonImmutable
    {
        $until = $this->snapshot()['maintenance_until'];

        return $this->isMaintenance() && $until !== null ? CarbonImmutable::parse($until) : null;
    }

    /**
     * Announcement bar in the given locale while it is on and the current
     * time is within its window; null otherwise. The message and the link
     * label come from the same locale: the given one, then the public
     * fallback locale.
     */
    public function announcement(?string $locale = null): ?SiteAnnouncementData
    {
        $bar = $this->snapshot()['announcement'];
        $now = CarbonImmutable::now();

        if (! $bar['enabled']
            || ($bar['starts_at'] !== null && $now->lt(CarbonImmutable::parse($bar['starts_at'])))
            || ($bar['ends_at'] !== null && $now->gt(CarbonImmutable::parse($bar['ends_at'])))) {
            return null;
        }

        $translations = $this->snapshot()['translations'];

        foreach ([$locale ?? app()->getLocale(), $this->localization->getPublicFallback()] as $candidate) {
            $message = $translations[$candidate]['announcement_text'] ?? null;

            if (! is_string($message) || $message === '') {
                continue;
            }

            $label = $translations[$candidate]['announcement_link_label'] ?? null;
            $hasLink = $bar['link_url'] !== null && is_string($label) && $label !== '';

            return new SiteAnnouncementData(
                message: $message,
                tone: AnnouncementTone::tryFrom($bar['tone']) ?? AnnouncementTone::Info,
                linkUrl: $hasLink ? $bar['link_url'] : null,
                linkLabel: $hasLink ? $label : null,
                // A snapshot cached before this field has no `display`.
                display: AnnouncementDisplay::tryFrom((string) ($bar['display'] ?? '')) ?? AnnouncementDisplay::Bar,
            );
        }

        return null;
    }

    /**
     * Own texts of the cookie banner in one locale; null keeps the default.
     * No fallback to another locale, because the defaults are translated.
     *
     * @return array{title: string|null, description: string|null}
     */
    public function cookieBannerTexts(string $locale): array
    {
        $translation = $this->snapshot()['translations'][$locale] ?? null;

        return [
            'title' => $translation['cookie_banner_title'] ?? null,
            'description' => $translation['cookie_banner_description'] ?? null,
        ];
    }

    /**
     * Whether an administrator has saved the settings at least once.
     */
    public function exists(): bool
    {
        return $this->snapshot()['exists'];
    }

    /**
     * Address that receives contact form messages: the saved recipient or
     * `contact.recipient` (environment). Server-side only; never shared
     * with the browser.
     */
    public function contactRecipient(): string
    {
        return $this->contactRecipients()[0];
    }

    /**
     * Every address that receives contact form messages: the saved list,
     * then the single saved recipient, then `contact.recipient`.
     * Server-side only.
     *
     * @return non-empty-list<string>
     */
    public function contactRecipients(): array
    {
        $snapshot = $this->snapshot();

        if ($snapshot['recipients'] !== []) {
            return $snapshot['recipients'];
        }

        return [$snapshot['recipient'] ?? (string) config('contact.recipient')];
    }

    /**
     * How long a new message may wait before a reminder. Read from the table,
     * not the cache: only the scheduler asks.
     */
    public function leadReminderDelay(): LeadReminderDelay
    {
        return SiteSetting::query()->find(SiteSetting::SINGLETON_ID)->lead_reminder_hours ?? LeadReminderDelay::Day;
    }

    /**
     * Editor offered for content that has not been written yet. Read from the
     * database, not the cache: only the content editors ask.
     */
    public function defaultContentFormat(): ContentFormat
    {
        return SiteSetting::query()->find(SiteSetting::SINGLETON_ID)->default_content_format ?? ContentFormat::Tiptap;
    }

    /**
     * Text of the automatic reply to the sender in the given locale (then
     * the public fallback locale); null when the auto-reply is off or has
     * no text.
     */
    public function autoReplyText(string $locale): ?string
    {
        return $this->snapshot()['auto_reply'] ? $this->translated('auto_reply_text', $locale) : null;
    }

    /**
     * The singleton row with every translation for the admin form (not
     * cached); null until the settings are saved for the first time.
     */
    public function forEditor(): ?SiteSetting
    {
        return SiteSetting::query()
            ->with('translations')
            ->find(SiteSetting::SINGLETON_ID);
    }

    /**
     * Drop the cached snapshot; the next read rebuilds it from the database.
     */
    public function forget(): void
    {
        $this->snapshot = null;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return Snapshot
     */
    private function snapshot(): array
    {
        if ($this->snapshot !== null) {
            return $this->snapshot;
        }

        try {
            /** @var Snapshot $snapshot */
            $snapshot = Cache::rememberForever(self::CACHE_KEY, fn (): array => $this->load());
        } catch (Throwable $exception) {
            /*
             * Error pages share these settings too: an unavailable database
             * or cache must not break them. The failure is reported and the
             * configuration fallbacks are used for this request only.
             */
            report($exception);
            $snapshot = $this->missing();
        }

        return $this->snapshot = $snapshot;
    }

    /**
     * @return Snapshot
     */
    private function load(): array
    {
        $settings = SiteSetting::query()
            ->with(['translations', 'logo', 'ogImage', 'favicon', 'appIcon'])
            ->find(SiteSetting::SINGLETON_ID);

        if ($settings === null) {
            return $this->missing();
        }

        $translations = [];
        foreach ($settings->translations as $translation) {
            $translations[$translation->locale] = [
                'tagline' => $translation->tagline,
                'footer_text' => $translation->footer_text,
                'seo_title' => $translation->seo_title,
                'seo_description' => $translation->seo_description,
                'auto_reply_text' => $translation->auto_reply_text,
                'announcement_text' => $translation->announcement_text,
                'announcement_link_label' => $translation->announcement_link_label,
                'cookie_banner_title' => $translation->cookie_banner_title,
                'cookie_banner_description' => $translation->cookie_banner_description,
            ];
        }

        return [
            'exists' => true,
            'site_name' => $settings->site_name,
            'logo' => $this->image($settings->logo)?->toArray(),
            'og_image' => $this->image($settings->ogImage)?->src,
            'contact_email' => $settings->contact_email,
            'contact_phone' => $settings->contact_phone,
            'address_line' => $settings->address_line,
            'postal_code' => $settings->postal_code,
            'city' => $settings->city,
            'country_code' => $settings->country_code,
            'recipient' => $settings->contact_recipient_email,
            'recipients' => $settings->contact_recipients ?? [],
            'auto_reply' => $settings->contact_auto_reply,
            'social_links' => $settings->social_links ?? [],
            'translations' => $translations,
            'theme' => $settings->theme,
            'default_theme' => $settings->default_theme->value,
            'favicon' => $this->favicon($settings->favicon),
            'app_icons' => $this->iconVariants($settings->appIcon),
            'tax_id' => $settings->tax_id,
            'map_url' => $settings->map_url,
            'map_latitude' => $settings->map_latitude,
            'map_longitude' => $settings->map_longitude,
            'opening_hours' => $settings->opening_hours,
            'google_site_verification' => $settings->google_site_verification,
            'plausible_domain' => $settings->plausible_domain,
            'ga4_id' => $settings->ga4_id,
            'gtm_id' => $settings->gtm_id,
            'meta_pixel_id' => $settings->meta_pixel_id,
            'chat_provider' => $settings->chat_provider,
            'chat_widget_id' => $settings->chat_widget_id,
            'coming_soon' => $settings->coming_soon,
            'noindex' => $settings->noindex,
            'maintenance' => $settings->maintenance,
            'maintenance_until' => $settings->maintenance_until?->toIso8601String(),
            'article_display' => $settings->articleDisplay(),
            'show_login_link' => $settings->show_login_link,
            'sticky_header' => $settings->sticky_header,
            'announcement' => [
                'enabled' => $settings->announcement_enabled,
                'tone' => $settings->announcement_tone->value,
                'display' => $settings->announcement_display->value,
                'link_url' => $settings->announcement_link_url,
                'starts_at' => $settings->announcement_starts_at?->toIso8601String(),
                'ends_at' => $settings->announcement_ends_at?->toIso8601String(),
            ],
        ];
    }

    /**
     * Snapshot of settings that were never saved (configuration fallbacks).
     *
     * @return Snapshot
     */
    private function missing(): array
    {
        return [
            'exists' => false,
            'site_name' => null,
            'logo' => null,
            'og_image' => null,
            'contact_email' => null,
            'contact_phone' => null,
            'address_line' => null,
            'postal_code' => null,
            'city' => null,
            'country_code' => null,
            'recipient' => null,
            'recipients' => [],
            'auto_reply' => false,
            'social_links' => [],
            'translations' => [],
            'theme' => null,
            'default_theme' => ThemePreference::System->value,
            'favicon' => null,
            'app_icons' => [],
            'tax_id' => null,
            'map_url' => null,
            'map_latitude' => null,
            'map_longitude' => null,
            'opening_hours' => null,
            'google_site_verification' => null,
            'plausible_domain' => null,
            'ga4_id' => null,
            'gtm_id' => null,
            'meta_pixel_id' => null,
            'chat_provider' => null,
            'chat_widget_id' => null,
            'coming_soon' => false,
            'noindex' => false,
            'maintenance' => false,
            'maintenance_until' => null,
            'announcement' => ['enabled' => false, 'tone' => AnnouncementTone::Info->value, 'display' => AnnouncementDisplay::Bar->value, 'link_url' => null, 'starts_at' => null, 'ends_at' => null],
        ];
    }

    private function catalogDefault(string $key, string $locale): ?string
    {
        $value = __("public.site.{$key}", [], $locale);

        return is_string($value) && $value !== "public.site.{$key}" ? $value : null;
    }

    /**
     * @return list<array{src: string, sizes: string, type: string}>
     */
    private function iconVariants(?MediaAsset $asset): array
    {
        if ($asset === null || ! $asset->hasPassedScan() || ! $asset->isImage()) {
            return [];
        }

        $candidates = array_values(array_filter(
            $asset->variants ?? [],
            fn (array $variant): bool => in_array($variant['format'], ['png', 'jpeg'], true),
        ));
        usort($candidates, fn (array $a, array $b): int => $a['width'] <=> $b['width']);

        $icons = [];

        foreach ([192, 512] as $minimum) {
            foreach ($candidates as $variant) {
                if ($variant['width'] >= $minimum) {
                    $icons[$variant['path']] = [
                        'src' => ImageVariantGenerator::publicDisk()->url($variant['path']),
                        'sizes' => $variant['width'].'x'.$variant['height'],
                        'type' => 'image/'.$variant['format'],
                    ];

                    break;
                }
            }
        }

        return array_values($icons);
    }

    /**
     * Smallest PNG or JPEG variant of a clean image, used as the favicon.
     *
     * @return array{url: string, type: string}|null
     */
    private function favicon(?MediaAsset $asset): ?array
    {
        if ($asset === null || ! $asset->hasPassedScan() || ! $asset->isImage()) {
            return null;
        }

        $candidates = array_values(array_filter(
            $asset->variants ?? [],
            fn (array $variant): bool => in_array($variant['format'], ['png', 'jpeg'], true),
        ));

        if ($candidates === []) {
            return null;
        }

        usort($candidates, fn (array $a, array $b): int => $a['width'] <=> $b['width']);

        return [
            'url' => ImageVariantGenerator::publicDisk()->url($candidates[0]['path']),
            'type' => 'image/'.$candidates[0]['format'],
        ];
    }

    private function image(?MediaAsset $asset): ?MediaImageData
    {
        return $asset === null ? null : MediaImageData::fromAsset($asset);
    }

    /**
     * @param  'tagline'|'footer_text'|'seo_title'|'seo_description'|'auto_reply_text'  $field
     */
    private function translated(string $field, string $locale): ?string
    {
        $translations = $this->snapshot()['translations'];

        foreach ([$locale, $this->localization->getPublicFallback()] as $candidate) {
            $value = $translations[$candidate][$field] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  Snapshot  $snapshot
     */
    private function address(array $snapshot): ?string
    {
        $lines = array_filter([
            $snapshot['address_line'],
            trim(($snapshot['postal_code'] ?? '').' '.($snapshot['city'] ?? '')),
            $snapshot['address_line'] || $snapshot['postal_code'] ? $snapshot['country_code'] : null,
        ], fn (?string $line): bool => $line !== null && $line !== '');

        return $lines === [] ? null : implode("\n", $lines);
    }
}
