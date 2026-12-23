<?php

namespace App\Http\Controllers\Admin\Themes;

use App\Actions\Audit\ShareRecordHistory;
use App\Actions\Themes\DeleteCustomTheme;
use App\Actions\Themes\SaveCustomTheme;
use App\Data\Admin\Themes\ThemeAbilitiesData;
use App\Data\Admin\Themes\ThemeAdvancedData;
use App\Data\Admin\Themes\ThemeAdvancedOptionsData;
use App\Data\Admin\Themes\ThemeBaseData;
use App\Data\Admin\Themes\ThemeDraftData;
use App\Data\Admin\Themes\ThemeEditorData;
use App\Data\Admin\Themes\ThemeFormData;
use App\Data\Admin\Themes\ThemeIndexAbilitiesData;
use App\Data\Admin\Themes\ThemeIndexData;
use App\Data\Admin\Themes\ThemeOptionsData;
use App\Data\Admin\Themes\ThemeRowData;
use App\Data\Admin\Themes\ThemeSettingsData;
use App\Data\Admin\Themes\ThemeSourceData;
use App\Enums\AssistantFeature;
use App\Exceptions\UnreadableTheme;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Themes\SaveCustomThemeRequest;
use App\Models\CustomTheme;
use App\Models\User;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Repositories\Themes\CustomThemeRepository;
use App\Themes\Stored\ThemeDraft;
use App\Themes\Stored\ThemeDrafts;
use App\Themes\Stored\ThemeTokenColors;
use App\Themes\Theme;
use App\Themes\ThemeCatalogue;
use App\Themes\ThemeContrast;
use App\Themes\ThemeRegistry;
use App\Themes\ThemeResolver;
use App\Themes\ThemeStylesheet;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Themes made in the panel. Authorization: `can` middleware on every route
 * (CustomThemePolicy). Custom CSS and overrides reach these screens only for
 * accounts with `themes.advanced`.
 */
class CustomThemeController extends Controller
{
    public function __construct(
        private readonly CustomThemeRepository $themes,
        private readonly ThemeCatalogue $catalogue,
        private readonly ThemeRegistry $registry,
        private readonly ThemeResolver $resolver,
        private readonly SiteSettingsRepository $settings,
        private readonly ThemeDrafts $drafts,
        private readonly ThemeTokenColors $colors,
    ) {}

    /**
     * List the themes of the code, which can only be copied, and the stored ones.
     */
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $chosen = $this->chosenSlug();
        $active = $this->resolver->saved($chosen)->slug();
        $canCreate = $actor->can('create', CustomTheme::class);
        $isAdvanced = $actor->can('advanced', CustomTheme::class);

        $items = array_map(fn (Theme $theme): ThemeRowData => new ThemeRowData(
            id: null,
            slug: $theme->slug(),
            name: $this->catalogue->name($theme),
            baseName: null,
            effect: $theme->effect(),
            isActive: $theme->slug() === $active,
            isWorking: true,
            hasReservedSettings: false,
            can: new ThemeAbilitiesData(update: false, delete: false, copy: $canCreate),
        ), array_values($this->registry->all()));

        foreach ($this->themes->all() as $record) {
            $theme = $this->catalogue->find($record->slug);
            $base = $this->registry->find($record->base_theme);

            $items[] = new ThemeRowData(
                id: $record->id,
                slug: $record->slug,
                name: $record->name,
                baseName: $base === null ? null : $this->catalogue->name($base),
                effect: $theme?->effect(),
                isActive: $record->slug === $chosen,
                isWorking: $theme !== null,
                hasReservedSettings: ! $isAdvanced && $record->hasAdvancedSettings(),
                can: $this->abilities($actor, $record, $chosen),
            );
        }

