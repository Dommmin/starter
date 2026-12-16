<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SmsSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * SMSAPI access set by an administrator on the System page. Singleton: the
 * only row has id {@see self::SINGLETON_ID}. The token is encrypted with
 * APP_KEY, hidden from serialization and never sent to the browser.
 * Attributes are written by UpdateSmsSettings only (no mass assignment).
 *
 * @property int $id
 * @property string|null $api_token
 * @property string|null $sender_name
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class SmsSetting extends Model
{
    /** @use HasFactory<SmsSettingFactory> */
    use HasFactory;

    public const int SINGLETON_ID = 1;

    public $incrementing = false;

    protected $keyType = 'int';

    /**
     * @var list<string>
     */
    protected $hidden = ['api_token'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'api_token' => 'encrypted',
            'sender_name' => 'string',
            'updated_by' => 'integer',
        ];
    }
}
