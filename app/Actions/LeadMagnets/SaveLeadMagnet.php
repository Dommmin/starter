<?php

namespace App\Actions\LeadMagnets;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\LeadMagnet;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Create, change or delete a material in one transaction with an audit entry.
 */
class SaveLeadMagnet
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /**
     * @param  array{slug: string, content: array<string, array<string, string>>, media_asset_id: int, cover_media_id: int|null, enabled: bool}  $attributes
     *
     * @throws ValidationException When the material changed in the meantime (`conflict`).
     */
    public function handle(?LeadMagnet $magnet, array $attributes, User $actor, ?string $expectedUpdatedAt = null): LeadMagnet
    {
        return DB::transaction(function () use ($magnet, $attributes, $actor, $expectedUpdatedAt): LeadMagnet {
            $isNew = $magnet === null;

            if ($magnet !== null) {
                $magnet = LeadMagnet::query()->whereKey($magnet->id)->lockForUpdate()->firstOrFail();
                $expected = $expectedUpdatedAt === null ? null : Carbon::parse($expectedUpdatedAt)->getTimestamp();

                if ($magnet->updated_at?->getTimestamp() !== $expected) {
                    throw ValidationException::withMessages(['conflict' => __('admin.leadMagnets.conflict')]);
                }
            }

            $magnet ??= new LeadMagnet;
            $magnet->fill($attributes);

            $changes = [];
            foreach (array_keys($attributes) as $field) {
                if ($isNew || $magnet->isDirty($field)) {
                    $changes[$field] = RecordAuditEvent::change($isNew ? null : $magnet->getOriginal($field), $magnet->getAttribute($field));
                }
            }

            $magnet->updated_by = $actor->id;
            // Always bumps updated_at, so every save is a new version.
            $magnet->touch();

            $this->audit->handle($isNew ? AuditAction::LeadMagnetCreated : AuditAction::LeadMagnetUpdated, $magnet, $actor, $changes);

            return $magnet;
        });
    }

    public function delete(LeadMagnet $magnet, User $actor): void
    {
        DB::transaction(function () use ($magnet, $actor): void {
            $this->audit->handle(AuditAction::LeadMagnetDeleted, $magnet, $actor, [
                'slug' => RecordAuditEvent::change($magnet->slug, null),
                'content' => RecordAuditEvent::change($magnet->content, null),
            ]);

            $magnet->delete();
        });
    }
}
