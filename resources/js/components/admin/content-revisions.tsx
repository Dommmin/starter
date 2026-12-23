import { router, usePage } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { RevisionChanges } from '@/components/admin/revision-changes';
import {
    Button,
    ConfirmDialog,
    DisclosureCard,
    Inline,
    ItemList,
    Stack,
    Text,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

type RevisionsProps = {
    revisions?: App.Data.Admin.Revisions.RevisionListItemData[];
};

const KEPT_REVISIONS = 20;

/**
 * Earlier versions of the edited record, newest first, with a confirmed
 * restore. Rendered only when the server shares `revisions`, i.e. for users
 * who may change the record; every version carries its own addresses, the one
 * of the restore only when the account may use it.
 */
export function ContentRevisions() {
    const { revisions } = usePage<RevisionsProps>().props;
    const { t, formatDate } = useTranslation();
    const [selected, setSelected] = useState<number | null>(null);
    const [compared, setCompared] = useState<number | null>(null);
    const [isRestoring, setIsRestoring] = useState(false);

    if (!revisions) {
        return null;
    }

    const selectedRevision = revisions?.find(
        (revision) => revision.id === selected,
    );
    const comparedRevision = revisions?.find(
        (revision) => revision.id === compared,
    );

    const restore = () => {
        if (!selectedRevision?.restoreUrl) {
            return;
        }

        router.post(
            selectedRevision.restoreUrl,
            {},
            {
                // The form must reload with the restored content.
                preserveState: false,
                onStart: () => setIsRestoring(true),
                onFinish: () => {
                    setIsRestoring(false);
                    setSelected(null);
                },
            },
        );
    };

    return (
        <DisclosureCard title={t('admin.revisions.title')} icon={RotateCcw}>
            <Stack gap="default">
                {revisions.length === 0 ? (
                    <Text variant="caption" tone="muted">
                        {t('admin.revisions.empty')}
                    </Text>
                ) : (
                    <ItemList
                        items={revisions.map((revision) => ({
                            id: String(revision.id),
                            content: (
                                <Stack gap="none">
                                    <Text>
                                        {formatDate(revision.createdAt, {
                                            dateStyle: 'medium',
                                            timeStyle: 'short',
                                        })}
                                    </Text>
                                    <Text variant="caption" tone="muted">
                                        {t('admin.revisions.entry', {
                                            author:
                                                revision.authorName ??
                                                t('admin.audit.system'),
                                        })}
                                    </Text>
                                    <Text variant="caption" tone="muted">
                                        {revision.titles.join(' · ')}
                                    </Text>
                                </Stack>
                            ),
                            end: (
                                <Inline gap="tight">
                                    <Button
                                        variant="ghost"
                                        onClick={() =>
                                            setCompared(
                                                compared === revision.id
                                                    ? null
                                                    : revision.id,
                                            )
                                        }
                                    >
                                        {t(
                                            compared === revision.id
                                                ? 'admin.revisions.diff.hide'
                                                : 'admin.revisions.diff.show',
                                        )}
                                    </Button>
                                    {revision.restoreUrl !== null && (
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                setSelected(revision.id)
                                            }
                                        >
                                            {t('admin.revisions.restore')}
                                        </Button>
                                    )}
                                </Inline>
                            ),
                        }))}
                    />
                )}
                {comparedRevision !== undefined && (
                    <RevisionChanges
                        key={comparedRevision.id}
                        url={comparedRevision.showUrl}
                    />
                )}
                <Text variant="caption" tone="muted">
                    {t('admin.revisions.limit', { limit: KEPT_REVISIONS })}
                </Text>
            </Stack>
            <ConfirmDialog
                open={selected !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setSelected(null);
                    }
                }}
                title={t('admin.revisions.confirmTitle')}
                description={t('admin.revisions.confirmDescription')}
                confirmLabel={t('admin.revisions.confirm')}
                cancelLabel={t('admin.trash.cancel')}
                closeLabel={t('admin.trash.cancel')}
                onConfirm={restore}
                isPending={isRestoring}
            />
        </DisclosureCard>
    );
}
