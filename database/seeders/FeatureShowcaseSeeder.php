<?php

namespace Database\Seeders;

use App\Data\Home\CtaContentData;
use App\Data\Home\FeatureItemData;
use App\Data\Home\FeaturesContentData;
use App\Data\Home\HeroContentData;
use App\Data\Home\HomeActionData;
use App\Enums\HomeIcon;
use App\Enums\HomeLinkTarget;
use App\Enums\HomeSectionType;
use App\Enums\LeadStatus;
use App\Enums\PublicationStatus;
use App\Models\ContactMessage;
use App\Models\ContentBlock;
use App\Models\NotFoundLog;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Services\Content\ContentSnapshots;
use Illuminate\Database\Seeder;

/**
 * Content that presents the CMS features: two published pages built from
 * sections, one call to action shared by both, one earlier version to
 * restore and a draft to share with a preview link. It may run on any
 * server (`db:seed --class=FeatureShowcaseSeeder`). Sample data that only
 * the panel shows (lead statuses on sample messages, 404 entries) is added
 * only where sample data is enabled, never next to real enquiries or real
 * 404 hits. Idempotent: an existing sample page is left as it is.
 */
class FeatureShowcaseSeeder extends Seeder
{
    /**
     * Shared call to action per locale; the name identifies the block.
     *
     * @var array<string, array{name: string, title: string, description: string, action: string}>
     */
    public const array BLOCKS = [
        'pl' => [
            'name' => 'Przykład: wspólne wezwanie do działania',
            'title' => 'Ten blok jest wspólny dla dwóch podstron',
            'description' => 'Zmieniasz go w jednym miejscu, a nowa treść pojawia się wszędzie, gdzie go użyto.',
            'action' => 'Zobacz aktualności',
        ],
        'en' => [
            'name' => 'Sample: shared call to action',
            'title' => 'Two pages share this block',
            'description' => 'Edit it once and the new text appears everywhere it is used.',
            'action' => 'Read the news',
        ],
    ];

    /**
     * Sample 404 entries as `path => [hits, days since the last hit]`.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    public const array NOT_FOUND = [
        '/old-offer' => [42, 0],
        '/pl/cennik-2024' => [17, 1],
        '/team.html' => [9, 3],
        '/promocja-wiosenna' => [4, 12],
    ];

    /**
     * Lead handling shown on sample messages as `email => [status, note]`.
     *
     * @var array<string, array{0: LeadStatus, 1: string|null}>
     */
    private const array LEADS = [
        'marta.lewandowska@example.org' => [LeadStatus::Replied, 'Wycena wysłana, wracamy do tematu w piątek.'],
        'tomasz.wojcik@example.org' => [LeadStatus::InProgress, 'Umówić rozmowę we wtorek po 16:00.'],
        'john.smith@example.org' => [LeadStatus::Replied, null],
        'hans.mueller@example.org' => [LeadStatus::InProgress, 'Prepare the maintenance plan offer.'],
        'oliver.brown@example.org' => [LeadStatus::Archived, null],
    ];

