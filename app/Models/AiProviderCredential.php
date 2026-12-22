<?php

namespace App\Models;

use App\Enums\AiProvider;
use Carbon\CarbonImmutable;
use Database\Factories\AiProviderCredentialFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Settings and API key an administrator saved for one AI provider (owner
 * approval 2026-12-22), so switching providers loses nothing. The active
 * provider is the one of {@see AiSetting}. The key is encrypted with
 * APP_KEY, hidden from serialization and never sent to the browser.
 * Attributes are written by the actions only (no mass assignment).
 *
 * @property int $id
 * @property AiProvider $provider
 * @property string|null $api_key
 * @property string|null $model
 * @property string|null $url
 * @property string|null $region
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class AiProviderCredential extends Model
{
    /** @use HasFactory<AiProviderCredentialFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $hidden = ['api_key'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => AiProvider::class,
            'api_key' => 'encrypted',
            'updated_by' => 'integer',
        ];
    }

    /**
     * What is saved for every provider, keyed by its value. The active row of
     * `ai_settings` wins over the stored copy, which may be older (a key
     * saved before this table, or by an earlier version of the code).
     *
     * @return array<string, self>
     */
    public static function byProvider(?AiSetting $active = null): array
    {
        $active ??= AiSetting::query()->find(AiSetting::SINGLETON_ID);
        $saved = self::query()->get()->keyBy(fn (self $credential): string => $credential->provider->value)->all();

        if ($active?->provider !== null) {
            $saved[$active->provider->value] = self::fromActive($active);
        }

        return $saved;
    }

    /**
     * An unsaved copy of the active settings.
     */
    public static function fromActive(AiSetting $active): self
    {
        $credential = new self;
        $credential->provider = $active->provider ?? AiProvider::Anthropic;
        $credential->api_key = $active->api_key;
        $credential->model = $active->model;
        $credential->url = $active->url;
        $credential->region = $active->region;
        $credential->updated_by = $active->updated_by;

        return $credential;
    }
}
