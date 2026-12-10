import { CatalogOrderScreen } from '@/components/admin/catalog-order-screen';
import { index as adminIndex } from '@/routes/admin';
import { index, order, reorder } from '@/routes/admin/services';

export default function AdminServicesOrder(
    props: App.Data.Admin.Content.CatalogOrderData,
) {
    return <CatalogOrderScreen {...props} reorderUrl={reorder.url()} />;
}

AdminServicesOrder.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.services.title', href: index() },
        { title: 'admin.catalogOrder.title', href: order() },
    ],
};
