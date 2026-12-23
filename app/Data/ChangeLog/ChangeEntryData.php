<?php

namespace App\Data\ChangeLog;

use App\Actions\Content\ApplySnapshot;
use App\Enums\ChangeOperation;
use App\Models\ChangeEntry;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use App\Support\Assistant\SiteSettingsProposal;
use App\Support\Audit\AuditSubjectLinks;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One step of a change set as the panel shows it: which record it changed,
 * what it changed and whether it was undone. The states stored before and
 * after the step never leave the server.
 */
#[TypeScript]
class ChangeEntryData extends Data
{
    /**
     * @param  string|null  $subjectType  Type key of the record (`page`, `service`…); null for a type the panel does not link.
     * @param  string  $title  Title of the record after the step, or `<type> #<id>` when no title is stored.
     * @param  list<string>  $changedFields  Flattened keys the step changed; empty after pruning.
     * @param  bool  $pruned  True when retention removed the stored states; such a step cannot be undone.
     * @param  string|null  $editUrl  Null when the record is gone or the viewer may not open it.
     * @param  list<array{field: string, before: string|null, after: string|null}>  $settingsChanges  Site settings steps only: the values the proposal changes, for the allowlisted keys. Other steps never expose their stored states.
     */
    public function __construct(
        public int $id,
        public int $position,
        public ?string $subjectType,
        public int $subjectId,
        public ChangeOperation $operation,
        public string $title,
        public array $changedFields,
        public ?string $undoneAt,
        public bool $pruned,
        public ?string $editUrl,
        public array $settingsChanges = [],
    ) {}

    public static function fromEntry(ChangeEntry $entry, User $viewer): self
    {
        $type = AuditSubjectLinks::isSiteSettings($entry->subject_type)
            ? AuditSubjectLinks::SITE_SETTINGS
            : AuditSubjectLinks::typeFor($entry->subject_type);

        return new self(
            id: $entry->id,
            position: $entry->position,
            subjectType: $type,
            subjectId: $entry->subject_id,
            operation: $entry->operation,
            title: self::title($entry, $type),
            changedFields: ApplySnapshot::changedFields($entry->before ?? [], $entry->after ?? []),
            undoneAt: $entry->undone_at?->toIso8601String(),
            pruned: $entry->pruned_at !== null,
            editUrl: AuditSubjectLinks::urlFor($entry->subject_type, $entry->subject_id, $viewer),
            settingsChanges: $type === AuditSubjectLinks::SITE_SETTINGS ? self::settingsChanges($entry) : [],
        );
    }

    /**
     * What a settings proposal changes: the public texts of the keys on the
     * allowed list (no secrets are among them), before and after. A key
     * outside the list in a stored state is never shown.
     *
     * @return list<array{field: string, before: string|null, after: string|null}>
     */
    private static function settingsChanges(ChangeEntry $entry): array
    {
        $before = $entry->before ?? [];
        $after = $entry->after ?? [];
        $changes = [];

        foreach (array_keys($after) as $key) {
            $key = (string) $key;

            if (! SiteSettingsProposal::isAllowed($key)) {
                continue;
            }

            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;

            if ($old === $new) {
                continue;
            }

            $changes[] = [
                'field' => $key,
                'before' => is_string($old) ? $old : null,
                'after' => is_string($new) ? $new : null,
            ];
        }

        return $changes;
    }

    /**
     * The title the record had after the step, from the default language of
     * the site; the state before the step when nothing is stored after it
     * (a deleted menu item keeps only its removal).
     */
    private static function title(ChangeEntry $entry, ?string $type): string
    {
        if ($type === AuditSubjectLinks::SITE_SETTINGS) {
            return __('admin.changeSets.siteSettingsTitle');
        }

        foreach ([$entry->after, $entry->before] as $state) {
            $title = is_array($state) ? self::titleOf($state) : null;

            if ($title !== null) {
                return $title;
            }
        }

        return sprintf('%s #%d', $type ?? 'record', $entry->subject_id);
    }

    /**
     * The title of the default language of the site first, then the title
     * the record itself carries.
     *
     * @param  array<string, mixed>  $state
     */
    private static function titleOf(array $state): ?string
    {
        $translations = is_array($state['translations'] ?? null) ? $state['translations'] : [];
        $default = app(LocalizationConfig::class)->getPublicDefault();
        $fields = [...$state, ...(is_array($translations[$default] ?? null) ? $translations[$default] : [])];

        foreach (['title', 'name', 'question', 'label'] as $key) {
            $value = $fields[$key] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
