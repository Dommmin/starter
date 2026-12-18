<?php

namespace App\Data\Admin\Audit;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of the admin audit list: who changed which fields and, for the
 * fields whose content may be shown, the value before and after the change.
 */
#[TypeScript]
class AuditLogListItemData extends Data
{
    /**
     * @param  string|null  $actorName  Null for console/system entries or a deleted actor.
     * @param  string  $subjectType  Short subject name, e.g. `page` or `user`.
     * @param  string|null  $subjectUrl  Edit URL of the record; null when it no longer exists or its type is not linked.
     * @param  list<string>  $changedFields
     * @param  list<AuditChangeData>  $changes  Same order as the changed fields.
     */
    public function __construct(
        public int $id,
        public ?string $createdAt,
        public ?string $actorName,
        public AuditAction $action,
        public string $subjectType,
        public ?int $subjectId,
        public ?string $subjectUrl,
        public array $changedFields,
        public array $changes,
    ) {}

    /**
     * Requires the `actor` relation to be eager loaded.
     */
    public static function fromAuditLog(AuditLog $log, ?string $subjectUrl = null): self
    {
        return new self(
            id: $log->id,
            createdAt: $log->created_at?->toIso8601String(),
            actorName: $log->actor?->name,
            action: $log->action,
            subjectType: strtolower(class_basename($log->subject_type)),
            subjectId: $log->subject_id,
            subjectUrl: $subjectUrl,
            changedFields: array_map(strval(...), array_keys($log->changes ?? [])),
            changes: array_map(
                fn (int|string $field, mixed $change): AuditChangeData => AuditChangeData::fromChange((string) $field, $change),
                array_keys($log->changes ?? []),
                array_values($log->changes ?? []),
            ),
        );
    }
}
