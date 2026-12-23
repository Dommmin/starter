<?php

namespace App\Actions\Settings;

use App\Actions\Audit\RecordAuditEvent;
use App\Data\Settings\OpeningHoursDayData;
use App\Data\Settings\SiteSettingsInputData;
use App\Data\Settings\SiteSettingTranslationInputData;
use App\Enums\AuditAction;
use App\Enums\SocialNetwork;
use App\Exceptions\SiteSettingsConflict;
use App\Http\Requests\Admin\Settings\UpdateSiteSettingsRequest;
use App\Models\CustomTheme;
use App\Models\SiteSetting;
use App\Models\SiteSettingTranslation;
use App\Models\User;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Services\Localization\LocalizationConfig;
use App\Support\Assistant\SiteSettingsProposal;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Write side of the site settings singleton (id = SiteSetting::SINGLETON_ID).
 *
 * Both entry points lock the row inside a transaction (creating it on the
 * first save), record `site_settings.updated` with the changed public
 * values, and forget the settings cache after commit. The contact form
 * recipient is audited only as "changed", without its value.
 *
 * - handle(): complete update from the admin form with optimistic locking
 *   (`expectedUpdatedAt` = version the form was loaded with, null when the
 *   settings were never saved).
 * - updateSiteName(): partial update of the brand name only, without a
 *   version check (console / init-project; `$actor` = null).
 * - updatePublication(): the coming soon and noindex switches of the
 *   System page, without a version check.
 * - updateMaintenance(): the maintenance switch and its planned end, also
 *   without a version check.
 * - updateFields(): the short list of settings the assistant may propose
 *   (SiteSettingsProposal), published from a change set or restored by an
 *   undo; a field a person changed in the meantime is a conflict.
 */
class UpdateSiteSettings
{
    /**
     * Setting attributes whose old and new values are safe to audit.
     */
    private const array AUDITED_FIELDS = [
        'site_name',
        'logo_media_id',
        'og_image_media_id',
        'contact_email',
        'contact_phone',
        'address_line',
        'postal_code',
        'city',
        'country_code',
        'social_links',
        'theme',
        'default_theme',
        'favicon_media_id',
        'app_icon_media_id',
        'tax_id',
        'map_url',
        'map_latitude',
        'map_longitude',
        'opening_hours',
        'google_site_verification',
        'plausible_domain',
        'ga4_id',
        'gtm_id',
        'meta_pixel_id',
        'chat_provider',
        'chat_widget_id',
        'coming_soon',
        'noindex',
        'maintenance',
        'maintenance_until',
        'contact_auto_reply',
        'lead_reminder_hours',
        'default_content_format',
        'show_login_link',
        'sticky_header',
        'announcement_enabled',
        'announcement_tone',
        'announcement_display',
        'announcement_link_url',
        'announcement_starts_at',
        'announcement_ends_at',
        'article_display',
    ];

    private const array TRANSLATION_FIELDS = [
        'tagline',
        'footer_text',
        'seo_title',
        'seo_description',
        'auto_reply_text',
        'announcement_text',
        'announcement_link_label',
        'cookie_banner_title',
        'cookie_banner_description',
    ];

    public function __construct(
        private readonly RecordAuditEvent $audit,
        private readonly SiteSettingsRepository $settings,
        private readonly LocalizationConfig $localization,
    ) {}

