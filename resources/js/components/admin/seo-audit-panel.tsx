import { router, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    Alert,
    Badge,
    Button,
    DataTable,
    EmptyState,
    Heading,
    Inline,
    Stack,
    Text,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { audit as runAudit } from '@/routes/admin/quality';

type Audit = App.Data.Admin.Quality.SeoAuditData;

/**
 * The latest crawl of the public site. The run happens in the queue; the
 * panel polls until it reports back.
 */
export function SeoAuditPanel({
    audit,
    canRun,
}: {
    audit: Audit | null;
    canRun: boolean;
}) {
    const { t, formatDate } = useTranslation();
    const [isStarting, setIsStarting] = useState(false);
    const isRunning = audit?.status === 'running';
    const { start, stop } = usePoll(
        3000,
        { only: ['audit'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (!isRunning) {
            return;
        }

        start();

        return stop;
    }, [isRunning, start, stop]);

    function run() {
        setIsStarting(true);
        router.post(runAudit.url(), undefined, {
            preserveScroll: true,
            onFinish: () => setIsStarting(false),
        });
    }

    return (
        <Stack gap="default">
            <Stack gap="tight">
                <Heading level={2} variant="group">
                    {t('admin.quality.audit.title')}
                </Heading>
                <Text variant="caption" tone="muted">
                    {t('admin.quality.audit.description')}
                </Text>
            </Stack>
            {canRun && (
                <Inline>
                    <Button
                        variant="outline"
                        onClick={run}
                        isPending={isStarting || isRunning}
                    >
                        {t('admin.quality.audit.run')}
                    </Button>
                </Inline>
            )}
            {isRunning && (
                <Text variant="caption" tone="muted">
                    {t('admin.quality.audit.running')}
                </Text>
            )}
            {audit?.status === 'failed' && (
                <Alert tone="danger" title={t('admin.quality.audit.failed')} />
            )}
            {audit?.status === 'finished' && (
                <>
                    <Text variant="caption" tone="muted">
                        {t('admin.quality.audit.summary', {
                            date: formatDate(audit.checkedAt, {
                                dateStyle: 'medium',
                                timeStyle: 'short',
                            }),
                            pages: audit.pages,
                            total: audit.total,
                        })}
                    </Text>
                    <DataTable<Audit['issues'][number]>
                        caption={t('admin.quality.audit.title')}
                        rows={audit.issues}
                        emptyState={
                            <EmptyState title={t('admin.quality.emptyTitle')} />
                        }
                        rowKey={(row) =>
                            `${row.check}:${row.url}:${row.detail}`
                        }
                        columns={[
                            {
                                key: 'check',
                                priority: 'primary',
                                header: t('admin.quality.columnIssue'),
                                render: (row) =>
                                    t(
                                        `admin.quality.audit.checks.${row.check}`,
                                    ),
                            },
                            {
                                key: 'severity',
                                priority: 'status',
                                header: t('admin.quality.audit.severity'),
                                render: (row) => (
                                    <Badge
                                        tone={
                                            row.severity === 'error'
                                                ? 'danger'
                                                : 'neutral'
                                        }
                                    >
                                        {t(
                                            row.severity === 'error'
                                                ? 'admin.quality.audit.error'
                                                : 'admin.quality.audit.warning',
                                        )}
                                    </Badge>
                                ),
                            },
                            {
                                key: 'url',
                                priority: 'secondary',
                                header: t('admin.quality.audit.address'),
                                render: (row) => row.url,
                            },
                            {
                                key: 'detail',
                                priority: 'secondary',
                                header: t('admin.quality.columnDetail'),
                                render: (row) => row.detail,
                            },
                        ]}
                    />
                </>
            )}
        </Stack>
    );
}