    /**
     * Pages per {@see DemoContent::PAGES} key and locale.
     *
     * @var array<string, array<string, array{title: string, earlierTitle?: string, description: string, hero: array{0: string, 1: string, 2: string}, features?: array{0: string, 1: list<array{0: string, 1: string, 2: HomeIcon}>}}>>
     */
    private const array PAGES = [
        'feature-tour' => [
            'pl' => [
                'title' => 'Co potrafi ta strona',
                'earlierTitle' => 'Możliwości strony (pierwsza wersja)',
                'description' => 'Funkcje panelu, dzięki którym samodzielnie prowadzisz stronę.',
                'hero' => ['Prowadzisz stronę bez programisty', 'Układaj podstrony z gotowych sekcji, cofaj zmiany i pokazuj szkice przed publikacją.', 'Zobacz, jak wygląda wdrożenie'],
                'features' => ['Co dostajesz w panelu', [
                    ['Podstrony z sekcji', 'Dodajesz, przestawiasz i ukrywasz sekcje osobno dla każdego języka.', HomeIcon::Sparkles],
                    ['Historia wersji', 'Wracasz do wcześniejszej treści strony lub artykułu jednym przyciskiem.', HomeIcon::ShieldCheck],
                    ['Podgląd dla klienta', 'Wysyłasz czasowy link do szkicu, który możesz w każdej chwili unieważnić.', HomeIcon::Lock],
                    ['Raport jakości treści', 'Widzisz zepsute linki, brakujące opisy i obrazki bez tekstu alternatywnego.', HomeIcon::Accessibility],
                ]],
            ],
            'en' => [
                'title' => 'What this site can do',
                'earlierTitle' => 'Site features (first version)',
                'description' => 'Panel features that let you run the website yourself.',
                'hero' => ['Run your website without a developer', 'Build pages from ready sections, undo changes and show drafts before they go live.', 'See how a launch works'],
                'features' => ['What you get in the panel', [
                    ['Pages built from sections', 'Add, reorder and hide sections separately for every language.', HomeIcon::Sparkles],
                    ['Version history', 'Bring back earlier content of a page or article with one button.', HomeIcon::ShieldCheck],
                    ['Client preview', 'Send a time limited link to a draft and revoke it whenever you want.', HomeIcon::Lock],
                    ['Content quality report', 'Find broken links, missing descriptions and images without alternative text.', HomeIcon::Accessibility],
                ]],
            ],
        ],
        'feature-offer' => [
            'pl' => [
                'title' => 'Wdrożenie w tydzień',
                'description' => 'Cztery kroki od pierwszej rozmowy do działającej strony.',
                'hero' => ['Od rozmowy do strony w tydzień', 'Krótki, przewidywalny proces dla małych firm.', 'Zobacz, co potrafi strona'],
                'features' => ['Cztery kroki', [
                    ['Rozmowa', 'Ustalamy cel, zakres i termin.', HomeIcon::Globe],
                    ['Treści i wygląd', 'Dopasowujemy sekcje, kolory i zdjęcia do firmy.', HomeIcon::Palette],
                    ['Twoja akceptacja', 'Oglądasz szkic przez link i zgłaszasz poprawki.', HomeIcon::ShieldCheck],
                    ['Start', 'Publikujemy stronę i pokazujemy, jak ją edytować.', HomeIcon::Rocket],
                ]],
            ],
            'en' => [
                'title' => 'Launch in a week',
                'description' => 'Four steps from the first call to a working website.',
                'hero' => ['From a call to a website in a week', 'A short, predictable process for small businesses.', 'See what the site can do'],
                'features' => ['Four steps', [
                    ['A call', 'We agree on the goal, the scope and the date.', HomeIcon::Globe],
                    ['Content and design', 'We match sections, colours and photos to your business.', HomeIcon::Palette],
                    ['Your approval', 'You review the draft through a link and send changes.', HomeIcon::ShieldCheck],
                    ['Launch', 'We publish the website and show you how to edit it.', HomeIcon::Rocket],
                ]],
            ],
        ],
        'feature-draft' => [
            'pl' => [
                'title' => 'Szkic do akceptacji klienta',
                'description' => 'Nieopublikowana strona do pokazania przez link podglądu.',
                'hero' => ['Ten szkic widzisz tylko z linkiem', 'W panelu utwórz link podglądu i otwórz go w prywatnym oknie.', 'Zobacz, co potrafi strona'],
            ],
            'en' => [
                'title' => 'Draft for client approval',
                'description' => 'An unpublished page to show through a preview link.',
                'hero' => ['Only the preview link shows this draft', 'Create a preview link in the panel and open it in a private window.', 'See what the site can do'],
            ],
        ],
    ];

    /** Pages the hero button of each sample page leads to. */
    private const array HERO_TARGETS = [
        'feature-tour' => 'feature-offer',
        'feature-offer' => 'feature-tour',
        'feature-draft' => 'feature-tour',
    ];

    public function run(ContentSnapshots $snapshots): void
    {
        $this->seedPages($snapshots);

        if (DemoContent::samplesEnabled()) {
            $this->seedLeads();
            $this->seedNotFoundLogs();
        }
    }

