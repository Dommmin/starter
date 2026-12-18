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
import { index as auditIndex } from '@/routes/admin/audit';

type HistoryProps = {
    recordHistory?: App.Data.Admin.Audit.RecordHistoryData;
};

/** Field names known to the catalog; other fields are shown as recorded. */
const FIELD_LABELS = 'admin.revisions.diff.fields';

/** Shown instead of a value that was empty before or after the change. */
const EMPTY_VALUE = '—';

/**
 * Label of a recorded field: its catalog name without the language prefix
 * (`en.title` → “Title”), or the raw field name when the catalog has none.
 */
function fieldLabel(t: TranslationFunction, field: string): string {
    const name = field.includes('.')
        ? field.slice(field.indexOf('.') + 1)
        : field;
    const key = `${FIELD_LABELS}.${name}`;
    const label = t(key);

    return label === key ? field : label;
}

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
                                    {entry.changedFields.length > 0 && (
                                        <Text variant="caption" tone="muted">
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
                                            {change.redacted
                                                ? t(
                                                      'admin.history.changedOnly',
                                                      {
                                                          field: fieldLabel(
                                                              t,
                                                              change.field,
                                                          ),
                                                      },
                                                  )
                                                : t('admin.history.change', {
                                                      field: fieldLabel(
                                                          t,
                                                          change.field,
                                                      ),
                                                      old: changeValue(
                                                          t,
                                                          change.old,
                                                      ),
                                                      new: changeValue(
                                                          t,
                                                          change.new,
                                                      ),
                                                  })}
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
