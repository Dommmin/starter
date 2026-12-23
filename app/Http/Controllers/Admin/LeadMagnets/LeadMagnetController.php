<?php

namespace App\Http\Controllers\Admin\LeadMagnets;

use App\Actions\Audit\ShareRecordHistory;
use App\Actions\LeadMagnets\SaveLeadMagnet;
use App\Data\Admin\LeadMagnetData;
use App\Data\Admin\LeadMagnetEditorData;
use App\Data\Admin\LeadMagnetIndexData;
use App\Data\Admin\LeadMagnetListItemData;
use App\Data\Content\ContentLocalesData;
use App\Data\Listing\RecordOptionData;
use App\Enums\MediaStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LeadMagnets\SaveLeadMagnetRequest;
use App\Models\LeadMagnet;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use App\Support\Permissions\OfferedTargets;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin CRUD of the materials offered for a newsletter sign-up (`can`
 * middleware with LeadMagnetPolicy on every route, re-checked by the save
 * request).
 */
class LeadMagnetController extends Controller
{
    /** Longest list of library files offered in one select. */
    private const int FILES_LISTED = 100;

    public function __construct(private readonly LocalizationConfig $localization) {}

    public function index(Request $request): Response
    {
        $locale = app()->getLocale();

        $magnets = LeadMagnet::query()
            ->withCount([
                'requests',
                'requests as confirmed_count' => fn (Builder $query): Builder => $query->whereNotNull('delivered_at'),
                'requests as downloads_count' => fn (Builder $query): Builder => $query->whereNotNull('first_downloaded_at'),
            ])
            ->orderBy('slug')
            ->get();

        return Inertia::render('admin/lead-magnets/index', new LeadMagnetIndexData(
            items: array_values($magnets->map(
                fn (LeadMagnet $magnet): LeadMagnetListItemData => LeadMagnetListItemData::fromModel($magnet, $locale),
            )->all()),
            canCreate: $request->user()?->can('create', LeadMagnet::class) ?? false,
        ));
    }

    public function create(Request $request): Response
    {
        return Inertia::render('admin/lead-magnets/create', $this->editor(
            $request->user(),
            LeadMagnetData::blank($this->localization->getPublicLocales()),
            canDelete: false,
        ));
    }

    public function store(SaveLeadMagnetRequest $request, SaveLeadMagnet $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $magnet = $save->handle(null, $request->magnetAttributes(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.leadMagnets.created')]);

        return to_route('admin.lead-magnets.edit', $magnet);
    }

    public function edit(Request $request, LeadMagnet $leadMagnet, ShareRecordHistory $recordHistory): Response
    {
        $recordHistory->handle($request->user(), $leadMagnet);

        return Inertia::render('admin/lead-magnets/edit', $this->editor(
            $request->user(),
            LeadMagnetData::fromModel($leadMagnet, $this->localization->getPublicLocales()),
            canDelete: $request->user()?->can('delete', $leadMagnet) ?? false,
            canUpdate: $request->user()?->can('update', $leadMagnet) ?? false,
        ));
    }

    public function update(SaveLeadMagnetRequest $request, LeadMagnet $leadMagnet, SaveLeadMagnet $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $save->handle($leadMagnet, $request->magnetAttributes(), $user, $request->expectedUpdatedAt());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.leadMagnets.updated')]);

        return to_route('admin.lead-magnets.edit', $leadMagnet);
    }

    public function destroy(Request $request, LeadMagnet $leadMagnet, SaveLeadMagnet $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $save->delete($leadMagnet, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.leadMagnets.deleted')]);

        return to_route('admin.lead-magnets.index');
    }

    private function editor(?User $user, LeadMagnetData $magnet, bool $canDelete, bool $canUpdate = true): LeadMagnetEditorData
    {
        // The saved file and cover stay in the list even when they no longer
        // meet the conditions, so a save of another field keeps them.
        $files = OfferedTargets::media($user, array_filter([$magnet->mediaAssetId]), $canUpdate)->query()
            ->where(fn (Builder $query): Builder => $query
                ->where('status', MediaStatus::Clean)
                ->whereNotIn('mime', MediaAsset::IMAGE_MIMES)
                ->orWhere('id', $magnet->mediaAssetId))
            ->latest('id')
            ->limit(self::FILES_LISTED)
            ->get(['id', 'original_name']);

        $covers = OfferedTargets::media($user, array_filter([$magnet->coverMediaId]), $canUpdate)->query()
            ->where(fn (Builder $query): Builder => $query
                ->usableImages()
                ->orWhere('id', $magnet->coverMediaId))
            ->latest('id')
            ->limit(self::FILES_LISTED)
            ->get(['id', 'original_name']);

        return new LeadMagnetEditorData(
            magnet: $magnet,
            locales: ContentLocalesData::fromConfig($this->localization),
            fileOptions: $this->options($files),
            coverOptions: $this->options($covers),
            canDelete: $canDelete,
            canUpdate: $canUpdate,
        );
    }

    /**
     * @param  Collection<int, MediaAsset>  $assets
     * @return list<RecordOptionData>
     */
    private function options($assets): array
    {
        return array_values($assets->map(
            fn (MediaAsset $asset): RecordOptionData => new RecordOptionData(id: $asset->id, label: $asset->original_name),
        )->all());
    }
}
