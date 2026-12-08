<?php

namespace App\Data\Admin\ArticleSeries;

use App\Models\ArticleSeries;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Form state of the series editor. `updatedAt` is null for a new series and
 * is sent back on update (optimistic locking).
 */
#[TypeScript]
class ArticleSeriesFormData extends Data
{
    /**
     * @param  array<string, string>  $name  Keyed by public locale.
     */
    public function __construct(
        public ?int $id,
        public ?string $updatedAt,
        public array $name,
    ) {}

    /**
     * @param  list<string>  $locales
     */
    public static function blank(array $locales): self
    {
        return new self(id: null, updatedAt: null, name: array_fill_keys($locales, ''));
    }

    /**
     * @param  list<string>  $locales
     */
    public static function fromModel(ArticleSeries $series, array $locales): self
    {
        return new self(
            id: $series->id,
            updatedAt: $series->updated_at?->toIso8601String(),
            name: array_combine($locales, array_map(fn (string $locale): string => $series->name[$locale] ?? '', $locales)),
        );
    }
}
