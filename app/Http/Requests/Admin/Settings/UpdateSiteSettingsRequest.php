<?php

namespace App\Http\Requests\Admin\Settings;

use App\Data\Settings\OpeningHoursDayData;
use App\Data\Settings\SiteSettingsInputData;
use App\Data\Settings\SiteSettingTranslationInputData;
use App\Enums\AnnouncementDisplay;
use App\Enums\AnnouncementTone;
use App\Enums\ContentFormat;
use App\Enums\LeadReminderDelay;
use App\Enums\MediaStatus;
use App\Enums\SocialNetwork;
use App\Enums\ThemePreference;
use App\Enums\Weekday;
use App\Models\MediaAsset;
use App\Models\SiteSetting;
use App\Services\Localization\LocalizationConfig;
use App\Themes\ThemeCatalogue;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Complete site settings from the admin form. Empty strings arrive as null
 * (ConvertEmptyStringsToNull). `translations` accepts only active public
 * locales; `social_links` only SocialNetwork keys with https URLs.
 * `opening_hours` is keyed by Weekday; a day without both times is closed.
 * The announcement bar runs from the start of `announcement_starts_on` to
 * the end of `announcement_ends_on` (dates in the application timezone);
 * its text is plain, single-line and required in the public fallback
 * locale while the bar is on.
 */
class UpdateSiteSettingsRequest extends FormRequest
{
    /**
     * Control characters (including CR/LF) are never valid in single-line
     * settings: they would allow header injection in mails.
     */
    private const string CONTROL_CHARACTERS = '/\p{Cc}/u';

    /**
     * Bare host name of the Plausible site (e.g. `example.com`): at least
     * two dot-separated labels of letters, digits and inner hyphens, without
     * a scheme, path, port or spaces.
     */
    private const string HOSTNAME = '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/i';

    /**
     * A relative path (not `//host`) or an absolute http(s) URL, without
     * whitespace.
     */
    public const string PUBLIC_LINK = '/^(\/(?![\/\\\\])\S*|https?:\/\/\S+)$/i';

    /** Text that looks like an HTML tag or comment (the bar shows plain text). */
    private const string HTML_TAG = '/<[a-z\/!?]/i';

    /** Contact form recipients the settings accept. */
    public const int MAX_RECIPIENTS = 5;

    /**
     * The route checks `update`; the request repeats it so it stays safe
     * when reused elsewhere.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', SiteSetting::class) ?? false;
    }

    /**
     * Rules of the brand name, shared with UpdateSiteSettings::updateSiteName().
     *
     * @return list<string>
     */
    public static function siteNameRules(): array
    {
        return ['required', 'string', 'max:120', 'not_regex:'.self::CONTROL_CHARACTERS];
    }

    /**
     * Rules of the settings the assistant may propose, keyed by the input
     * name (`tagline`, `footer_text`, `seo_title` and `seo_description` are the texts of one language).
     * The form uses the same rules, so a proposal can never hold a value the
     * form would refuse.
     *
     * @return array<string, list<mixed>>
     */
    public static function fieldRules(): array
    {
        $singleLine = 'not_regex:'.self::CONTROL_CHARACTERS;
        $rules = [
            'site_name' => self::siteNameRules(),
            'contact_email' => ['nullable', 'string', 'max:254', $singleLine, 'email:rfc,strict'],
            'contact_phone' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9 ()\/.\-]+$/'],
            'address_line' => ['nullable', 'string', 'max:200', $singleLine],
            'postal_code' => ['nullable', 'string', 'max:20', $singleLine],
            'city' => ['nullable', 'string', 'max:100', $singleLine],
            'tagline' => ['nullable', 'string', 'max:200', $singleLine],
            'footer_text' => ['nullable', 'string', 'max:500'],
            'seo_title' => ['nullable', 'string', 'max:70', $singleLine],
            'seo_description' => ['nullable', 'string', 'max:320'],
        ];

        foreach (SocialNetwork::values() as $network) {
            $rules["social_links.{$network}"] = ['nullable', 'string', 'max:2048', $singleLine, 'starts_with:https://', 'url:https'];
        }

