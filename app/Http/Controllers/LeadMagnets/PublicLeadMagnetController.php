<?php

namespace App\Http\Controllers\LeadMagnets;

use App\Data\Content\LeadMagnetOfferData;
use App\Data\Content\LeadMagnetPageData;
use App\Data\Media\MediaImageData;
use App\Http\Controllers\Controller;
use App\Models\LeadMagnet;
use App\Services\Localization\LocalizationConfig;
use App\Services\Localization\LocalizationManager;
use App\Services\Localization\LocalizedUrlGenerator;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public page of one material offered for a newsletter sign-up. A switched
 * off material, an unknown address and a language without texts are the same
 * 404.
 */
class PublicLeadMagnetController extends Controller
{
    public function __construct(
        private readonly LocalizationConfig $config,
        private readonly LocalizationManager $localization,
        private readonly LocalizedUrlGenerator $urls,
    ) {}

    public function show(Request $request): Response
    {
        $locale = $this->localization->getCurrentLocale($request);
        $slug = (string) $request->route('slug');

        $magnet = LeadMagnet::query()
            ->where('enabled', true)
            ->where('slug', $slug)
            ->with('cover')
            ->firstOrFail();

        abort_unless(isset($magnet->content[$locale]), 404);

        $default = $this->config->getPublicDefault();
        $alternates = [];

        foreach ($this->config->getPublicLocales() as $other) {
            if (isset($magnet->content[$other])) {
                $alternates[$other] = $this->urls->url('lead-magnets.show', ['slug' => $magnet->slug], $other);
            }
        }

        if (isset($alternates[$default])) {
            $alternates['x-default'] = $alternates[$default];
        }

        $offer = LeadMagnetOfferData::fromModel($magnet, $locale);
        $cover = $magnet->cover === null ? null : MediaImageData::fromAsset($magnet->cover);

        return Inertia::render('lead-magnets/show', new LeadMagnetPageData(
            offer: $offer,
            canonical: $this->urls->url('lead-magnets.show', ['slug' => $magnet->slug], $locale),
            locale: $locale,
            alternates: $alternates,
            cover: $cover,
            coverAlt: $magnet->cover === null ? '' : (string) $magnet->cover->alt,
            ogImage: $offer->coverUrl,
        ));
    }
}