    /**
     * Replace every setting and the translations of all active public
     * locales; locales missing from the input (or empty) lose their texts.
     *
     * @param  User|null  $actor  Null for console commands.
     *
     * @throws ValidationException When the settings changed (`conflict`) or the chosen theme was deleted (`theme`) in the meantime.
     */
    public function handle(SiteSettingsInputData $input, ?User $actor, ?string $expectedUpdatedAt): SiteSetting
    {
        return $this->persist($actor, function (SiteSetting $settings) use ($input, $expectedUpdatedAt): array {
            if (! $this->isVersion($settings, $expectedUpdatedAt)) {
                throw ValidationException::withMessages([
                    'conflict' => __('admin.siteSettings.conflict'),
                ]);
            }

            $this->guardChosenTheme($settings, $input->theme);

            $settings->forceFill([
                'site_name' => $input->siteName,
                'logo_media_id' => $input->logoMediaId,
                'og_image_media_id' => $input->ogImageMediaId,
                'contact_email' => $input->contactEmail,
                'contact_phone' => $input->contactPhone,
                'address_line' => $input->addressLine,
                'postal_code' => $input->postalCode,
                'city' => $input->city,
                'country_code' => $input->countryCode,
                // The first listed recipient also fills the single fallback column.
                'contact_recipient_email' => $input->contactRecipients[0] ?? $input->contactRecipientEmail,
                'contact_recipients' => $input->contactRecipients === [] ? null : $input->contactRecipients,
                'contact_auto_reply' => $input->contactAutoReply,
                ...($input->opsAlertEmails === null ? [] : ['ops_alert_emails' => $input->opsAlertEmails === '' ? null : $input->opsAlertEmails]),
                ...($input->opsReportEmails === null ? [] : ['ops_report_emails' => $input->opsReportEmails === '' ? null : $input->opsReportEmails]),
                ...($input->leadReminder === null ? [] : ['lead_reminder_hours' => $input->leadReminder]),
                ...($input->defaultContentFormat === null ? [] : ['default_content_format' => $input->defaultContentFormat]),
                ...($input->showLoginLink === null ? [] : ['show_login_link' => $input->showLoginLink]),
                ...($input->stickyHeader === null ? [] : ['sticky_header' => $input->stickyHeader]),
                'social_links' => $this->orderedSocialLinks($input->socialLinks),
                'theme' => $input->theme,
                'default_theme' => $input->defaultTheme,
                'favicon_media_id' => $input->faviconMediaId,
                'app_icon_media_id' => $input->appIconMediaId,
                'tax_id' => $input->taxId,
                'map_url' => $input->mapUrl,
                'map_latitude' => $input->mapLatitude,
                'map_longitude' => $input->mapLongitude,
                'opening_hours' => $input->openingHours === null
                    ? null
                    : array_map(fn (OpeningHoursDayData $day): array => $day->toRow(), $input->openingHours),
                'google_site_verification' => $input->googleSiteVerification,
                'plausible_domain' => $input->plausibleDomain,
                'ga4_id' => $input->ga4Id,
                'gtm_id' => $input->gtmId,
                'meta_pixel_id' => $input->metaPixelId,
                'chat_provider' => $input->chatProvider,
                'chat_widget_id' => $input->chatWidgetId,
                'announcement_enabled' => $input->announcementEnabled,
                'announcement_tone' => $input->announcementTone,
                'announcement_display' => $input->announcementDisplay,
                'announcement_link_url' => $input->announcementLinkUrl,
                'announcement_starts_at' => $input->announcementStartsAt,
                'announcement_ends_at' => $input->announcementEndsAt,
            ]);

            if ($input->articleDisplay !== null) {
                $settings->article_display = $input->articleDisplay;
            }

            return [
                ...$this->settingChanges($settings),
                ...$this->syncTranslations($settings, $input->translations),
            ];
        });
    }

    /**
     * Change only the brand name (e.g. from the init-project command). The
     * name is validated with the same rules as the admin form.
     *
     * @param  User|null  $actor  Null for console commands.
     *
     * @throws ValidationException When the name is invalid (`site_name`).
     */
    public function updateSiteName(string $siteName, ?User $actor = null): SiteSetting
    {
        $siteName = trim($siteName);

        Validator::make(
            ['site_name' => $siteName],
            ['site_name' => UpdateSiteSettingsRequest::siteNameRules()],
        )->validate();

        return $this->persist($actor, function (SiteSetting $settings) use ($siteName): array {
            $settings->site_name = $siteName;

            return $this->settingChanges($settings);
        });
    }

    public function updateLogo(int $mediaId): SiteSetting
    {
        return $this->persist(null, function (SiteSetting $settings) use ($mediaId): array {
            $settings->logo_media_id = $mediaId;

            return $this->settingChanges($settings);
        });
    }

    /**
     * Turn the coming soon page and the site-wide noindex on or off.
     */
    public function updatePublication(bool $comingSoon, bool $noindex, User $actor): SiteSetting
    {
        return $this->persist($actor, function (SiteSetting $settings) use ($comingSoon, $noindex): array {
            $settings->forceFill(['coming_soon' => $comingSoon, 'noindex' => $noindex]);

            return $this->settingChanges($settings);
        });
    }

    /**
     * Turn the maintenance page on (with the planned end, null = not given)
     * or off; turning it off clears the planned end.
     */
    public function updateMaintenance(bool $maintenance, ?CarbonInterface $until, User $actor): SiteSetting
    {
        return $this->persist($actor, function (SiteSetting $settings) use ($maintenance, $until): array {
            $settings->forceFill([
                'maintenance' => $maintenance,
                'maintenance_until' => $maintenance ? $until : null,
            ]);

            return $this->settingChanges($settings);
        });
    }

