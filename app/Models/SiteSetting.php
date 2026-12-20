<?php

namespace App\Models;

use App\Casts\JsonArray;
use App\Enums\AnnouncementDisplay;
use App\Enums\AnnouncementTone;
use App\Enums\ContentFormat;
use App\Enums\LeadReminderDelay;
use App\Enums\ThemePreference;
use Carbon\CarbonImmutable;
use Database\Factories\SiteSettingFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Site-wide settings managed by administrators: brand name, logo, public
 * contact details, social profiles, default SEO image, the recipient of
 * contact form messages, appearance (accent, typography, default theme,
 * favicon), company details and publication switches (coming soon,
 * noindex, maintenance) and the announcement bar. Singleton: the only row has id
 * {@see self::SINGLETON_ID}; the application never inserts another one.
 * Attributes are written by UpdateSiteSettings only (no mass assignment).
 *
 * @property int $id
 * @property string $site_name
 * @property int|null $logo_media_id
 * @property int|null $og_image_media_id
 * @property string|null $contact_email
 * @property string|null $contact_phone
 * @property string|null $address_line
 * @property string|null $postal_code
 * @property string|null $city
 * @property string|null $country_code
 * @property string|null $contact_recipient_email Fallback recipient (first of `contact_recipients`).
 * @property list<string>|null $contact_recipients Up to five contact form recipients.
 * @property bool $contact_auto_reply
 * @property string|null $ops_alert_emails Comma-separated alert recipients; null: `OPS_ALERT_EMAIL`.
 * @property string|null $ops_report_emails Comma-separated weekly report recipients; null: `REPORT_EMAIL`.
 * @property array<string, string>|null $social_links Keyed by SocialNetwork value.
 * @property string|null $theme Slug of the public theme; null: `APP_THEME`.
 * @property ThemePreference $default_theme
 * @property int|null $favicon_media_id
 * @property int|null $app_icon_media_id Square image (at least 512 px) for the web app manifest.
 * @property string|null $tax_id
 * @property string|null $map_url
 * @property float|null $map_latitude Both coordinates are set together or not at all.
 * @property float|null $map_longitude
 * @property list<array{day: string, opens: string|null, closes: string|null}>|null $opening_hours One row per Weekday; both times null = closed.
 * @property string|null $google_site_verification
 * @property string|null $plausible_domain Null: `PLAUSIBLE_DOMAIN` applies.
 * @property string|null $ga4_id
 * @property string|null $gtm_id
 * @property string|null $meta_pixel_id
 * @property string|null $chat_provider
 * @property string|null $chat_widget_id
 * @property bool $coming_soon
 * @property bool $noindex
 * @property bool $maintenance
 * @property CarbonImmutable|null $maintenance_until Planned end of the works; null = not given.
 * @property bool $announcement_enabled
 * @property AnnouncementTone $announcement_tone
 * @property AnnouncementDisplay $announcement_display
 * @property LeadReminderDelay $lead_reminder_hours
 * @property ContentFormat $default_content_format Editor of new page and article content.
 * @property bool $show_login_link Sign-in link for guests in the public header.
 * @property bool $sticky_header Public header stays on top while scrolling and narrows.
 * @property string|null $announcement_link_url Relative path or http(s) URL.
 * @property CarbonImmutable|null $announcement_starts_at Null = shown right away.
 * @property CarbonImmutable|null $announcement_ends_at Last moment shown; null = no end.
 * @property array<string, bool>|null $article_display Switches of the article page; null = all on.
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, SiteSettingTranslation> $translations
 * @property-read MediaAsset|null $logo
 * @property-read MediaAsset|null $ogImage
 * @property-read MediaAsset|null $favicon
 * @property-read MediaAsset|null $appIcon
 */
class SiteSetting extends Model
{
    /** @use HasFactory<SiteSettingFactory> */
    use HasFactory;

    public const int SINGLETON_ID = 1;

    /** Switchable elements of the public article page. */
    public const array ARTICLE_DISPLAY = ['reading_time', 'toc', 'related', 'neighbours', 'updated_at', 'author'];

    public $incrementing = false;

    protected $keyType = 'int';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'site_name' => 'string',
            'logo_media_id' => 'integer',
            'og_image_media_id' => 'integer',
            'contact_email' => 'string',
            'contact_phone' => 'string',
            'address_line' => 'string',
            'postal_code' => 'string',
            'city' => 'string',
            'country_code' => 'string',
            'contact_recipient_email' => 'string',
            'contact_recipients' => JsonArray::class,
            'contact_auto_reply' => 'boolean',
            'lead_reminder_hours' => LeadReminderDelay::class,
            'default_content_format' => ContentFormat::class,
            'show_login_link' => 'boolean',
            'sticky_header' => 'boolean',
            'social_links' => JsonArray::class,
            'default_theme' => ThemePreference::class,
            'favicon_media_id' => 'integer',
            'app_icon_media_id' => 'integer',
            'tax_id' => 'string',
            'map_url' => 'string',
            'map_latitude' => 'float',
            'map_longitude' => 'float',
            'opening_hours' => JsonArray::class,
            'google_site_verification' => 'string',
            'plausible_domain' => 'string',
            'ga4_id' => 'string',
            'gtm_id' => 'string',
            'meta_pixel_id' => 'string',
            'chat_provider' => 'string',
            'chat_widget_id' => 'string',
            'coming_soon' => 'boolean',
            'noindex' => 'boolean',
            'maintenance' => 'boolean',
            'maintenance_until' => 'datetime',
            'announcement_enabled' => 'boolean',
            'announcement_tone' => AnnouncementTone::class,
            'announcement_display' => AnnouncementDisplay::class,
            'announcement_link_url' => 'string',
            'announcement_starts_at' => 'datetime',
            'announcement_ends_at' => 'datetime',
            'article_display' => JsonArray::class,
            'updated_by' => 'integer',
        ];
    }

    /**
     * Every switch of the article page; anything not saved is on.
     *
     * @return array{reading_time: bool, toc: bool, related: bool, neighbours: bool, updated_at: bool, author: bool}
     */
    public function articleDisplay(): array
    {
        $saved = $this->article_display ?? [];

        return [
            'reading_time' => (bool) ($saved['reading_time'] ?? true),
            'toc' => (bool) ($saved['toc'] ?? true),
            'related' => (bool) ($saved['related'] ?? true),
            'neighbours' => (bool) ($saved['neighbours'] ?? true),
            'updated_at' => (bool) ($saved['updated_at'] ?? true),
            'author' => (bool) ($saved['author'] ?? true),
        ];
    }

    /**
     * @return HasMany<SiteSettingTranslation, $this>
     */
    public function translations(): HasMany
    {
        return $this->hasMany(SiteSettingTranslation::class);
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function logo(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'logo_media_id');
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function ogImage(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'og_image_media_id');
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function favicon(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'favicon_media_id');
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function appIcon(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'app_icon_media_id');
    }
}
