<?php

namespace App\Actions\Faqs;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\Faq;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use App\Support\Audit\AuditChanges;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Update a faq with optimistic locking on `updated_at`. A cleared position
 * moves the faq to the end of the shared order of all languages. With an
 * actor, the changed fields are audited as `faq.updated` in the same
 * transaction.
 */
class UpdateFaq
{
    /**
     * Fields whose old and new values are stored in the audit log (all of
     * them are editor-visible, non-sensitive values).
     *
     * @var list<string>
     */
    public const array AUDITED_FIELDS = ['question', 'published'];

    /**
     * Fields whose content never reaches the audit log; only the fact of a
     * change is recorded.
     *
     * @var list<string>
     */
    public const array REDACTED_FIELDS = ['answer'];

    public function __construct(
        private readonly RecordAuditEvent $audit,
        private readonly ContentSnapshots $snapshots,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  Validated field values.
     * @param  string  $expectedUpdatedAt  Version the form was loaded with.
     * @param  User|null  $actor  Who changed it; null for imports and system processes, which are not audited here.
     *
     * @throws ValidationException When the record changed in the meantime (`conflict`).
     */
    public function handle(Faq $faq, array $attributes, string $expectedUpdatedAt, ?User $actor = null): Faq
    {
        return DB::transaction(function () use ($faq, $attributes, $expectedUpdatedAt, $actor): Faq {
            $locked = Faq::query()->whereKey($faq->id)->lockForUpdate()->firstOrFail();

            if ($locked->updated_at?->getTimestamp() !== Carbon::parse($expectedUpdatedAt)->getTimestamp()) {
                throw ValidationException::withMessages([
                    'conflict' => __('admin.faqs.conflict'),
                ]);
            }

            if (array_key_exists('position', $attributes) && $attributes['position'] === null) {
                $attributes['position'] = CreateFaq::nextPosition();
            }

            $previous = $this->snapshots->capture($locked);

            $old = AuditChanges::values($locked, self::AUDITED_FIELDS, self::REDACTED_FIELDS);

            $locked->fill($attributes)
                ->forceFill(['updated_at' => $locked->freshTimestamp()])
                ->save();

            if ($this->snapshots->capture($locked) != $previous) {
                $this->snapshots->record($locked, $actor?->id, $previous);
            }

            if ($actor !== null) {
                $changes = AuditChanges::updated($locked, $old, self::AUDITED_FIELDS, self::REDACTED_FIELDS);
                if ($changes !== []) {
                    $this->audit->handle(AuditAction::FaqUpdated, $locked, $actor, $changes);
                }
            }

            return $locked;
        });
    }
}
