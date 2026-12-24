import { Head, router, usePage } from '@inertiajs/react';
import { Copy, Trash2 } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import {
    ActionMenu,
    Alert,
    AppearancePreview,
    Badge,
    Button,
    Card,
    CardTitle,
    ConfirmDialog,
    EmptyState,
    Grid,
    Heading,
    Inline,
    PageHeader,
    Stack,
    Text,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { create, destroy, edit, index, styles } from '@/routes/admin/themes';
import { ThemeProposalDialog } from './theme-proposal-dialog';

type IndexProps = App.Data.Admin.Themes.ThemeIndexData;
type Row = App.Data.Admin.Themes.ThemeRowData;

function ThemeSection({
    title,
    description,
    children,
}: {
    title: string;
    description: string;
    children: ReactNode;
}) {
    return (
        <Stack as="section" gap="default">
            <Stack gap="tight">
                <Heading level={2} variant="group">
                    {title}
                </Heading>
                <Text tone="muted">{description}</Text>
            </Stack>
            {children}
        </Stack>
    );
}

function ThemeCard({
    row,
    onDelete,
}: {
    row: Row;
    onDelete: (row: Row) => void;
}) {
    const { t } = useTranslation();
    const text = (key: string, values?: Record<string, string>) =>
        t(`admin.themes.index.${key}`, values);
    const isOwn = row.id !== null;
    const copy = create({ query: { source: row.slug } });
    const stateText = () => {
        if (!row.isWorking && row.hasReservedSettings) {
            return text('brokenReserved');
        }

        if (row.baseName === null) {
            return text('baseMissing');
        }

        return row.isWorking
            ? text('basedOn', { name: row.baseName })
            : text('outdated');
    };
    const menuItems = [
        ...(row.can.copy
            ? [
                  {
                      id: 'copy',
                      label: text('copy'),
                      icon: Copy,
                      onSelect: () => router.visit(copy.url),
                  },
              ]
            : []),
        ...(row.can.delete
            ? [
                  {
                      id: 'delete',
                      label: text('delete'),
                      icon: Trash2,
                      tone: 'destructive' as const,
                      onSelect: () => onDelete(row),
                  },
              ]
            : []),
    ];

    return (
        <Card padding="compact">
            {row.isWorking && (
                <AppearancePreview
                    theme={row.slug}
                    mode="light"
                    label={text('sampleLabel', { name: row.name })}
                >
                    <Stack gap="tight" align="start">
                        <Heading level={3} variant="section">
                            {text('sampleHeading')}
                        </Heading>
                        <Text>{text('sampleText')}</Text>
                        <Button size="sm">{text('sampleButton')}</Button>
                    </Stack>
                </AppearancePreview>
            )}
            <Stack gap="tight">
                <Inline wrap>
                    <CardTitle>{row.name}</CardTitle>
                    {row.isActive && (
                        <Badge tone="success">{text('onSite')}</Badge>
                    )}
                    {!row.isWorking && (
                        <Badge tone="danger">{text('broken')}</Badge>
                    )}
                </Inline>
                {isOwn && (
                    <Text variant="caption" tone="muted">
                        {stateText()}
                    </Text>
                )}
                {row.can.update &&
                    (row.hasReservedSettings || row.isActive) && (
                        <Text variant="caption" tone="muted">
                            {row.hasReservedSettings
                                ? t('admin.themes.advanced.deleteReserved')
                                : text('activeHint')}
                        </Text>
                    )}
            </Stack>
            {isOwn ? (
                <Inline justify="between">
                    {row.baseName !== null && (
                        <Button
                            variant="outline"
                            size="sm"
                            href={edit(row.id!)}
                            ariaLabel={text(
                                row.can.update ? 'editNamed' : 'viewNamed',
                                { name: row.name },
                            )}
                        >
                            {text(row.can.update ? 'edit' : 'view')}
                        </Button>
                    )}
                    {menuItems.length > 0 && (
                        <ActionMenu
                            triggerLabel={text('actions', { name: row.name })}
                            items={menuItems}
                        />
                    )}
                </Inline>
            ) : (
                row.can.copy && (
                    <Inline>
                        <Button
                            variant="outline"
                            size="sm"
                            href={copy}
                            ariaLabel={text('copyNamed', { name: row.name })}
                        >
                            {text('copy')}
                        </Button>
                    </Inline>
                )
            )}
        </Card>
    );
}

/** Themes of the public site: the ones made here and the ready-made ones. */
export default function AdminThemesIndex() {
    const { items, can, errors } = usePage<IndexProps>().props;
    const { t } = useTranslation();
    const text = (key: string, values?: Record<string, string>) =>
        t(`admin.themes.index.${key}`, values);
    const [themeToDelete, setThemeToDelete] = useState<Row | null>(null);
    const [isProposing, setIsProposing] = useState(false);
    const own = items.filter((row) => row.id !== null);
    const builtIn = items.filter((row) => row.id === null);

    const cards = (rows: Row[]) => (
        <Grid layout="cards">
            {rows.map((row) => (
                <ThemeCard
                    key={row.slug}
                    row={row}
                    onDelete={setThemeToDelete}
                />
            ))}
        </Grid>
    );

    return (
        <>
            <Head title={t('admin.themes.navLabel')} />
            <link rel="stylesheet" href={styles.url()} />

            <Stack gap="relaxed">
                <PageHeader
                    density="compact"
                    title={t('admin.themes.navLabel')}
                    description={t('admin.themes.listDescription')}
                    actions={
                        can.create ? (
                            <Inline wrap>
                                {can.suggest && (
                                    <Button
                                        variant="outline"
                                        onClick={() => setIsProposing(true)}
                                    >
                                        {t('admin.themes.proposal.open')}
                                    </Button>
                                )}
                                <Button href={create()}>
                                    {t('admin.themes.createTitle')}
                                </Button>
                            </Inline>
                        ) : undefined
                    }
                />

                {errors.theme && <Alert tone="danger" title={errors.theme} />}

                <ThemeSection
                    title={text('own')}
                    description={text('ownDescription')}
                >
                    {own.length > 0 ? (
                        cards(own)
                    ) : (
                        <Card padding="compact">
                            <EmptyState
                                title={text('emptyTitle')}
                                description={
                                    can.create
                                        ? text('emptyDescription')
                                        : undefined
                                }
                            />
                        </Card>
                    )}
                </ThemeSection>

                <ThemeSection
                    title={text('builtIn')}
                    description={text('builtInDescription')}
                >
                    {cards(builtIn)}
                </ThemeSection>
            </Stack>

            {can.suggest && (
                <ThemeProposalDialog
                    open={isProposing}
                    onOpenChange={setIsProposing}
                />
            )}

            <ConfirmDialog
                open={themeToDelete !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setThemeToDelete(null);
                    }
                }}
                title={text('deleteTitle', { name: themeToDelete?.name ?? '' })}
                description={text('deleteDescription')}
                confirmLabel={text('deleteConfirm')}
                cancelLabel={text('cancel')}
                closeLabel={t('actions.close')}
                tone="destructive"
                onConfirm={() => {
                    if (themeToDelete?.id) {
                        setThemeToDelete(null);
                        router.delete(destroy.url(themeToDelete.id), {
                            preserveScroll: true,
                        });
                    }
                }}
            />
        </>
    );
}

AdminThemesIndex.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.themes.navLabel', href: index() },
    ],
};
