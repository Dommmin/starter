<?php

namespace App\Models;

use App\Enums\NewsletterStatus;
use Carbon\CarbonImmutable;
use Database\Factories\NewsletterSubscriberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;

/**
 * An address on the newsletter list. Only `active` ones, confirmed from
 * their own mailbox, receive anything but the confirmation mail.
 *
 * @property int $id
 * @property string $email
 * @property string $locale
 * @property NewsletterStatus $status
 * @property string|null $source
 * @property CarbonImmutable $consented_at
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $unsubscribed_at
 * @property CarbonImmutable|null $created_at
 * @property-read Collection<int, LeadMagnetRequest> $leadMagnetRequests
 */
#[Fillable(['email', 'locale', 'status', 'source', 'consented_at', 'confirmed_at', 'unsubscribed_at'])]
class NewsletterSubscriber extends Model
{
    /** @use HasFactory<NewsletterSubscriberFactory> */
    use HasFactory;

    use MassPrunable;
    use Notifiable;

    /** Days an unconfirmed sign-up is kept. */
    public const int PENDING_DAYS = 30;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => NewsletterStatus::class,
            'consented_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'unsubscribed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<LeadMagnetRequest, $this>
     */
    public function leadMagnetRequests(): HasMany
    {
        return $this->hasMany(LeadMagnetRequest::class);
    }

    /**
     * @return Builder<NewsletterSubscriber>
     */
    public function prunable(): Builder
    {
        return self::query()
            ->where('status', NewsletterStatus::Pending)
            ->where('consented_at', '<', now()->subDays(self::PENDING_DAYS));
    }
}
