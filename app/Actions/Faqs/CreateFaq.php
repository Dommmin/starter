<?php

namespace App\Actions\Faqs;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\Faq;
use App\Models\User;
use App\Support\Audit\AuditChanges;
use Illuminate\Support\Facades\DB;

/**
 * Create a faq from validated field values. Without a position it goes to
 * the end of the shared order of all languages. With an actor, the new record
 * is audited as `faq.created` in the same transaction.
 */
class CreateFaq
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /**
     * @param  array{question: string, answer: string, locale?: string|null, position?: int|null, published: bool}  $attributes
     * @param  User|null  $actor  Who created it; null for imports and system processes, which are not audited here.
     */
    public function handle(array $attributes, ?User $actor = null): Faq
    {
        return DB::transaction(function () use ($attributes, $actor): Faq {
            if (($attributes['position'] ?? null) === null) {
                $attributes['position'] = self::nextPosition();
            }

            $faq = Faq::query()->create($attributes);

            if ($actor !== null) {
                $this->audit->handle(AuditAction::FaqCreated, $faq, $actor, AuditChanges::created($faq, UpdateFaq::AUDITED_FIELDS, UpdateFaq::REDACTED_FIELDS));
            }

            return $faq;
        });
    }

    /**
     * One past the highest position of all faqs. Concurrent creations may
     * share a position (it is not unique); lists then fall back to `id`.
     */
    public static function nextPosition(): int
    {
        $max = Faq::query()->max('position');

        return is_numeric($max) ? (int) $max + 1 : 1;
    }
}
