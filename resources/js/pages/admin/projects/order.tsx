import { CatalogOrderScreen } from '@/components/admin/catalog-order-screen';
import { index as adminIndex } from '@/routes/admin';
import { index, order, reorder } from '@/routes/admin/projects';

export default function AdminProjectsOrder(
    props: App.Data.Admin.Content.CatalogOrderData,
) {
    return <CatalogOrderScreen {...props} reorderUrl={reorder.url()} />;
}

AdminProjectsOrder.layout = {
    breadcrumbs: [
        { title: 'admin.dashboard', href: adminIndex() },
        { title: 'admin.projects.title', href: index() },
        { title: 'admin.catalogOrder.title', href: order() },
    ],
};
