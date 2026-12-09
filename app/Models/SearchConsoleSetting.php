<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SearchConsoleSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Google Search Console connection set by an administrator (owner approval
 * 2026-12-09). Singleton: the only row has id {@see self::SINGLETON_ID}. The
 * private key of the service account is encrypted with APP_KEY, hidden from
 * serialization and never sent to the browser. Attributes are written by
 * UpdateSearchConsoleSettings only (no mass assignment).
 *
 * @property int $id
 * @property string $site_url Property as Search Console names it.
 * @property string $client_email
 * @property string $private_key
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class SearchConsoleSetting extends Model
{
    /** @use HasFactory<SearchConsoleSettingFactory> */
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
            'private_key' => 'encrypted',
            'updated_by' => 'integer',
        ];
    }
}
