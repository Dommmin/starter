import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    Alert,
    EmptyState,
    FormSection,
    OrderableList,
    PageHeader,
    Stack,
} from '@/design-system/primitives';
import { useTranslation } from '@/i18n';

type Props = App.Data.Admin.Content.CatalogOrderData & {
    reorderUrl: string;
};

/**
 * Order of services or projects on the public site. Moving up/down stores the
 * complete list at once.
 */
export function CatalogOrderScreen({ items, canReorder, reorderUrl }: Props) {
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const { t } = useTranslation();
    const [pendingOrder, setPendingOrder] = useState<number[] | null>(null);

    const rows = pendingOrder
        ? pendingOrder.flatMap((id) => items.filter((item) => item.id === id))
        : items;

    function changeOrder(ids: Array<string | number>) {
        const numericIds = ids.map(Number);
        setPendingOrder(numericIds);
        router.put(
            reorderUrl,
            { ids: numericIds },
            {
                preserveScroll: true,
                onFinish: () => setPendingOrder(null),
            },
        );
    }

    return (
        <>
            <Head title={t('admin.catalogOrder.title')} />

            <Stack gap="relaxed">
                <PageHeader
                    title={t('admin.catalogOrder.title')}
                    description={t('admin.catalogOrder.description')}
                />

                {errors?.conflict && (
                    <Alert tone="danger" title={errors.conflict} />
                )}
                {!canReorder && (
                    <Alert title={t('admin.catalogOrder.readOnly')} />
                )}

                {rows.length === 0 ? (
                    <EmptyState
                        title={t('admin.catalogOrder.emptyTitle')}
                        description={t('admin.catalogOrder.emptyDescription')}
                    />
                ) : (
                    <FormSection title={t('admin.catalogOrder.listLabel')}>
                        <OrderableList
                            label={t('admin.catalogOrder.listLabel')}
                            disabled={!canReorder || pendingOrder !== null}
                            items={rows.map((item) => ({
                                id: item.id,
                                label: item.label,
                                meta: item.published
                                    ? t('admin.catalogOrder.published')
                                    : t('admin.catalogOrder.hidden'),
                            }))}
                            onReorder={changeOrder}
                        />
                    </FormSection>
                )}
            </Stack>
        </>
    );
}
