<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TurnstileSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Cloudflare Turnstile keys set by an administrator on the System page
 * (owner approval 2026-12-09). Singleton: the only row has id
 * {@see self::SINGLETON_ID}. The secret key is encrypted with APP_KEY,
 * hidden from serialization and never sent to the browser; the site key is
 * public. Turnstile is on only while both keys are stored. Attributes are
 * written by UpdateTurnstileSettings only (no mass assignment).
 *
 * @property int $id
 * @property string|null $site_key
 * @property string|null $secret_key
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class TurnstileSetting extends Model
{
    /** @use HasFactory<TurnstileSettingFactory> */
    use HasFactory;

    public const int SINGLETON_ID = 1;

    public $incrementing = false;

    protected $keyType = 'int';

    /**
     * @var list<string>
     */
    protected $hidden = ['secret_key'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'site_key' => 'string',
            'secret_key' => 'encrypted',
            'updated_by' => 'integer',
        ];
    }

    public function isEnabled(): bool
    {
        return filled($this->site_key) && filled($this->secret_key);
    }
}
