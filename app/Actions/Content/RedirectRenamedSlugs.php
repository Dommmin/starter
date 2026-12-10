<?php

namespace App\Actions\Content;

use App\Actions\Redirects\SaveRedirect;
use App\Enums\RedirectStatus;
use App\Models\Redirect;
use App\Models\User;
use App\Services\Localization\LocalizedUrlGenerator;
use App\Support\Redirects\RedirectPath;

/**
 * Keep old public addresses working after a slug change: a permanent managed
 * redirect from the old path to the new one, per language. Redirects that
 * pointed at the old path are moved to the new one (no chains), and a
 * redirect leaving the new path is removed (it would hide the page).
 */
class RedirectRenamedSlugs
{
    public function __construct(
        private readonly LocalizedUrlGenerator $urls,
        private readonly SaveRedirect $redirects,
    ) {}

    /**
     * @param  string  $route  Public detail route taking a `slug`.
     * @param  array<string, string>  $before  Slug by language code before the change.
     * @param  array<string, string>  $after  Slug by language code after the change.
     */
    public function handle(string $route, array $before, array $after, User $actor): void
    {
        foreach ($before as $locale => $oldSlug) {
            $newSlug = $after[$locale] ?? null;

            if ($newSlug === null || $newSlug === $oldSlug) {
                continue;
            }

            $this->redirect($this->path($route, $oldSlug, $locale), $this->path($route, $newSlug, $locale), $actor);
        }
    }

    private function redirect(string $from, string $to, User $actor): void
    {
        $source = RedirectPath::source($from);
        $target = RedirectPath::target($to);

        $shadowing = Redirect::query()->where('source_path', RedirectPath::source($to))->pluck('id')->all();

        if ($shadowing !== []) {
            $this->redirects->delete(array_values($shadowing), $actor);
        }

        foreach (Redirect::query()->where('target', RedirectPath::target($from))->get() as $incoming) {
            $this->redirects->handle($incoming, [
                'source_path' => $incoming->source_path,
                'target' => $target,
                'status_code' => $incoming->status_code->value,
                'is_active' => $incoming->is_active,
            ], $actor, $incoming->updated_at?->toIso8601String());
        }

        $existing = Redirect::query()->where('source_path', $source)->first();

        $this->redirects->handle($existing, [
            'source_path' => $source,
            'target' => $target,
            'status_code' => RedirectStatus::Permanent->value,
            'is_active' => true,
        ], $actor, $existing?->updated_at?->toIso8601String());
    }

    private function path(string $route, string $slug, string $locale): string
    {
        return (string) parse_url($this->urls->url($route, ['slug' => $slug], $locale), PHP_URL_PATH);
    }
}