    /**
     * Change only the given settings: the keys of SiteSettingsProposal
     * (`site_name`, `social_links.<network>`, `translations.<locale>.<field>`).
     * When `$expectedLive` is given, every changed key it names must still
     * hold that value; otherwise nothing is written.
     *
     * @param  array<string, mixed>  $changes  Values by flat key; anything but text or null is refused.
     * @param  array<string, string|null>|null  $expectedLive  The values the caller started from.
     *
     * @throws InvalidArgumentException When a key is not on the allowed list.
     * @throws SiteSettingsConflict When a changed key no longer holds its expected value.
     */
    public function updateFields(array $changes, User $actor, ?array $expectedLive = null): SiteSetting
    {
        foreach (array_keys($changes) as $key) {
            if (! SiteSettingsProposal::isAllowed((string) $key)) {
                throw new InvalidArgumentException(sprintf('The setting "%s" cannot be changed this way.', $key));
            }
        }

        foreach ($changes as $key => $value) {
            if ($value !== null && ! is_string($value)) {
                throw new InvalidArgumentException(sprintf('The value of "%s" must be text or null.', $key));
            }
        }

        return $this->persist($actor, function (SiteSetting $settings) use ($changes, $expectedLive): array {
            if ($expectedLive !== null) {
                $live = SiteSettingsProposal::values($settings, array_keys($changes));
                $conflicts = array_values(array_filter(
                    array_keys($changes),
                    fn (string $key): bool => array_key_exists($key, $expectedLive) && ($live[$key] ?? null) !== $expectedLive[$key],
                ));

                if ($conflicts !== []) {
                    throw new SiteSettingsConflict($conflicts);
                }
            }

            $social = $settings->social_links ?? [];
            $translated = [];

            foreach ($changes as $key => $value) {
                $key = (string) $key;

                if (str_starts_with($key, 'social_links.')) {
                    $social[substr($key, 13)] = $value;
                } elseif (str_starts_with($key, 'translations.')) {
                    [, $locale, $field] = explode('.', $key);
                    $translated[$locale][$field] = $value;
                } else {
                    $settings->setAttribute($key, $value);
                }
            }

            if ($social !== ($settings->social_links ?? [])) {
                $settings->social_links = $this->orderedSocialLinks($social);
            }

            return [
                ...$this->settingChanges($settings),
                ...$this->writeTranslatedFields($settings, $translated),
            ];
        });
    }

    /**
     * @param  array<string, array<string, string|null>>  $translated  Texts by locale and field.
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function writeTranslatedFields(SiteSetting $settings, array $translated): array
    {
        $changes = [];

        foreach ($translated as $locale => $fields) {
            $translation = $settings->translations()->firstOrNew(['locale' => $locale]);

            foreach ($fields as $field => $value) {
                if (! in_array($field, self::TRANSLATION_FIELDS, true)) {
                    throw new InvalidArgumentException(sprintf('The text "%s" cannot be changed this way.', $field));
                }

                $old = $translation->getAttribute($field);

                if ($old !== $value) {
                    $changes["{$locale}.{$field}"] = RecordAuditEvent::change($old, $value);
                }

                $translation->setAttribute($field, $value);
            }

            $translation->save();
        }

        return $changes;
    }

    /**
     * @param  Closure(SiteSetting): array<string, array{old?: mixed, new?: mixed, redacted?: bool}>  $apply
     */
    private function persist(?User $actor, Closure $apply): SiteSetting
    {
        return DB::transaction(function () use ($actor, $apply): SiteSetting {
            $settings = $this->lockSingleton();
            $changes = $apply($settings);

            if ($changes !== []) {
                $this->audit->handle(AuditAction::SiteSettingsUpdated, $settings, $actor, $changes);
            }

            $now = $settings->freshTimestamp();
            $settings->forceFill([
                'updated_by' => $actor?->id,
                'created_at' => $settings->created_at ?? $now,
                'updated_at' => $now,
            ])->save();

            DB::afterCommit(fn () => $this->settings->forget());

            return $settings;
        });
    }

