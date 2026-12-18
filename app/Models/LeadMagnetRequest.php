<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\LeadMagnetRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one subscriber asked for. The times of the request are the record, so
 * the trail lives exactly as long as the subscriber.
 *
 * @property int $id
 * @property int $lead_magnet_id
 * @property int $newsletter_subscriber_id
 * @property string $source
 * @property CarbonImmutable $requested_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $last_sent_at
 * @property CarbonImmutable|null $first_downloaded_at
 */
#[Fillable(['lead_magnet_id', 'newsletter_subscriber_id', 'source', 'requested_at', 'delivered_at', 'last_sent_at', 'first_downloaded_at'])]
class LeadMagnetRequest extends Model
{
    /** @use HasFactory<LeadMagnetRequestFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requested_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'last_sent_at' => 'immutable_datetime',
            'first_downloaded_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<LeadMagnet, $this>
     */
    public function magnet(): BelongsTo
    {
        return $this->belongsTo(LeadMagnet::class, 'lead_magnet_id');
    }
}
