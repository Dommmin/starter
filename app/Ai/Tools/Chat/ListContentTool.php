<?php

namespace App\Ai\Tools\Chat;

use App\Models\Article;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Service;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Read-only list of the records of one content type: id, title and status,
 * so the model can pick a record to read with {@see ShowContentTool}.
 * Nothing is written and no personal data is returned. The list holds the
 * newest records only and never a body: its answer is replayed into every
 * later turn of the conversation.
 */
final class ListContentTool implements Tool
{
    public const string UNSUPPORTED = 'Nieobsługiwany typ treści.';

    /**
     * Records listed per type, the newest first; `more` says there are older ones.
     */
    public const int LIMIT = 50;

    /**
     * Closed list of content types the chat may read.
     *
     * @var array<string, class-string<Model>>
     */
    private const array TYPES = [
        'page' => Page::class,
        'article' => Article::class,
        'service' => Service::class,
        'faq' => Faq::class,
        'menu' => MenuItem::class,
        'home_section' => HomeSection::class,
    ];

    public function __construct(private readonly ChatToolContext $context) {}

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): string
    {
        return 'Lists the records of one content type of the site with their id, title and status '
            .'(draft, published or hidden). Read-only: use it to find the id of a record, then read it with show_content.';
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): string
    {
        $type = (string) ($request->all()['type'] ?? '');
        $model = self::TYPES[$type] ?? null;

        if ($model === null) {
            return self::UNSUPPORTED;
        }

        if (($denied = $this->context->authorize('viewAny', $model)) !== null) {
            return $denied;
        }

        $items = match ($type) {
            'page' => $this->pages(),
            'article' => $this->articles(),
            'service' => $this->services(),
            'faq' => $this->faqs(),
            'menu' => $this->menuItems(),
            default => $this->homeSections(),
        };

        return $this->encode([
            'type' => $type,
            'locale' => $this->context->locale,
            'items' => array_slice($items, 0, self::LIMIT),
            'more' => count($items) > self::LIMIT,
        ]);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()
                ->enum(array_keys(self::TYPES))
                ->description('Content type to list.')
                ->required(),
        ];
    }

    /**
     * The newest records of the query, one more than the limit so the list
     * knows whether older ones exist.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Collection<int, TModel>
     */
    private function newest(Builder $query): Collection
    {
        return $query->orderByDesc($query->getModel()->getQualifiedKeyName())->limit(self::LIMIT + 1)->get();
    }

    /**
     * One item per page, with the title and the publication status of its
     * translation. Pages in the trash are listed as hidden, and only for a
     * user who may see the trash.
     *
     * @return array<int, array<string, mixed>>
     */
    private function pages(): array
    {
        $query = Page::query()->with(['translations' => fn ($translations) => $translations->select(['id', 'page_id', 'locale', 'title', 'status'])]);

        if ($this->context->authorize('viewTrashed', Page::class) === null) {
            $query->withTrashed();
        }

        return $this->newest($query)
            ->map(fn (Page $page): array => $this->translated($page))
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function articles(): array
    {
        $query = Article::query()->with(['translations' => fn ($translations) => $translations->select(['id', 'article_id', 'locale', 'title', 'status'])]);

        if ($this->context->authorize('viewTrashed', Article::class) === null) {
            $query->withTrashed();
        }

        return $this->newest($query)
            ->map(fn (Article $article): array => $this->translated($article))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function translated(Page|Article $record): array
    {
        $translation = $record->translation($this->context->locale) ?? $record->translation($this->defaultLocale());

        return [
            'id' => $record->id,
            'title' => (string) $translation?->title,
            'status' => match (true) {
                $record->trashed() => 'hidden',
                $translation?->isPublished() === true => 'published',
                default => 'draft',
            },
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function services(): array
    {
        return $this->newest(Service::query()
            ->select(['id', 'name', 'published'])
            ->with(['translations' => fn ($translations) => $translations->select(['id', 'service_id', 'locale', 'name'])]))
            ->map(function (Service $service): array {
                $name = $service->name;
                $translation = $service->translation($this->context->locale);

                if ($translation !== null) {
                    $name = $translation->name;
                }

                return [
                    'id' => $service->id,
                    'title' => (string) $name,
                    'status' => $service->published ? 'published' : 'hidden',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function faqs(): array
    {
        return $this->newest(Faq::query()->select(['id', 'question', 'published']))
            ->map(fn (Faq $faq): array => [
                'id' => $faq->id,
                'title' => $faq->question,
                'status' => $faq->published ? 'published' : 'hidden',
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function menuItems(): array
    {
        return $this->newest(MenuItem::query())
            ->map(fn (MenuItem $item): array => [
                'id' => $item->id,
                'label' => (string) $item->label,
                'location' => $item->location->value,
                'locale' => $item->locale,
                'status' => $item->hidden || $item->isTargetMissing() ? 'hidden' : 'published',
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function homeSections(): array
    {
        return $this->newest(HomeSection::query()->select(['id', 'type', 'locale', 'enabled']))
            ->map(fn (HomeSection $section): array => [
                'id' => $section->id,
                'title' => $section->type->value,
                'locale' => $section->locale,
                'status' => $section->enabled ? 'published' : 'hidden',
            ])
            ->values()
            ->all();
    }

    private function defaultLocale(): string
    {
        return app(LocalizationConfig::class)->getPublicDefault();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encode(array $payload): string
    {
        return (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
