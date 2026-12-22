import { Head, router, usePage } from '@inertiajs/react';
import { Copy, Eye, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import {
    ActionMenu,
    Alert,
    Badge,
    Button,
    ConfirmDialog,
    DataTable,
    EmptyState,
    Inline,
    Link,
    PageHeader,
    Stack,
    Text,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';
import { index as adminIndex } from '@/routes/admin';
import { create, destroy, edit, index } from '@/routes/admin/roles';

type IndexProps = App.Data.Admin.Roles.RoleIndexData;
type Row = App.Data.Admin.Roles.RoleRowData;

/**
 * Panel roles: the built-in ones to view and copy, and the ones made here.
 */
export default function AdminRolesIndex() {
    const { items, can, errors } = usePage<IndexProps>().props;
    const { t } = useTranslation();
    const [roleToDelete, setRoleToDelete] = useState<Row | null>(null);

    function confirmDelete() {
        if (!roleToDelete) {
            return;
        }

        // Closed before the answer: a request repeated after the password
        // prompt does not run its callbacks. A refusal is shown on the page.
        setRoleToDelete(null);
        router.delete(destroy.url(roleToDelete.id), { preserveScroll: true });
    }

    return (
        <>
            <Head title={t('admin.roles.title')} />

            <Stack gap="relaxed">
                <PageHeader
                    title={t('admin.roles.title')}
                    description={t('admin.roles.description')}
                    actions={
                        can.create ? (
                            <Button href={create()}>
                                {t('admin.roles.create')}
                            </Button>
                        ) : undefined
                    }
                />

                {errors.role && <Alert tone="danger" title={errors.role} />}

                <DataTable<Row>
                    caption={t('admin.roles.tableCaption')}
                    rows={items}
                    rowKey={(row) => row.id}
                    emptyState={
                        <EmptyState
                            title={t('admin.roles.emptyTitle')}
                            description={t('admin.roles.emptyDescription')}
                        />
                    }
                    columns={[
                        {
                            key: 'name',
                            priority: 'primary',
                            header: t('admin.roles.columnName'),
                            render: (row) => (
                                <Inline wrap>
                                    <Link href={edit(row.id)} tone="default">
                                        {row.label}
                                    </Link>
                                    {row.builtIn && (
                                        <Badge>
                                            {t('admin.roles.builtIn')}
                                        </Badge>
                                    )}
                                </Inline>
                            ),
                        },
                        {
                            key: 'accounts',
                            priority: 'secondary',
                            header: t('admin.roles.columnAccounts'),
                            render: (row) => (
                                <Stack gap="none">
                                    <Text as="span">{row.usersCount}</Text>
                                    {row.can.delete && row.usersCount > 0 && (
                                        <Text
                                            as="span"
                                            variant="caption"
                                            tone="muted"
                                        >
                                            {t('admin.roles.inUseHint')}
                                        </Text>
                                    )}
                                </Stack>
                            ),
                        },
                        {
                            key: 'actions',
                            priority: 'actions',
                            header: t('admin.roles.columnActions'),
                            align: 'end',
                            render: (row) => (
                                <ActionMenu
                                    triggerLabel={t(
                                        'admin.roles.rowActionsLabel',
                                        { name: row.label },
                                    )}
                                    items={[
                                        {
                                            id: 'open',
                                            label: row.can.update
                                                ? t('admin.roles.actionEdit')
                                                : t('admin.roles.actionView'),
                                            icon: row.can.update ? Pencil : Eye,
                                            onSelect: () =>
                                                router.visit(edit.url(row.id)),
                                        },
                                        ...(row.can.copy
                                            ? [
                                                  {
                                                      id: 'copy',
                                                      label: t(
                                                          'admin.roles.actionCopy',
                                                      ),
                                                      icon: Copy,
                                                      onSelect: () =>
                                                          router.visit(
                                                              create.url({
                                                                  query: {
                                                                      from: row.id,
                                                                  },
                                                              }),
                                                          ),
                                                  },
                                              ]
                                            : []),
                                        ...(row.can.delete &&
                                        row.usersCount === 0
                                            ? [
                                                  {
                                                      id: 'delete',
                                                      label: t(
                                                          'admin.roles.actionDelete',
                                                      ),
                                                      icon: Trash2,
                                                      tone: 'destructive' as const,
                                                      onSelect: () =>
                                                          setRoleToDelete(row),
                                                  },
                                              ]
                                            : []),
                                    ]}
                                />
                            ),
                        },
                    ]}
                />
            </Stack>

            <ConfirmDialog
                open={roleToDelete !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRoleToDelete(null);
                    }
                }}
                title={t('admin.roles.deleteTitle')}
                description={t('admin.roles.deleteDescription')}
                confirmLabel={t('admin.roles.deleteConfirm')}
                cancelLabel={t('admin.roles.cancel')}
                closeLabel={t('actions.close')}
                tone="destructive"
                onConfirm={confirmDelete}
            />
        </>
    );
}

AdminRolesIndex.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.roles.title', href: index() },
    ],
};
