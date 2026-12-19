<?php

namespace App\Models;

use App\Enums\NewsletterDelivery;
use Database\Factories\NewsletterSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Newsletter settings of the panel. Singleton: the only row has id
 * {@see self::SINGLETON_ID}. Secrets are encrypted with APP_KEY, hidden from
 * serialization and never sent to the browser.
 *
 * @property int $id
 * @property NewsletterDelivery $delivery
 * @property string|null $ses_region
 * @property string|null $ses_smtp_username
 * @property string|null $ses_smtp_password
 * @property string|null $ses_configuration_set
 * @property string|null $ses_sns_topic_arn
 * @property int $ses_rate_per_second
 * @property string|null $from_name
 * @property string|null $from_address
 * @property string|null $mailerlite_api_key
 * @property string|null $mailerlite_webhook_secret
 * @property string|null $mailerlite_group_id
 * @property int|null $lead_magnet_media_id
 * @property int|null $updated_by
 * @property-read MediaAsset|null $leadMagnet
 */
class NewsletterSetting extends Model
{
    /** @use HasFactory<NewsletterSettingFactory> */
    use HasFactory;

    public const int SINGLETON_ID = 1;

    public $incrementing = false;

    protected $keyType = 'int';

    /**
     * @var list<string>
     */
    protected $hidden = ['mailerlite_api_key', 'mailerlite_webhook_secret', 'ses_smtp_username', 'ses_smtp_password'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['delivery' => 'app', 'ses_rate_per_second' => 10];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'delivery' => NewsletterDelivery::class,
            'ses_smtp_username' => 'encrypted',
            'ses_smtp_password' => 'encrypted',
            'ses_rate_per_second' => 'integer',
            'mailerlite_api_key' => 'encrypted',
            'mailerlite_webhook_secret' => 'encrypted',
            'lead_magnet_media_id' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public static function current(): self
    {
        return self::query()->find(self::SINGLETON_ID) ?? (new self)->forceFill(['id' => self::SINGLETON_ID]);
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function leadMagnet(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'lead_magnet_media_id');
    }
}
