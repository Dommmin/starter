<?php

namespace App\Http\Controllers\Admin\Projects;

use App\Actions\Content\ReorderCatalog;
use App\Actions\Content\SyncTranslations;
use App\Actions\Projects\UpdateProject;
use App\Data\Admin\Content\CatalogOrderData;
use App\Data\Admin\Content\CatalogOrderItemData;
use App\Data\Admin\Projects\ProjectAbilitiesData;
use App\Data\Admin\Projects\ProjectEditorData;
use App\Data\Admin\Projects\ProjectFormData;
use App\Data\Admin\Projects\ProjectIndexData;
use App\Data\Admin\Projects\ProjectListFiltersData;
use App\Data\Admin\Projects\ProjectListItemData;
use App\Data\Content\ContentLocalesData;
use App\Data\Listing\ListPaginationData;
use App\Data\Listing\RecordOptionData;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Projects\DestroyProjectsRequest;
use App\Http\Requests\Admin\Projects\ListProjectsRequest;
use App\Http\Requests\Admin\Projects\ReorderProjectsRequest;
use App\Http\Requests\Admin\Projects\StoreProjectRequest;
use App\Http\Requests\Admin\Projects\UpdateProjectRequest;
use App\Models\Project;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use App\Support\Permissions\OfferedTargets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin CRUD of projects. Authorization: `can` middleware on every
 * route (ProjectPolicy), re-checked by the store/update requests.
 */
class ProjectController extends Controller
{
    public function __construct(private readonly LocalizationConfig $config) {}

    /**
     * Display the searchable, filterable, paginated list.
     */
    public function index(ListProjectsRequest $request): Response
    {
        $listQuery = $request->listQuery();
        $validated = $request->validated();

        $paginator = $listQuery->paginate(Project::query(), $validated);

        $items = [];
        foreach ($paginator->items() as $project) {
            $items[] = ProjectListItemData::fromModel($project);
        }

        return Inertia::render('admin/projects/index', new ProjectIndexData(
            items: $items,
            pagination: ListPaginationData::from($listQuery->paginationPayload($paginator)),
            filters: ProjectListFiltersData::from($listQuery->filtersPayload($validated)),
            can: $this->abilities($request, null),
        ));
    }

    /**
     * Show the public order of all projects.
     */
    public function order(Request $request): Response
    {
        $items = array_values(Project::query()->orderBy('position')->latest('id')->get()
            ->map(fn (Project $project): CatalogOrderItemData => new CatalogOrderItemData($project->id, $project->name, $project->published))
            ->all());

        return Inertia::render('admin/projects/order', new CatalogOrderData(
            items: $items,
            canReorder: $request->user()?->can('reorder', Project::class) ?? false,
        ));
    }

    public function reorder(ReorderProjectsRequest $request, ReorderCatalog $reorderCatalog): RedirectResponse
    {
        $reorderCatalog->handle(Project::class, $request->ids());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.catalogOrder.saved')]);

        return to_route('admin.projects.order');
    }

    /**
     * Show the form for a new project.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('admin/projects/create', $this->editor($request, ProjectFormData::blank(), null));
    }

    /**
     * Store a new project.
     */
    public function store(StoreProjectRequest $request, SyncTranslations $syncTranslations): RedirectResponse
    {
        $project = DB::transaction(function () use ($request, $syncTranslations): Project {
            $project = Project::query()->create($request->fieldValues());
            $relationIds = $request->relationIds();
            $project->services()->sync($relationIds['services']);
            $syncTranslations->handle($project->translations(), $request->translationValues() ?? []);

            return $project;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.projects.created')]);

        // Without the right to edit, the edit screen would refuse the author.
        return $request->user()?->can('update', $project)
            ? to_route('admin.projects.edit', $project)
            : to_route('admin.projects.index');
    }

    /**
     * Show the form for editing the project.
     */
    public function edit(Request $request, Project $project): Response
    {
        return Inertia::render('admin/projects/edit', $this->editor($request, ProjectFormData::fromModel($project->load('translations')), $project));
    }

    /**
     * Update the project; a stale `updated_at` yields a `conflict` error.
     */
    public function update(UpdateProjectRequest $request, Project $project, UpdateProject $updateProject): RedirectResponse
    {
        $updateProject->handle($project, $request->fieldValues(), $request->expectedUpdatedAt(), $request->relationIds(), $request->translationValues(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.projects.updated')]);

        return to_route('admin.projects.edit', $project);
    }

    /**
     * Permanently delete the project (administrators only).
     */
    public function destroy(Project $project): RedirectResponse
    {
        $project->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.projects.deleted')]);

        return to_route('admin.projects.index');
    }

    /**
     * Permanently delete the selected projects of one list page: every
     * record is authorized for `delete` before any is removed (all or nothing);
     * ids that no longer exist are skipped, so a repeated request is harmless.
     */
    public function destroyMany(DestroyProjectsRequest $request): RedirectResponse
    {
        $deleted = DB::transaction(function () use ($request): int {
            $records = Project::query()->whereKey($request->ids())->lockForUpdate()->get();

            foreach ($records as $record) {
                Gate::forUser($request->user())->authorize('delete', $record);
            }

            return Project::query()->whereKey($records->modelKeys())->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.projects.deletedMany', ['count' => $deleted])]);

        return back();
    }

    private function editor(Request $request, ProjectFormData $form, ?Project $project): ProjectEditorData
    {
        [$servicesOptions, $servicesOptionsTruncated] = $this->servicesOptions($request->user(), $project);

        return new ProjectEditorData(
            project: $form,
            locales: ContentLocalesData::fromConfig($this->config),
            can: $this->abilities($request, $project),
            servicesOptions: $servicesOptions,
            servicesOptionsTruncated: $servicesOptionsTruncated,
        );
    }

    private function abilities(Request $request, ?Project $project): ProjectAbilitiesData
    {
        $user = $request->user();

        return new ProjectAbilitiesData(
            create: $user?->can('create', Project::class) ?? false,
            update: $project !== null
                ? ($user?->can('update', $project) ?? false)
                : ($user?->hasPermission(Permission::ProjectsUpdate) ?? false),
            delete: $project !== null
                ? ($user?->can('delete', $project) ?? false)
                : ($user?->hasPermission(Permission::ProjectsDelete) ?? false),
        );
    }

    /**
     * Services offered by the services field, ordered by label and
     * capped at RecordOptionData::LIMIT.
     *
     * @return array{0: list<RecordOptionData>, 1: bool} The options and whether the list was truncated.
     */
    private function servicesOptions(?User $user, ?Project $project): array
    {
        $selected = $project === null ? [] : array_values($project->services->modelKeys());
        $editable = $project === null || ($user?->can('update', $project) ?? false);

        $records = OfferedTargets::services($user, $selected, $editable)->query()
            ->orderBy('name')
            ->orderBy('id')
            ->limit(RecordOptionData::LIMIT + 1)
            ->get(['id', 'name']);

        $options = [];
        foreach ($records->take(RecordOptionData::LIMIT) as $record) {
            $options[] = new RecordOptionData($record->id, (string) $record->name);
        }

        return [$options, $records->count() > RecordOptionData::LIMIT];
    }
}