        return Inertia::render('admin/themes/index', new ThemeIndexData(
            items: $items,
            can: new ThemeIndexAbilitiesData(
                create: $canCreate,
                suggest: $canCreate && AssistantFeature::Theme->isAvailable(),
            ),
        ));
    }

    /**
     * Show the form for a copy of the theme in `?source=`, or of the one
     * visitors see.
     */
    public function create(Request $request): Response
    {
        $isAdvanced = $request->user()?->can('advanced', CustomTheme::class) ?? false;
        $slug = $request->query('source');
        $source = $this->catalogue->find(is_string($slug) ? $slug : null) ?? $this->resolver->saved($this->chosenSlug());

        $copy = $this->drafts->copyOf($source->slug());
        $draft = $this->draft($request, fn (ThemeDraft $draft): bool => $draft->source === $source->slug());

        return Inertia::render('admin/themes/create', new ThemeEditorData(
            theme: null,
            source: new ThemeSourceData(
                slug: $source->slug(),
                name: $this->catalogue->name($source),
                settings: ThemeSettingsData::fromSettings($copy->settings ?? []),
                hasReservedSettings: ! $isAdvanced && ($copy?->hasAdvancedSettings() ?? false),
                advanced: $isAdvanced && $copy !== null ? ThemeAdvancedData::fromRecord($copy) : null,
            ),
            draft: $this->draftData($draft, $isAdvanced),
            base: $this->base($source->baseSlug()),
            options: ThemeOptionsData::available(),
            previewSlug: CustomTheme::DRAFT_SLUG,
            can: new ThemeAbilitiesData(update: true, delete: false, copy: false),
            advanced: $isAdvanced ? $this->advancedOptions($draft, $copy) : null,
        ));
    }

    /**
     * Store a copy of a theme.
     */
    public function store(SaveCustomThemeRequest $request, SaveCustomTheme $saveTheme): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $theme = $this->save($request, fn (): CustomTheme => $saveTheme->create($actor, $request->source(), $request->name(), $request->settings(), $request->advanced(), $request->acceptsContrast()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.themes.created')]);

        return to_route('admin.themes.edit', $theme);
    }

    /**
     * Show a stored theme; read-only when the actor may not change it.
     */
    public function edit(Request $request, CustomTheme $customTheme, ShareRecordHistory $recordHistory): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $chosen = $this->chosenSlug();
        $isAdvanced = $actor->can('advanced', CustomTheme::class);
        $draft = $this->draft($request, fn (ThemeDraft $draft): bool => $draft->themeId === $customTheme->id);

        $recordHistory->handle($actor, $customTheme);

        return Inertia::render('admin/themes/edit', new ThemeEditorData(
            theme: ThemeFormData::fromTheme($customTheme, isActive: $customTheme->slug === $chosen, isAdvanced: $isAdvanced),
            source: null,
            draft: $this->draftData($draft, $isAdvanced),
            base: $this->base($customTheme->base_theme),
            options: ThemeOptionsData::available(),
            previewSlug: $customTheme->slug,
            can: $this->abilities($actor, $customTheme, $chosen),
            advanced: $isAdvanced ? $this->advancedOptions($draft, $customTheme) : null,
        ));
    }

    /**
     * Update the theme; a stale `version` yields a `conflict` error and ends
     * the draft of this theme, which would bring the stale version back on
     * every reload.
     */
    public function update(SaveCustomThemeRequest $request, CustomTheme $customTheme, SaveCustomTheme $saveTheme): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->save($request, fn (): CustomTheme => $saveTheme->update(
                $actor,
                $customTheme,
                $request->name(),
                $request->settings(),
                $request->expectedVersion(),
                $request->advanced(),
                $request->acceptsContrast(),
            ));
        } catch (ValidationException $exception) {
            if (isset($exception->errors()['conflict']) && $this->resolver->draft($request)?->themeId === $customTheme->id) {
                $request->session()->forget(ThemeResolver::DRAFT_KEY);
            }

            throw $exception;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.themes.updated')]);

        return to_route('admin.themes.edit', $customTheme);
    }

    /**
     * Delete a theme that is not active.
     */
    public function destroy(Request $request, CustomTheme $customTheme, DeleteCustomTheme $deleteTheme): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $deleteTheme->handle($actor, $customTheme);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.themes.deleted')]);

        return to_route('admin.themes.index');
    }

    /**
     * Unreadable pairs go to the page as flash data next to the `contrast`
     * error, which can only be text. A saved theme ends the draft of this
     * session, which would keep showing the state before the save.
     *
     * @param  Closure(): CustomTheme  $save
     */
    private function save(Request $request, Closure $save): CustomTheme
    {
        try {
            $theme = $save();
        } catch (UnreadableTheme $exception) {
            Inertia::flash('contrastFailures', array_map(fn ($failure): array => $failure->toArray(), $exception->failures));

            throw $exception;
        }

        $request->session()->forget(ThemeResolver::DRAFT_KEY);

        return $theme;
    }

    /**
     * @param  Closure(ThemeDraft): bool  $belongsHere
     */
    private function draft(Request $request, Closure $belongsHere): ?ThemeDraft
    {
        $draft = $this->resolver->draft($request);

        return $draft !== null && $belongsHere($draft) ? $draft : null;
    }

    private function draftData(?ThemeDraft $draft, bool $isAdvanced): ?ThemeDraftData
    {
        $record = $draft === null || ! $isAdvanced ? null : $this->drafts->record($draft);

        return $draft === null
            ? null
            : ThemeDraftData::fromDraft($draft, $record === null ? null : ThemeAdvancedData::fromRecord($record));
    }

    /** For the values the form starts with: those of the draft, else of the theme. */
    private function advancedOptions(?ThemeDraft $draft, ?CustomTheme $theme): ?ThemeAdvancedOptionsData
    {
        $record = $draft === null ? $theme : $this->drafts->record($draft);
        $colors = $record === null ? null : $this->colors->of($record);

        return $colors === null ? null : ThemeAdvancedOptionsData::withColors($colors);
    }

    private function chosenSlug(): ?string
    {
        return $this->settings->forEditor()?->theme;
    }

    private function abilities(User $actor, CustomTheme $theme, ?string $chosen): ThemeAbilitiesData
    {
        return new ThemeAbilitiesData(
            update: $actor->can('update', $theme),
            delete: $actor->can('delete', $theme) && $theme->slug !== $chosen,
            copy: $actor->can('create', CustomTheme::class) && $this->catalogue->find($theme->slug) !== null,
        );
    }

    /** Null when a stored theme is built on a theme that is gone. */
    private function base(string $slug): ?ThemeBaseData
    {
        $theme = $this->registry->find($slug);

        return $theme === null
            ? null
            : ThemeBaseData::fromTheme($theme, $this->catalogue->name($theme), app(ThemeStylesheet::class), app(ThemeContrast::class));
    }
}
