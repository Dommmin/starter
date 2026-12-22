import { usePage } from '@inertiajs/react';
import { History } from 'lucide-react';
import {
    DisclosureCard,
    ItemList,
    Link,
    Stack,
    Text,
} from '@/design-system/primitives';
import { useTranslation, type TranslationFunction } from '@/i18n';
import { abilityLabel } from '@/lib/ability-label';
import { auditFieldLabel } from '@/lib/audit-field-label';
import { index as auditIndex } from '@/routes/admin/audit';

type HistoryProps = {
    recordHistory?: App.Data.Admin.Audit.RecordHistoryData;
};

/** Shown instead of a value that was empty before or after the change. */
const EMPTY_VALUE = '—';

/** Action of a restore; its `revision` change is shown as a sentence. */
const RESTORED_ACTION = 'content.revision_restored';

/**
 * A recorded value as text: booleans as “yes”/“no” in the reader's
 * language, an empty value as a dash.
 */
function changeValue(t: TranslationFunction, value: string | null): string {
    if (value === null) {
        return EMPTY_VALUE;
    }

    if (value === 'true' || value === 'false') {
        return t(`answers.${value === 'true' ? 'yes' : 'no'}`);
    }

    return value;
}

/** The abilities a role lost (old) and gained (new) in one section. */
function permissionChanges(
    t: TranslationFunction,
    change: App.Data.Admin.Audit.AuditChangeData,
): string {
    const labels = (value: string) =>
        value
            .split(', ')
            .map((ability) => abilityLabel(t, ability))
            .join(', ');

    return [
        change.new &&
            t('admin.history.permissionsAdded', { list: labels(change.new) }),
        change.old &&
            t('admin.history.permissionsRemoved', { list: labels(change.old) }),
    ]
        .filter(Boolean)
        .join('; ');
}

/**
 * One line of an entry: the sentence of a restore, or the old and the new
 * value of a field (only the fact of the change for a redacted one).
 */
function changeLine(
    t: TranslationFunction,
    action: string,
    change: App.Data.Admin.Audit.AuditChangeData,
): string {
    if (
        action === RESTORED_ACTION &&
        change.field === 'revision' &&
        !change.redacted
    ) {
        return t('admin.history.restored', {
            revision: change.new ?? EMPTY_VALUE,
        });
    }

    const field = auditFieldLabel(t, change.field);

    if (change.field.startsWith('permissions.') && !change.redacted) {
        return t('admin.history.permissions', {
            field,
            changes: permissionChanges(t, change),
        });
    }

    return change.redacted
        ? t('admin.history.changedOnly', { field })
        : t('admin.history.change', {
              field,
              old: changeValue(t, change.old),
              new: changeValue(t, change.new),
          });
}

/**
 * Change timeline of the edited record: who did what and which fields
 * changed, with the old and the new value where the content may be shown
 * (only the fact of the change otherwise), newest first. Rendered only when
 * the server shares `recordHistory`, i.e. for users who may read the audit
 * log.
 */
export function RecordHistory() {
    const { recordHistory } = usePage<HistoryProps>().props;
    const { t, formatDate } = useTranslation();

    if (!recordHistory) {
        return null;
    }

    // The audit list filtered to this record, when its type can be filtered.
    const recordHref =
        recordHistory.subjectType && recordHistory.subjectId
            ? auditIndex({
                  query: {
                      subject_type: recordHistory.subjectType,
                      subject_id: recordHistory.subjectId,
                  },
              })
            : auditIndex();

    return (
        <DisclosureCard title={t('admin.history.title')} icon={History}>
            <Stack gap="default">
                {recordHistory.entries.length === 0 ? (
                    <Text variant="caption" tone="muted">
                        {t('admin.history.empty')}
                    </Text>
                ) : (
                    <ItemList
                        items={recordHistory.entries.map((entry) => ({
                            id: String(entry.id),
                            content: (
                                <Stack gap="none">
                                    <Text>
                                        {t('admin.history.entry', {
                                            actor:
                                                entry.actorName ??
                                                t('admin.audit.system'),
                                            action: t(
                                                `admin.audit.actions.${entry.action}`,
                                            ),
                                        })}
                                    </Text>
                                    {entry.changes.length === 0 &&
                                        entry.changedFields.length > 0 && (
                                            <Text
                                                variant="caption"
                                                tone="muted"
                                            >
                                                {t('admin.history.fields', {
                                                    fields: entry.changedFields.join(
                                                        ', ',
                                                    ),
                                                })}
                                            </Text>
                                        )}
                                    {entry.changes.map((change) => (
                                        <Text
                                            key={change.field}
                                            variant="caption"
                                            tone="muted"
                                        >
                                            {changeLine(
                                                t,
                                                entry.action,
                                                change,
                                            )}
                                        </Text>
                                    ))}
                                </Stack>
                            ),
                            end: entry.createdAt
                                ? formatDate(entry.createdAt, {
                                      dateStyle: 'medium',
                                      timeStyle: 'short',
                                  })
                                : '—',
                        }))}
                    />
                )}
                <Text variant="caption" tone="muted">
                    {t('admin.history.limit', { limit: recordHistory.limit })}
                </Text>
                <Link href={recordHref} tone="muted">
                    {recordHistory.subjectType && recordHistory.subjectId
                        ? t('admin.history.allRecord')
                        : t('admin.history.all')}
                </Link>
            </Stack>
        </DisclosureCard>
    );
}