        return $rules;
    }

    /**
     * `updated_at` is the version the form was loaded with (optimistic
     * locking); null when the settings were never saved.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $singleLine = 'not_regex:'.self::CONTROL_CHARACTERS;
        $rules = [
            'updated_at' => ['nullable', 'string', 'date'],
            ...Arr::only(self::fieldRules(), ['site_name', 'contact_email', 'contact_phone', 'address_line', 'postal_code', 'city']),
            'logo_media_id' => ['nullable', 'integer', $this->cleanImage()],
            'og_image_media_id' => ['nullable', 'integer', $this->cleanImage()],
            'country_code' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'contact_recipient_email' => ['nullable', 'string', 'max:254', $singleLine, 'email:rfc,strict'],
            'social_links' => ['nullable', 'array:'.implode(',', SocialNetwork::values())],
            'translations' => ['required', 'array:'.implode(',', $this->locales())],
            'theme' => ['nullable', 'string', Rule::in($this->themes())],
            'default_theme' => ['required', Rule::enum(ThemePreference::class)],
            'favicon_media_id' => ['nullable', 'integer', $this->cleanImage()],
            'app_icon_media_id' => ['nullable', 'integer', $this->appIcon()],
            'tax_id' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9 \-]+$/'],
            'map_url' => ['nullable', 'string', 'max:500', $singleLine, 'starts_with:https://', 'url:https'],
            'map_latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:map_longitude'],
            'map_longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:map_latitude'],
            'google_site_verification' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'plausible_domain' => ['nullable', 'string', 'max:253', 'regex:'.self::HOSTNAME],
            'ga4_id' => ['nullable', 'string', 'max:32', 'regex:/^G-[A-Z0-9]+$/i'],
            'gtm_id' => ['nullable', 'string', 'max:32', 'regex:/^GTM-[A-Z0-9]+$/i'],
            'meta_pixel_id' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]{5,25}$/'],
            'chat_provider' => ['nullable', 'string', Rule::in(['crisp', 'tawk'])],
            'chat_widget_id' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\-\/]+$/'],
            'opening_hours' => ['nullable', 'array:'.implode(',', array_column(Weekday::cases(), 'value'))],
            'contact_recipients' => ['nullable', 'array', 'list', 'max:'.self::MAX_RECIPIENTS],
            'contact_recipients.*' => ['required', 'string', 'max:254', $singleLine, 'email:rfc,strict', 'distinct:ignore_case'],
            'contact_auto_reply' => ['required', 'boolean'],
            'lead_reminder_hours' => ['sometimes', 'required', Rule::enum(LeadReminderDelay::class)],
            'default_content_format' => ['sometimes', 'required', Rule::enum(ContentFormat::class)],
            'show_login_link' => ['sometimes', 'required', 'boolean'],
            'sticky_header' => ['sometimes', 'required', 'boolean'],
            'ops_alert_emails' => ['sometimes', 'nullable', 'string', 'max:500', $singleLine, $this->emailList()],
            'ops_report_emails' => ['sometimes', 'nullable', 'string', 'max:500', $singleLine, $this->emailList()],
            'announcement_enabled' => ['required', 'boolean'],
            'article_display' => ['sometimes', 'array:'.implode(',', SiteSetting::ARTICLE_DISPLAY)],
            'article_display.*' => ['boolean'],
            'announcement_tone' => ['required', Rule::enum(AnnouncementTone::class)],
            'announcement_display' => ['sometimes', 'required', Rule::enum(AnnouncementDisplay::class)],
            'announcement_link_url' => ['nullable', 'string', 'max:2048', $singleLine, 'regex:'.self::PUBLIC_LINK],
            'announcement_starts_on' => ['nullable', 'date_format:Y-m-d'],
            'announcement_ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:announcement_starts_on'],
        ];

        foreach (Weekday::cases() as $day) {
            $prefix = "opening_hours.{$day->value}";
            $rules[$prefix] = ['nullable', 'array:opens,closes'];
            $rules["{$prefix}.opens"] = ['nullable', 'date_format:H:i', "required_with:{$prefix}.closes"];
            $rules["{$prefix}.closes"] = ['nullable', 'date_format:H:i', "required_with:{$prefix}.opens", "after:{$prefix}.opens"];
        }

        $rules += Arr::except(self::fieldRules(), ['site_name', 'contact_email', 'contact_phone', 'address_line', 'postal_code', 'city', 'tagline', 'footer_text', 'seo_title', 'seo_description']);

        $fallback = app(LocalizationConfig::class)->getPublicFallback();

        foreach ($this->locales() as $locale) {
            $prefix = "translations.{$locale}";
            $rules[$prefix] = ['nullable', 'array'];
            $rules["{$prefix}.tagline"] = self::fieldRules()['tagline'];
            $rules["{$prefix}.footer_text"] = self::fieldRules()['footer_text'];
            $rules["{$prefix}.seo_title"] = self::fieldRules()['seo_title'];
            $rules["{$prefix}.seo_description"] = self::fieldRules()['seo_description'];
            $rules["{$prefix}.auto_reply_text"] = ['nullable', 'string', 'max:1000'];
            $rules["{$prefix}.announcement_text"] = [
                Rule::requiredIf(fn (): bool => $locale === $fallback && $this->boolean('announcement_enabled')),
                'nullable', 'string', 'max:160', $singleLine, 'not_regex:'.self::HTML_TAG,
            ];
            $rules["{$prefix}.announcement_link_label"] = [
                Rule::requiredIf(fn (): bool => $this->filled('announcement_link_url') && $this->filled("{$prefix}.announcement_text")),
                'nullable', 'string', 'max:60', $singleLine, 'not_regex:'.self::HTML_TAG,
            ];
            $rules["{$prefix}.cookie_banner_title"] = ['nullable', 'string', 'max:80', $singleLine, 'not_regex:'.self::HTML_TAG];
            $rules["{$prefix}.cookie_banner_description"] = ['nullable', 'string', 'max:400', $singleLine, 'not_regex:'.self::HTML_TAG];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'announcement_link_url.regex' => __('admin.siteSettings.announcementErrors.linkUrl'),
            'translations.*.announcement_text.required' => __('admin.siteSettings.announcementErrors.textRequired'),
            'translations.*.announcement_text.not_regex' => __('admin.siteSettings.announcementErrors.plainText'),
            'translations.*.announcement_link_label.required' => __('admin.siteSettings.announcementErrors.linkLabelRequired'),
            'translations.*.announcement_link_label.not_regex' => __('admin.siteSettings.announcementErrors.plainText'),
            'translations.*.cookie_banner_title.not_regex' => __('admin.siteSettings.announcementErrors.plainText'),
            'translations.*.cookie_banner_description.not_regex' => __('admin.siteSettings.announcementErrors.plainText'),
        ];
    }

    public function expectedUpdatedAt(): ?string
    {
        $updatedAt = $this->validated('updated_at');

        return is_string($updatedAt) ? $updatedAt : null;
    }

    /**
     * Map the validated payload to the action input.
     */
    public function toInput(): SiteSettingsInputData
    {
        $validated = $this->validated();

        /** @var array<string, string|null> $social */
        $social = $validated['social_links'] ?? [];
        /** @var array<string, array<string, string|null>|null> $translations */
        $translations = $validated['translations'] ?? [];

        $links = [];
        foreach ($social as $network => $url) {
            if (is_string($url) && $url !== '') {
                $links[$network] = $url;
            }
        }

        $input = [];
        foreach ($this->locales() as $locale) {
            $translation = $translations[$locale] ?? null;

            if (! is_array($translation)) {
                continue;
            }

            $input[$locale] = new SiteSettingTranslationInputData(
                tagline: self::text($translation['tagline'] ?? null),
                footerText: self::text($translation['footer_text'] ?? null),
                seoTitle: self::text($translation['seo_title'] ?? null),
                seoDescription: self::text($translation['seo_description'] ?? null),
                autoReplyText: self::text($translation['auto_reply_text'] ?? null),
                announcementText: self::text($translation['announcement_text'] ?? null),
                announcementLinkLabel: self::text($translation['announcement_link_label'] ?? null),
                cookieBannerTitle: self::text($translation['cookie_banner_title'] ?? null),
                cookieBannerDescription: self::text($translation['cookie_banner_description'] ?? null),
            );
        }

        return new SiteSettingsInputData(
            siteName: trim((string) $validated['site_name']),
            logoMediaId: isset($validated['logo_media_id']) ? (int) $validated['logo_media_id'] : null,
            ogImageMediaId: isset($validated['og_image_media_id']) ? (int) $validated['og_image_media_id'] : null,
            contactEmail: self::text($validated['contact_email'] ?? null),
            contactPhone: self::text($validated['contact_phone'] ?? null),
            addressLine: self::text($validated['address_line'] ?? null),
            postalCode: self::text($validated['postal_code'] ?? null),
            city: self::text($validated['city'] ?? null),
            countryCode: self::text($validated['country_code'] ?? null),
            contactRecipientEmail: self::text($validated['contact_recipient_email'] ?? null),
            socialLinks: $links,
            translations: $input,
            theme: isset($validated['theme']) ? (string) $validated['theme'] : null,
            defaultTheme: ThemePreference::from((string) $validated['default_theme']),
            faviconMediaId: isset($validated['favicon_media_id']) ? (int) $validated['favicon_media_id'] : null,
            appIconMediaId: isset($validated['app_icon_media_id']) ? (int) $validated['app_icon_media_id'] : null,
            taxId: self::text($validated['tax_id'] ?? null),
            mapUrl: self::text($validated['map_url'] ?? null),
            mapLatitude: self::coordinate($validated['map_latitude'] ?? null),
            mapLongitude: self::coordinate($validated['map_longitude'] ?? null),
            openingHours: self::openingHours($validated['opening_hours'] ?? null),
            googleSiteVerification: self::text($validated['google_site_verification'] ?? null),
            plausibleDomain: self::hostname($validated['plausible_domain'] ?? null),
            ga4Id: self::text($validated['ga4_id'] ?? null),
            gtmId: self::text($validated['gtm_id'] ?? null),
            metaPixelId: self::text($validated['meta_pixel_id'] ?? null),
            chatProvider: self::text($validated['chat_provider'] ?? null),
            chatWidgetId: self::text($validated['chat_widget_id'] ?? null),
            contactRecipients: array_values(array_map(
                fn (mixed $email): string => trim((string) $email),
                (array) ($validated['contact_recipients'] ?? []),
            )),
            contactAutoReply: (bool) $validated['contact_auto_reply'],
            leadReminder: isset($validated['lead_reminder_hours'])
                ? LeadReminderDelay::from((int) $validated['lead_reminder_hours'])
                : null,
            defaultContentFormat: isset($validated['default_content_format'])
                ? ContentFormat::from((string) $validated['default_content_format'])
                : null,
            showLoginLink: isset($validated['show_login_link']) ? (bool) $validated['show_login_link'] : null,
            stickyHeader: isset($validated['sticky_header']) ? (bool) $validated['sticky_header'] : null,
            opsAlertEmails: $this->has('ops_alert_emails') ? self::emails($validated['ops_alert_emails'] ?? null) : null,
            opsReportEmails: $this->has('ops_report_emails') ? self::emails($validated['ops_report_emails'] ?? null) : null,
            announcementEnabled: (bool) $validated['announcement_enabled'],
            announcementTone: AnnouncementTone::from((string) $validated['announcement_tone']),
            announcementDisplay: AnnouncementDisplay::tryFrom((string) ($validated['announcement_display'] ?? '')) ?? AnnouncementDisplay::Bar,
            announcementLinkUrl: self::text($validated['announcement_link_url'] ?? null),
            announcementStartsAt: isset($validated['announcement_starts_on'])
                ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $validated['announcement_starts_on'])?->startOfDay()
                : null,
            announcementEndsAt: isset($validated['announcement_ends_on'])
                ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $validated['announcement_ends_on'])?->endOfDay()
                : null,
            articleDisplay: isset($validated['article_display'])
                ? array_map(static fn (mixed $value): bool => (bool) $value, (array) $validated['article_display'])
                : null,
        );
    }

    /**
     * Seven days Monday first, or null when no day is open.
     *
     * @return list<OpeningHoursDayData>|null
     */
    private static function openingHours(mixed $hours): ?array
    {
        if (! is_array($hours)) {
            return null;
        }

        $rows = [];
        foreach (Weekday::cases() as $day) {
            $times = is_array($hours[$day->value] ?? null) ? $hours[$day->value] : [];
            $rows[] = [
                'day' => $day->value,
                'opens' => self::text($times['opens'] ?? null),
                'closes' => self::text($times['closes'] ?? null),
            ];
        }

        $week = OpeningHoursDayData::week($rows);

        return $week !== null && array_filter($week, fn (OpeningHoursDayData $day): bool => $day->isOpen()) !== []
            ? $week
            : null;
    }

    /**
     * Every theme that works, plus the saved one: a theme that broke after an
     * update must not block the other settings.
     *
     * @return list<string>
     */
    private function themes(): array
    {
        $saved = SiteSetting::query()->whereKey(SiteSetting::SINGLETON_ID)->value('theme');

        return [...array_keys(app(ThemeCatalogue::class)->all()), ...(is_string($saved) ? [$saved] : [])];
    }

    /**
     * A clean DAM image with generated variants (as for article covers).
     */
    private function cleanImage(): Exists
    {
        return Rule::exists('media_assets', 'id')->where(function (Builder $query): void {
            $query->where('status', MediaStatus::Clean->value)
                ->whereIn('mime', MediaAsset::IMAGE_MIMES)
                ->whereNotNull('variants');
        });
    }

    /**
     * A clean DAM image usable as the installed app icon: square and at
     * least 512 px, the size installable web apps need.
     */
    private function appIcon(): Exists
    {
        return Rule::exists('media_assets', 'id')->where(function (Builder $query): void {
            $query->where('status', MediaStatus::Clean->value)
                ->whereIn('mime', MediaAsset::IMAGE_MIMES)
                ->whereNotNull('variants')
                ->whereColumn('width', 'height')
                ->where('width', '>=', 512);
        });
    }

    /**
     * @return list<string>
     */
    private function locales(): array
    {
        return app(LocalizationConfig::class)->getPublicLocales();
    }

    /**
     * Coordinates are stored with six decimals (about ten centimetres).
     */
    private static function coordinate(mixed $value): ?float
    {
        return is_numeric($value) ? round((float) $value, 6) : null;
    }

    /**
     * Up to five distinct, valid addresses separated by commas; an empty
     * value is allowed and means "use the server setting".
     */
    private function emailList(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || trim($value) === '') {
                return;
            }

            $addresses = array_map(trim(...), explode(',', $value));

            if (count($addresses) > self::MAX_RECIPIENTS) {
                $fail(__('admin.siteSettings.errors.opsEmailsTooMany', ['max' => self::MAX_RECIPIENTS]));

                return;
            }

            foreach ($addresses as $address) {
                if (Validator::make(['email' => $address], ['email' => ['required', 'string', 'max:254', 'email:rfc,strict']])->fails()) {
                    $fail(__('admin.siteSettings.errors.opsEmailsInvalid'));

                    return;
                }
            }

            if (count(array_unique(array_map(mb_strtolower(...), $addresses))) !== count($addresses)) {
                $fail(__('admin.siteSettings.errors.opsEmailsDuplicate'));
            }
        };
    }

    /**
     * The list as stored: trimmed addresses joined by ", "; empty means
     * cleared.
     */
    private static function emails(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        return implode(', ', array_filter(array_map(trim(...), explode(',', $value)), fn (string $address): bool => $address !== ''));
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Host names are case-insensitive; Plausible matches the lowercase form.
     */
    private static function hostname(mixed $value): ?string
    {
        $value = self::text($value);

        return $value === null ? null : strtolower($value);
    }
}