    private function seedPages(ContentSnapshots $snapshots): void
    {
        $createdAt = now()->subDays(3);

        DemoContent::at($createdAt, function () use ($snapshots, $createdAt): void {
            // Every missing page first, so hero buttons can point at each other.
            $pages = [];
            foreach (self::PAGES as $key => $locales) {
                if ($this->exists($key)) {
                    continue;
                }

                $page = Page::query()->create(['layout_mode' => 'sections']);
                $draft = $key === 'feature-draft';

                foreach ($locales as $locale => $copy) {
                    $page->translations()->create([
                        'locale' => $locale,
                        'title' => $copy['earlierTitle'] ?? $copy['title'],
                        'slug' => DemoContent::PAGES[$key][$locale],
                        'meta_description' => $copy['description'],
                        'body' => DemoDocument::for($locale, $copy['title'], $copy['description'], false),
                        'status' => $draft ? PublicationStatus::Draft : PublicationStatus::Published,
                        'published_at' => $draft ? null : $createdAt,
                    ]);
                }

                $pages[$key] = $page;
            }

            foreach ($pages as $key => $page) {
                foreach (self::PAGES[$key] as $locale => $copy) {
                    $this->seedSections($page, $key, $locale, $copy);
                }
            }

            // One earlier version per renamed page: record it, then rename.
            foreach ($pages as $key => $page) {
                $renamed = array_filter(self::PAGES[$key], static fn (array $copy): bool => isset($copy['earlierTitle']));

                if ($renamed === []) {
                    continue;
                }

                $snapshots->record($page, null);

                foreach ($renamed as $locale => $copy) {
                    $page->translations()->where('locale', $locale)->sole()->update(['title' => $copy['title']]);
                }
            }
        });
    }

    /**
     * @param  array{title: string, description: string, hero: array{0: string, 1: string, 2: string}, features?: array{0: string, 1: list<array{0: string, 1: string, 2: HomeIcon}>}}  $copy
     */
    private function seedSections(Page $page, string $key, string $locale, array $copy): void
    {
        [$title, $description, $actionLabel] = $copy['hero'];
        $targetId = PageTranslation::query()
            ->where('locale', $locale)
            ->where('slug', DemoContent::PAGES[self::HERO_TARGETS[$key]][$locale])
            ->value('page_id');

        $sections = [[HomeSectionType::Hero, new HeroContentData(
            title: $title,
            description: $description,
            primaryAction: is_numeric($targetId) ? new HomeActionData(label: $actionLabel, target: HomeLinkTarget::Page, pageId: (int) $targetId) : null,
        ), null]];

        if (isset($copy['features'])) {
            [$heading, $items] = $copy['features'];
            $sections[] = [HomeSectionType::Features, new FeaturesContentData(
                items: array_map(static fn (array $item): FeatureItemData => new FeatureItemData(title: $item[0], description: $item[1], icon: $item[2]), $items),
                title: $heading,
            ), null];

            $block = $this->block($locale);
            $sections[] = [HomeSectionType::Cta, $block->content, $block->id];
        }

        foreach ($sections as $index => [$type, $content, $blockId]) {
            $page->sections()->create([
                'content_block_id' => $blockId,
                'locale' => $locale,
                'type' => $type,
                'position' => $index + 1,
                'enabled' => true,
                'content' => $content,
            ]);
        }
    }

    private function block(string $locale): ContentBlock
    {
        $copy = self::BLOCKS[$locale];

        return ContentBlock::query()->where('name', $copy['name'])->where('locale', $locale)->first()
            ?? ContentBlock::query()->create([
                'name' => $copy['name'],
                'locale' => $locale,
                'type' => HomeSectionType::Cta,
                'content' => new CtaContentData(
                    title: $copy['title'],
                    description: $copy['description'],
                    primaryAction: new HomeActionData(label: $copy['action'], target: HomeLinkTarget::Articles),
                ),
            ]);
    }

    private function exists(string $key): bool
    {
        foreach (DemoContent::PAGES[$key] as $locale => $slug) {
            if (PageTranslation::query()->where('locale', $locale)->where('slug', $slug)->exists()) {
                return true;
            }
        }

        return false;
    }

    private function seedLeads(): void
    {
        foreach (self::LEADS as $email => [$status, $note]) {
            $message = ContactMessage::query()
                ->where('email', $email)
                ->where('lead_status', LeadStatus::New)
                ->whereNull('internal_notes')
                ->first();

            if ($message === null) {
                continue;
            }

            // Sample data: the message must not look edited by a person.
            $message->timestamps = false;
            $message->forceFill(['lead_status' => $status, 'internal_notes' => $note])->save();
        }
    }

    private function seedNotFoundLogs(): void
    {
        foreach (self::NOT_FOUND as $path => [$hits, $daysAgo]) {
            if (NotFoundLog::query()->where('path', $path)->exists()) {
                continue;
            }

            $seenAt = now()->subDays($daysAgo);

            DemoContent::at($seenAt, fn () => NotFoundLog::query()->create([
                'path' => $path,
                'hits' => $hits,
                'last_seen_at' => $seenAt,
            ]));
        }
    }
}
