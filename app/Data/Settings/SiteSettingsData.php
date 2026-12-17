<?php

namespace App\Data\Settings;

use App\Data\Media\MediaImageData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Shared `site` Inertia prop: public brand, contact and social data in the
 * current locale. Never contains the contact form recipient.
 *
 * `logo` is a clean DAM image with variants (null otherwise); `tagline` and
 * `footerText` fall back to the public fallback locale and are null when no
 * locale provides them. `isCustomized` is true once an administrator saved
 * the settings; until then `name` is the configuration fallback and the UI
 * keeps its catalog brand. `announcement` is the bar above the public
 * header while it is on and within its time window, otherwise null.
 * `showLoginLink` is false when the administrator hid the sign-in link of
 * the public header. `stickyHeader` keeps the header on top while the page
 * scrolls, in a narrower form.
 */
#[TypeScript]
class SiteSettingsData extends Data
{
    /**
     * @param  list<SiteSocialLinkData>  $social
     */
    public function __construct(
        public string $name,
        public bool $isCustomized,
        public ?MediaImageData $logo,
        public ?string $tagline,
        public ?string $footerText,
        public SiteContactData $contact,
        public array $social,
        public ?SiteAnnouncementData $announcement = null,
        public bool $showLoginLink = true,
        public bool $stickyHeader = false,
    ) {}
}
