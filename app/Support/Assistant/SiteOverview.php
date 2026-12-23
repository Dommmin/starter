<?php

namespace App\Support\Assistant;

use App\Ai\Tools\Chat\SaveHomeSectionDraftTool;
use App\Enums\MenuLocation;
use App\Enums\PublicationStatus;
use App\Models\Article;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use App\Support\Content\LegalPages;

/**
 * Compact overview of the site for the chat agent: brand, public contact
 * details, languages, content counts, menus and home page sections of one
 * language. Holds no keys, recipients, integrations or maintenance data.
 */
final class SiteOverview
{
    /**
     * The content sections are left out one by one when the author may not
     * list them: `counts` holds only the known ones, the other keys are
     * missing.
     *
     * @return array{
     *     siteName: string,
     *     tagline: string,
     *     footerText: string,
     *     seoTitle: string,
     *     seoDescription: string,
     *     contact: array{email: string, phone: string, address: string, postalCode: string, city: string},
     *     socialLinks: array<string, string>,
     *     locales: array{default: string, public: list<string>},
     *     counts: array{pages?: int, articles?: int, services?: int, faqs?: int},
     *     menu?: array{header: list<array{id: int, title: string, hidden: bool, published: bool}>, footer: list<array{id: int, title: string, hidden: bool, published: bool}>},
     *     unlinkedPages?: array{header: list<array{id: int, title: string}>, footer: list<array{id: int, title: string}>},
     *     homeSections?: list<array{id: int, type: string, enabled: bool, writableFields: list<string>, writable: array<string, string>, buttons?: array{primaryAction: bool, secondaryAction: bool, allowedTargets: list<string>}}>
     * }
     */
    public static function forLocale(string $locale, User $author): array
    {
        $lists = static fn (string $model): bool => $author->can('viewAny', $model);
        $config = app(LocalizationConfig::class);
        $setting = SiteSetting::query()->with('translations')->find(SiteSetting::SINGLETON_ID);
        $own = $setting?->translations->firstWhere('locale', $locale);
        $translation = $own
            ?? $setting?->translations->firstWhere('locale', $config->getPublicDefault());

        return [
            'siteName' => (string) $setting?->site_name,
            'tagline' => (string) $translation?->tagline,
            'footerText' => (string) $translation?->footer_text,
            // The SEO texts belong to the language itself: the fallback
            // language must not pass for them.
            'seoTitle' => (string) $own?->seo_title,
            'seoDescription' => (string) $own?->seo_description,
            'contact' => [
                'email' => (string) $setting?->contact_email,
                'phone' => (string) $setting?->contact_phone,
                'address' => (string) $setting?->address_line,
                'postalCode' => (string) $setting?->postal_code,
                'city' => (string) $setting?->city,
            ],
            'socialLinks' => array_filter(
                array_map('strval', $setting->social_links ?? []),
                static fn (string $url): bool => $url !== '',
            ),
            'locales' => [
                'default' => $config->getPublicDefault(),
                'public' => $config->getPublicLocales(),
            ],
            'counts' => [
                ...($lists(Page::class) ? ['pages' => Page::query()->count()] : []),
                ...($lists(Article::class) ? ['articles' => Article::query()->count()] : []),
                ...($lists(Service::class) ? ['services' => Service::query()->count()] : []),
                ...($lists(Faq::class) ? ['faqs' => Faq::query()->count()] : []),
            ],
            ...($lists(MenuItem::class) ? ['menu' => self::menu($locale)] : []),
            ...($lists(MenuItem::class) && $lists(Page::class) ? ['unlinkedPages' => self::unlinkedPages($locale)] : []),
            ...($lists(HomeSection::class) ? ['homeSections' => self::homeSections($locale)] : []),
        ];
    }

    /**
     * @return array{header: list<array{id: int, title: string, hidden: bool, published: bool}>, footer: list<array{id: int, title: string, hidden: bool, published: bool}>}
     */
    private static function menu(string $locale): array
    {
        $items = MenuItem::query()
            ->where('locale', $locale)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $list = static fn (MenuLocation $location): array => array_values($items
            ->filter(static fn (MenuItem $item): bool => $item->location === $location)
            ->map(static fn (MenuItem $item): array => [
                'id' => $item->id,
                'title' => (string) $item->label,
                'hidden' => $item->hidden,
                'published' => ! $item->hidden && ! $item->isTargetMissing(),
            ])
            ->all());

        return [
            'header' => $list(MenuLocation::Header),
            'footer' => $list(MenuLocation::Footer),
        ];
    }

    /**
     * Published and draft pages of the language (the chat creates drafts)
     * that no item of the menu points to, per menu. Hidden menu items count
     * as links: undo and discard hide or delete the items of a set, and a
     * hidden item is not shown to visitors. Legal pages are linked by the
     * cookie banner and left out. At most 30 entries per menu.
     *
     * @return array{header: list<array{id: int, title: string, published: bool}>, footer: list<array{id: int, title: string, published: bool}>}
     */
    private static function unlinkedPages(string $locale): array
    {
        $legalSlugs = [...array_column(LegalPages::SLUGS, $locale), LegalPages::ACCESSIBILITY_SLUGS[$locale] ?? null];

        $translations = PageTranslation::query()
            ->where('locale', $locale)
            ->whereIn('status', [PublicationStatus::Published->value, PublicationStatus::Draft->value])
            ->whereHas('page')
            ->whereNotIn('slug', array_filter($legalSlugs))
            ->orderBy('page_id')
            ->get(['page_id', 'title', 'status']);

        $missing = static function (MenuLocation $location) use ($translations, $locale): array {
            $linked = MenuItem::query()
                ->where('locale', $locale)
                ->where('location', $location->value)
                ->whereNotNull('page_id')
                ->pluck('page_id');

            return array_values($translations
                ->reject(static fn (PageTranslation $translation): bool => $linked->contains($translation->page_id))
                ->take(30)
                ->map(static fn (PageTranslation $translation): array => [
                    'id' => $translation->page_id,
                    'title' => $translation->title,
                    'published' => $translation->status === PublicationStatus::Published,
                ])
                ->all());
        };

        return [
            'header' => $missing(MenuLocation::Header),
            'footer' => $missing(MenuLocation::Footer),
        ];
    }

    /**
     * @return list<array{id: int, type: string, enabled: bool, writableFields: list<string>, writable: array<string, string>, buttons?: array{primaryAction: bool, secondaryAction: bool, allowedTargets: list<string>}}>
     */
    private static function homeSections(string $locale): array
    {
        return array_values(HomeSection::query()
            ->where('locale', $locale)
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(static fn (HomeSection $section): array => [
                ...(SaveHomeSectionDraftTool::hasButtons($section->type->value) ? [
                    'buttons' => [
                        'primaryAction' => data_get($section->content, 'primaryAction') !== null,
                        'secondaryAction' => data_get($section->content, 'secondaryAction') !== null,
                        'allowedTargets' => SaveHomeSectionDraftTool::BUTTON_TARGETS,
                    ],
                ] : []),
                'id' => $section->id,
                'type' => $section->type->value,
                'enabled' => $section->enabled,
                'writableFields' => SaveHomeSectionDraftTool::writableFields($section->type->value),
                'writable' => SaveHomeSectionDraftTool::writableValues($section),
            ])
            ->all());
    }
}
