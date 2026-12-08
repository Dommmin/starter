import { useEffect, useState } from 'react';
import {
    Alert,
    Badge,
    ItemList,
    Stack,
    Text,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

type Diff = App.Data.Admin.Revisions.RevisionDiffData;
type Line = App.Data.Admin.Revisions.RevisionDiffLineData;

/**
 * What changed since an earlier version: removed lines were in that version,
 * added lines are in the current content.
 */
export function RevisionChanges({ url }: { url: string }) {
    const { t } = useTranslation();
    const [diff, setDiff] = useState<Diff | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        const request = new AbortController();

        fetch(url, {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: request.signal,
        })
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error(`Revision diff: ${response.status}`);
                }

                setDiff((await response.json()) as Diff);
            })
            .catch(() => {
                if (!request.signal.aborted) {
                    setFailed(true);
                }
            });

        return () => request.abort();
    }, [url]);

    if (failed) {
        return <Alert tone="danger" title={t('admin.revisions.diff.failed')} />;
    }

    if (diff === null || diff.fields.length === 0) {
        return (
            <Text variant="caption" tone="muted">
                {t(
                    diff === null
                        ? 'admin.revisions.diff.loading'
                        : 'admin.revisions.diff.none',
                )}
            </Text>
        );
    }

    const sign = (type: Line['type']) =>
        type === 'removed' || type === 'added' ? (
            <Badge tone={type === 'added' ? 'success' : 'danger'}>
                {t(`admin.revisions.diff.${type}`)}
            </Badge>
        ) : null;

    return (
        <Stack gap="default">
            <Text variant="caption" tone="muted">
                {t('admin.revisions.diff.legend')}
            </Text>
            {diff.fields.map((field) => {
                const name = t(`admin.revisions.diff.fields.${field.field}`);

                return (
                    <Stack key={`${field.locale}-${field.field}`} gap="tight">
                        <Text variant="label">
                            {field.locale === null
                                ? name
                                : `${field.locale.toUpperCase()}: ${name}`}
                        </Text>
                        {field.lines.length === 0 ? (
                            <Text variant="caption" tone="muted">
                                {t('admin.revisions.diff.formatting')}
                            </Text>
                        ) : (
                            <ItemList
                                items={field.lines.map((line, index) => ({
                                    id: String(index),
                                    lead: sign(line.type),
                                    content: (
                                        <Text
                                            variant="caption"
                                            tone={
                                                line.type === 'added' ||
                                                line.type === 'removed'
                                                    ? undefined
                                                    : 'muted'
                                            }
                                        >
                                            {line.type === 'skipped'
                                                ? '…'
                                                : line.text}
                                        </Text>
                                    ),
                                }))}
                            />
                        )}
                    </Stack>
                );
            })}
        </Stack>
    );
}
