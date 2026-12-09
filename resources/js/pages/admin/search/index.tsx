import { Deferred, Head, usePage } from '@inertiajs/react';
import { SearchConnectionPanel } from '@/components/admin/search-connection-panel';
import {
    Alert,
    DataTable,
    EmptyState,
    Grid,
    Heading,
    PageHeader,
    Skeleton,
    Stack,
    StatTile,
    Text,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { index as searchStatsIndex } from '@/routes/admin/search-stats';

type Report = App.Data.Admin.Search.SearchReportData;
type Row = App.Data.Admin.Search.SearchRowData;

type PageProps = {
    connection: App.Data.Admin.Search.SearchConnectionData;
    report?: Report | null;
    locale: string;
};

function useFigures(locale: string) {
    const integer = new Intl.NumberFormat(locale);
    const percent = new Intl.NumberFormat(locale, {
        style: 'percent',
        maximumFractionDigits: 1,
    });
    const position = new Intl.NumberFormat(locale, {
        maximumFractionDigits: 1,
    });

    return {
        integer: (value: number) => integer.format(value),
        percent: (value: number) => percent.format(value),
        position: (value: number) => position.format(value),
    };
}

function RowsTable({
    title,
    keyHeader,
    rows,
}: {
    title: string;
    keyHeader: string;
    rows: Row[];
}) {
    const { t } = useTranslation();
    const figures = useFigures(usePage<PageProps>().props.locale);

    return (
        <Stack gap="tight">
            <Heading level={2} variant="group">
                {title}
            </Heading>
            <DataTable<Row>
                caption={title}
                rows={rows}
                rowKey={(row) => row.key}
                emptyState={
                    <EmptyState
                        title={t('admin.searchStats.emptyTitle')}
                        description={t('admin.searchStats.emptyDescription')}
                    />
                }
                columns={[
                    {
                        key: 'key',
                        priority: 'primary',
                        header: keyHeader,
                        render: (row) => row.key,
                    },
                    {
                        key: 'clicks',
                        priority: 'secondary',
                        align: 'end',
                        header: t('admin.searchStats.clicks'),
                        render: (row) => figures.integer(row.clicks),
                    },
                    {
                        key: 'impressions',
                        priority: 'secondary',
                        align: 'end',
                        header: t('admin.searchStats.impressions'),
                        render: (row) => figures.integer(row.impressions),
                    },
                    {
                        key: 'ctr',
                        priority: 'optional',
                        align: 'end',
                        header: t('admin.searchStats.ctr'),
                        render: (row) => figures.percent(row.ctr),
                    },
                    {
                        key: 'position',
                        priority: 'secondary',
                        align: 'end',
                        header: t('admin.searchStats.position'),
                        render: (row) => figures.position(row.position),
                    },
                ]}
            />
        </Stack>
    );
}

function ReportView() {
    const { t } = useTranslation();
    const { report, locale } = usePage<PageProps>().props;
    const figures = useFigures(locale);

    if (!report) {
        return null;
    }

    if (report.error) {
        return (
            <Alert
                tone="danger"
                title={t('admin.searchStats.errorTitle')}
                description={t(`admin.searchStats.errors.${report.error}`)}
            />
        );
    }

    return (
        <Stack gap="relaxed">
            <Text variant="caption" tone="muted">
                {t('admin.searchStats.period', {
                    from: report.from ?? '',
                    to: report.to ?? '',
                })}
            </Text>
            <Grid layout="cards">
                <StatTile
                    label={t('admin.searchStats.clicks')}
                    value={figures.integer(report.clicks)}
                />
                <StatTile
                    label={t('admin.searchStats.impressions')}
                    value={figures.integer(report.impressions)}
                />
                <StatTile
                    label={t('admin.searchStats.ctr')}
                    value={figures.percent(report.ctr)}
                />
                <StatTile
                    label={t('admin.searchStats.position')}
                    value={figures.position(report.position)}
                />
            </Grid>
            <RowsTable
                title={t('admin.searchStats.queriesTitle')}
                keyHeader={t('admin.searchStats.query')}
                rows={report.queries}
            />
            <RowsTable
                title={t('admin.searchStats.pagesTitle')}
                keyHeader={t('admin.searchStats.page')}
                rows={report.pages}
            />
        </Stack>
    );
}

export default function AdminSearchStatsIndex() {
    const { connection } = usePage<PageProps>().props;
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('admin.searchStats.title')} />
            <Stack gap="relaxed">
                <PageHeader
                    title={t('admin.searchStats.title')}
                    description={t('admin.searchStats.description')}
                />
                {connection.connected ? (
                    <Deferred
                        data="report"
                        fallback={<Skeleton shape="rect" size="lg" />}
                    >
                        <ReportView />
                    </Deferred>
                ) : (
                    <EmptyState
                        title={t('admin.searchStats.notConnectedTitle')}
                        description={
                            connection.canManage
                                ? t('admin.searchStats.notConnectedAdmin')
                                : t('admin.searchStats.notConnectedEditor')
                        }
                    />
                )}
                {connection.canManage && (
                    <SearchConnectionPanel connection={connection} />
                )}
            </Stack>
        </>
    );
}

AdminSearchStatsIndex.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.searchStats.title', href: searchStatsIndex() },
    ],
};