    /**
     * Lock the singleton row, creating it first when the settings were never
     * saved. `insertOrIgnore` keeps concurrent first saves safe: the loser
     * waits for the winner's row and then fails the version check.
     */
    private function lockSingleton(): SiteSetting
    {
        $settings = SiteSetting::query()->whereKey(SiteSetting::SINGLETON_ID)->lockForUpdate()->first();

        if ($settings !== null) {
            return $settings;
        }

        SiteSetting::query()->insertOrIgnore([
            'id' => SiteSetting::SINGLETON_ID,
            'site_name' => mb_substr($this->settings->siteName(), 0, 120),
        ]);

        return SiteSetting::query()->whereKey(SiteSetting::SINGLETON_ID)->lockForUpdate()->firstOrFail();
    }

    /**
     * DeleteCustomTheme checks the active theme under the lock of the settings
     * row, so a theme chosen here has to be looked for again under that lock.
     *
     * @throws ValidationException
     */
    private function guardChosenTheme(SiteSetting $settings, ?string $theme): void
    {
        if ($theme === null || $theme === $settings->theme || preg_match(CustomTheme::SLUG_PATTERN, $theme) !== 1) {
            return;
        }

        if (CustomTheme::query()->where('slug', $theme)->lockForUpdate()->value('id') === null) {
            throw ValidationException::withMessages(['theme' => __('admin.themes.chosenDeleted')]);
        }
    }

    private function isVersion(SiteSetting $settings, ?string $expectedUpdatedAt): bool
    {
        $expected = $expectedUpdatedAt === null ? null : Carbon::parse($expectedUpdatedAt)->getTimestamp();

        return $settings->updated_at?->getTimestamp() === $expected;
    }

    /**
     * @return array<string, array{old?: mixed, new?: mixed, redacted?: bool}>
     */
    private function settingChanges(SiteSetting $settings): array
    {
        $changes = [];

        foreach (self::AUDITED_FIELDS as $field) {
            if ($settings->isDirty($field)) {
                $changes[$field] = RecordAuditEvent::change($settings->getOriginal($field), $settings->getAttribute($field));
            }
        }

        foreach (['contact_recipient_email', 'contact_recipients', 'ops_alert_emails', 'ops_report_emails'] as $field) {
            if ($settings->isDirty($field)) {
                $changes[$field] = RecordAuditEvent::redacted();
            }
        }

        return $changes;
    }

    /**
     * @param  array<string, SiteSettingTranslationInputData>  $translations
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function syncTranslations(SiteSetting $settings, array $translations): array
    {
        $existing = $settings->translations()->get()->keyBy('locale');
        $changes = [];

        foreach ($this->localization->getPublicLocales() as $locale) {
            $input = $translations[$locale] ?? null;
            /** @var SiteSettingTranslation|null $translation */
            $translation = $existing->get($locale);

            if ($input === null || $input->isEmpty()) {
                if ($translation !== null) {
                    foreach (self::TRANSLATION_FIELDS as $field) {
                        if ($translation->getAttribute($field) !== null) {
                            $changes["{$locale}.{$field}"] = RecordAuditEvent::change($translation->getAttribute($field), null);
                        }
                    }

                    $translation->delete();
                }

                continue;
            }

            $translation ??= $settings->translations()->make(['locale' => $locale]);
            $translation->fill([
                'tagline' => $input->tagline,
                'footer_text' => $input->footerText,
                'seo_title' => $input->seoTitle,
                'seo_description' => $input->seoDescription,
                'auto_reply_text' => $input->autoReplyText,
                'announcement_text' => $input->announcementText,
                'announcement_link_label' => $input->announcementLinkLabel,
                'cookie_banner_title' => $input->cookieBannerTitle,
                'cookie_banner_description' => $input->cookieBannerDescription,
            ]);

            foreach (self::TRANSLATION_FIELDS as $field) {
                $old = $translation->exists ? $translation->getOriginal($field) : null;
                $new = $translation->getAttribute($field);

                if ($old !== $new) {
                    $changes["{$locale}.{$field}"] = RecordAuditEvent::change($old, $new);
                }
            }

            $translation->save();
        }

        return $changes;
    }

    /**
     * Allowed networks in enum order; null when no link is set.
     *
     * @param  array<string, string>  $links
     * @return array<string, string>|null
     */
    private function orderedSocialLinks(array $links): ?array
    {
        $ordered = [];

        foreach (SocialNetwork::cases() as $network) {
            $url = $links[$network->value] ?? null;

            if (is_string($url) && $url !== '') {
                $ordered[$network->value] = $url;
            }
        }

        return $ordered === [] ? null : $ordered;
    }
}
