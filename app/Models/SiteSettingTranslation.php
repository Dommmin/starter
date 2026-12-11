<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SiteSettingTranslationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Translated texts of the site settings for one public locale. The site
 * name itself is not translatable.
 *
 * @property int $id
 * @property int $site_setting_id
 * @property string $locale
 * @property string|null $tagline
 * @property string|null $footer_text
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property string|null $auto_reply_text
 * @property string|null $announcement_text Plain text of the announcement bar.
 * @property string|null $announcement_link_label
 * @property string|null $cookie_banner_title Null = default text of the banner.
 * @property string|null $cookie_banner_description
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read SiteSetting $siteSetting
 */
#[Fillable(['locale', 'tagline', 'footer_text', 'seo_title', 'seo_description', 'auto_reply_text', 'announcement_text', 'announcement_link_label', 'cookie_banner_title', 'cookie_banner_description'])]
class SiteSettingTranslation extends Model
{
    /** @use HasFactory<SiteSettingTranslationFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'site_setting_id' => 'integer',
            'locale' => 'string',
            'tagline' => 'string',
            'footer_text' => 'string',
            'seo_title' => 'string',
            'seo_description' => 'string',
            'auto_reply_text' => 'string',
            'announcement_text' => 'string',
            'announcement_link_label' => 'string',
            'cookie_banner_title' => 'string',
            'cookie_banner_description' => 'string',
        ];
    }

    /**
     * @return BelongsTo<SiteSetting, $this>
     */
    public function siteSetting(): BelongsTo
    {
        return $this->belongsTo(SiteSetting::class);
    }
}
