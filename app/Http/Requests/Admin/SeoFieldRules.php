<?php

namespace App\Http\Requests\Admin;

use App\Enums\MediaStatus;
use App\Models\MediaAsset;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\ExcludeIf;

/**
 * Search and sharing fields of one language version, shared by pages and
 * articles. The sharing image is a clean DAM image with generated variants.
 */
final class SeoFieldRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function for(string $prefix, ExcludeIf $skip): array
    {
        $cleanImage = Rule::exists('media_assets', 'id')->where(function (Builder $query): void {
            $query->where('status', MediaStatus::Clean->value)
                ->whereIn('mime', MediaAsset::IMAGE_MIMES)
                ->whereNotNull('variants');
        });

        return [
            "{$prefix}.seo_title" => [$skip, 'nullable', 'string', 'max:70'],
            "{$prefix}.focus_keyword" => [$skip, 'nullable', 'string', 'max:100'],
            "{$prefix}.noindex" => [$skip, 'boolean'],
            "{$prefix}.og_image_media_id" => [$skip, 'nullable', 'integer', $cleanImage],
        ];
    }

    public static function text(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
