<?php

namespace App\Support\Services;

use App\Models\Service;
use App\Services\Localization\LocalizationConfig;

/**
 * The public addresses of a service: the slug of the record itself (the
 * default language) and the slug of every stored translation.
 */
final class ServiceSlugs
{
    public function __construct(private readonly LocalizationConfig $config) {}

    /**
     * Public slug of each language the record exists in.
     *
     * @return array<string, string>
     */
    public function of(Service $service): array
    {
        /** @var array<string, string> $translated */
        $translated = $service->translations()->pluck('slug', 'locale')->all();

        return [$this->config->getPublicDefault() => $service->slug, ...$translated];
    }
}
