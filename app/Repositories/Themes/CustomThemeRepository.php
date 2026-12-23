<?php

namespace App\Repositories\Themes;

use App\Models\CustomTheme;
use Illuminate\Support\Collection;

/**
 * Records of the themes made in the panel, broken ones included. Pages are
 * drawn from ThemeCatalogue, which leaves those out.
 */
class CustomThemeRepository
{
    /**
     * @return Collection<int, CustomTheme>
     */
    public function all(): Collection
    {
        return CustomTheme::query()->orderBy('name')->orderBy('id')->get();
    }

    public function findBySlug(string $slug): ?CustomTheme
    {
        return CustomTheme::query()->where('slug', $slug)->first();
    }
}
