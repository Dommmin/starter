<?php

namespace App\Support\Content;

use Illuminate\Support\Arr;
use Spatie\LaravelData\Data;

/**
 * Records a stored section points to, whatever the type of the section.
 */
final readonly class HomeSectionTargets
{
    /**
     * @param  list<int>  $pageIds  Pages its buttons lead to.
     * @param  list<int>  $projectIds
     * @param  list<int>  $serviceIds
     * @param  list<string>  $formKeys
     */
    private function __construct(
        public array $pageIds,
        public array $projectIds,
        public array $serviceIds,
        public array $formKeys,
    ) {}

    public static function selected(?Data $content): self
    {
        $values = Arr::dot($content?->toArray() ?? []);
        $of = fn (string $pattern): array => array_values(array_filter(
            $values,
            fn (mixed $value, string|int $key): bool => is_scalar($value) && preg_match($pattern, (string) $key) === 1,
            ARRAY_FILTER_USE_BOTH,
        ));

        return new self(
            pageIds: array_map(intval(...), $of('/(^|\.)pageId$/')),
            projectIds: array_map(intval(...), $of('/^projectIds\.\d+$/')),
            serviceIds: array_map(intval(...), $of('/(^|\.)serviceId$/')),
            formKeys: array_map(strval(...), $of('/^formKey$/')),
        );
    }
}
