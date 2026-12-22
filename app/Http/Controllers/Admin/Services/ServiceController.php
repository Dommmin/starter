<?php

namespace App\Http\Controllers\Admin\Services;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Audit\ShareRecordHistory;
use App\Actions\Content\ReorderCatalog;
use App\Actions\Content\ShareContentRevisions;
use App\Actions\Services\CreateService;
use App\Actions\Services\UpdateService;
use App\Data\Admin\Content\CatalogOrderData;
use App\Data\Admin\Content\CatalogOrderItemData;
use App\Data\Admin\Services\ServiceAbilitiesData;
use App\Data\Admin\Services\ServiceEditorData;
use App\Data\Admin\Services\ServiceFormData;
use App\Data\Admin\Services\ServiceIndexData;
use App\Data\Admin\Services\ServiceListFiltersData;
use App\Data\Admin\Services\ServiceListItemData;
use App\Data\Content\ContentLocalesData;
use App\Data\Listing\ListPaginationData;
use App\Enums\AuditAction;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Services\DestroyServicesRequest;
use App\Http\Requests\Admin\Services\ListServicesRequest;
use App\Http\Requests\Admin\Services\ReorderServicesRequest;
use App\Http\Requests\Admin\Services\StoreServiceRequest;
use App\Http\Requests\Admin\Services\UpdateServiceRequest;
use App\Models\Service;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use App\Services\Localization\LocalizationConfig;
use App\Support\Audit\AuditChanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin CRUD of services. Authorization: `can` middleware on every
 * route (ServicePolicy), re-checked by the store/update requests.
 */
class ServiceController extends Controller
{
    public function __construct(
        private readonly LocalizationConfig $config,
        private readonly RecordAuditEvent $audit,
        private readonly ContentSnapshots $snapshots,
    ) {}

    /**
     * Display the searchable, filterable, paginated list.
     */
    public function index(ListServicesRequest $request): Response
    {
        $listQuery = $request->listQuery();
        $validated = $request->validated();

        $paginator = $listQuery->paginate(Service::query(), $validated);

        $items = [];
        foreach ($paginator->items() as $service) {
            $items[] = ServiceListItemData::fromModel($service);
        }

        return Inertia::render('admin/services/index', new ServiceIndexData(
            items: $items,
            pagination: ListPaginationData::from($listQuery->paginationPayload($paginator)),
            filters: ServiceListFiltersData::from($listQuery->filtersPayload($validated)),
            can: $this->abilities($request, null),
        ));
    }

    /**
     * Show the public order of all services.
     */
    public function order(Request $request): Response
    {
        $items = array_values(Service::query()->orderBy('position')->latest('id')->get()
            ->map(fn (Service $service): CatalogOrderItemData => new CatalogOrderItemData($service->id, $service->name, $service->published))
            ->all());

        return Inertia::render('admin/services/order', new CatalogOrderData(
            items: $items,
            canReorder: $request->user()?->can('reorder', Service::class) ?? false,
        ));
    }

    public function reorder(ReorderServicesRequest $request, ReorderCatalog $reorderCatalog): RedirectResponse
    {
        $reorderCatalog->handle(Service::class, $request->ids());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.catalogOrder.saved')]);

        return to_route('admin.services.order');
    }

    /**
     * Show the form for a new service.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('admin/services/create', $this->editor($request, ServiceFormData::blank(), null));
    }

    /**
     * Store a new service.
     */
    public function store(StoreServiceRequest $request, CreateService $createService): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $service = $createService->handle($request->fieldValues(), $request->translationValues(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.services.created')]);

        // Without the right to edit, the edit screen would refuse the author.
        return $user->can('update', $service)
            ? to_route('admin.services.edit', $service)
            : to_route('admin.services.index');
    }

    /**
     * Show the form for editing the service.
     */
    public function edit(Request $request, Service $service, ShareRecordHistory $recordHistory, ShareContentRevisions $revisions): Response
    {
        $recordHistory->handle($request->user(), $service);
        $revisions->handle($request->user(), $service);

        return Inertia::render('admin/services/edit', $this->editor($request, ServiceFormData::fromModel($service->load('translations')), $service));
    }

    /**
     * Update the service; a stale `updated_at` yields a `conflict` error.
     */
    public function update(UpdateServiceRequest $request, Service $service, UpdateService $updateService): RedirectResponse
    {
        $updateService->handle($service, $request->fieldValues(), $request->expectedUpdatedAt(), $request->translationValues(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.services.updated')]);

        return to_route('admin.services.edit', $service);
    }

    /**
     * Permanently delete the service (administrators only).
     */
    public function destroy(Request $request, Service $service): RedirectResponse
    {
        DB::transaction(function () use ($request, $service): void {
            $this->audit->handle(AuditAction::ServiceDeleted, $service, $request->user(), AuditChanges::deleted($service, UpdateService::AUDITED_FIELDS, UpdateService::REDACTED_FIELDS));

            $this->snapshots->forget($service);

            $service->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.services.deleted')]);

        return to_route('admin.services.index');
    }

    /**
     * Permanently delete the selected services of one list page: every
     * record is authorized for `delete` before any is removed (all or nothing);
     * ids that no longer exist are skipped, so a repeated request is harmless.
     */
    public function destroyMany(DestroyServicesRequest $request): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($request): int {
            $records = Service::query()->whereKey($request->ids())->lockForUpdate()->get();

            foreach ($records as $record) {
                Gate::forUser($request->user())->authorize('delete', $record);
            }

            foreach ($records as $record) {
                $this->audit->handle(AuditAction::ServiceDeleted, $record, $request->user(), AuditChanges::deleted($record, UpdateService::AUDITED_FIELDS, UpdateService::REDACTED_FIELDS));

                $this->snapshots->forget($record);
            }

            return Service::query()->whereKey($records->modelKeys())->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.services.deletedMany', ['count' => $deleted])]);

        return back();
    }

    private function editor(Request $request, ServiceFormData $form, ?Service $service): ServiceEditorData
    {
        return new ServiceEditorData(
            service: $form,
            locales: ContentLocalesData::fromConfig($this->config),
            can: $this->abilities($request, $service),
        );
    }

    private function abilities(Request $request, ?Service $service): ServiceAbilitiesData
    {
        $user = $request->user();

        return new ServiceAbilitiesData(
            create: $user?->can('create', Service::class) ?? false,
            update: $service !== null
                ? ($user?->can('update', $service) ?? false)
                : ($user?->hasPermission(Permission::ServicesUpdate) ?? false),
            delete: $service !== null
                ? ($user?->can('delete', $service) ?? false)
                : ($user?->hasPermission(Permission::ServicesDelete) ?? false),
        );
    }
}
