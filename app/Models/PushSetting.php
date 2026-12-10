<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PushSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * VAPID keys of browser push, generated on the System page. Singleton: the
 * only row has id {@see self::SINGLETON_ID}. The private key is encrypted
 * with APP_KEY, hidden from serialization and never sent to the browser.
 * Attributes are written by UpdatePushSettings only (no mass assignment).
 *
 * @property int $id
 * @property string|null $public_key
 * @property string|null $private_key
 * @property string|null $contact_email
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class PushSetting extends Model
{
    /** @use HasFactory<PushSettingFactory> */
    use HasFactory;

    public const int SINGLETON_ID = 1;

    public $incrementing = false;

    protected $keyType = 'int';

    /**
     * @var list<string>
     */
    protected $hidden = ['private_key'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'public_key' => 'string',
            'private_key' => 'encrypted',
            'contact_email' => 'string',
            'updated_by' => 'integer',
        ];
    }

    public function isEnabled(): bool
    {
        return filled($this->public_key) && filled($this->private_key);
    }
}
