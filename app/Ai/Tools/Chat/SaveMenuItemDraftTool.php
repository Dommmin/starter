<?php

namespace App\Ai\Tools\Chat;

use App\Actions\Navigation\CreateMenuItem;
use App\Ai\Tools\Chat\Concerns\RespondsWithChatResult;
use App\Ai\Tools\Chat\Concerns\ValidatesChatInput;
use App\Data\Navigation\MenuItemInputData;
use App\Enums\MenuItemType;
use App\Enums\MenuLocation;
use App\Exceptions\ChangeSetClosed;
use App\Exceptions\ChangeSetFull;
use App\Http\Requests\Admin\Navigation\MenuItemInputRules;
use App\Models\MenuItem;
use App\Services\ChangeLog\ChangeRecorder;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Adds one hidden item to a public menu in the change set of the message.
 * The item stays invisible until the set is published, so it never points
 * visitors at a draft. Existing items are never changed or reordered.
 */
final class SaveMenuItemDraftTool implements Tool
{
    use RespondsWithChatResult, ValidatesChatInput;

    public const string TARGET = 'Odmowa: podaj dokładnie jeden cel: page_id, article_id, url albo list.';

    public const string LOCATION = 'Odmowa: nieznana lokalizacja menu.';

    public const string SAVED = 'Zapisano nową, ukrytą pozycję menu.';

    /**
     * Public lists a menu item can point to, as sent by the model.
     *
     * @var list<string>
     */
    private const array LISTS = ['articles', 'services', 'projects'];

    public function __construct(private readonly ChatToolContext $context) {}

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): string
    {
        return 'Adds one new item to a public menu (header or footer). The item is created hidden, so visitors do not see it '
            .'until the change set is published. Exactly one target: page_id, article_id, an absolute http(s) url, or list (articles, services or projects: the public list). '
            .'Existing items are never changed.';
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): string
    {
        $arguments = $request->all();

        try {
            return $this->create($arguments);
        } catch (ChangeSetFull) {
            return $this->refused(self::FULL);
        } catch (ChangeSetClosed) {
            return $this->refused(self::CLOSED);
        } catch (ValidationException $exception) {
            return $this->refused($exception->validator->errors()->first());
        }
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'location' => $schema->string()
                ->enum(MenuLocation::values())
                ->description('Menu the item belongs to.')
                ->required(),
            'label' => $schema->string()
                ->description('Text of the menu item.')
                ->required(),
            'page_id' => $schema->integer()
                ->description('Id of the page the item points to.'),
            'article_id' => $schema->integer()
                ->description('Id of the article the item points to.'),
            'url' => $schema->string()
                ->description('Absolute http(s) address of an external link.'),
            'list' => $schema->string()
                ->enum(self::LISTS)
                ->description('Public list the item points to: all articles, all services or all projects.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function create(array $arguments): string
    {
        if (($denied = $this->context->authorize('create', MenuItem::class)) !== null) {
            return $this->refused($denied);
        }

        $location = MenuLocation::tryFrom((string) ($arguments['location'] ?? ''));

        if ($location === null) {
            return $this->refused(self::LOCATION);
        }

        $pageId = $this->id($arguments, 'page_id');
        $articleId = $this->id($arguments, 'article_id');
        $url = $this->text($arguments, 'url');
        $list = $this->text($arguments, 'list');

        if ($list !== null && ! in_array($list, self::LISTS, true)) {
            return $this->refused(self::TARGET);
        }

        if (count(array_filter([$pageId, $articleId, $url, $list], fn (mixed $target): bool => $target !== null)) !== 1) {
            return $this->refused(self::TARGET);
        }

        $type = match (true) {
            $pageId !== null => MenuItemType::Page,
            $articleId !== null => MenuItemType::Article,
            $list === 'articles' => MenuItemType::ArticleIndex,
            $list === 'services' => MenuItemType::ServiceIndex,
            $list === 'projects' => MenuItemType::ProjectIndex,
            default => MenuItemType::External,
        };

        $label = $this->text($arguments, 'label');
        $input = [
            'location' => $location->value,
            'locale' => $this->context->locale,
            'parent_id' => null,
            'type' => $type->value,
            'page_id' => $pageId,
            'article_id' => $articleId,
            'anchor' => null,
            'url' => $url,
            'label' => $label,
            'open_in_new_tab' => false,
        ];

        // The rules of the panel form, so the model can never store a value
        // a human editor could not store.
        $rules = [
            'location' => ['required', Rule::enum(MenuLocation::class)],
            'locale' => ['required', 'string', Rule::in(app(LocalizationConfig::class)->getPublicLocales())],
            ...MenuItemInputRules::rules($this->ruleRequest($input)),
        ];

        if (($error = $this->firstError($input, $rules)) !== null) {
            return $this->refused($error);
        }

        $item = app(ChangeRecorder::class)->create(
            $this->context->set,
            function () use ($location, $type, $pageId, $articleId, $url, $label): MenuItem {
                $item = app(CreateMenuItem::class)->handle(
                    $this->context->user,
                    $location,
                    $this->context->locale,
                    new MenuItemInputData(
                        parentId: null,
                        type: $type,
                        pageId: $pageId,
                        articleId: $articleId,
                        anchor: null,
                        url: $url,
                        label: $label,
                        openInNewTab: false,
                    ),
                );

                // Hidden inside the recorded step, so the entry of the set
                // stores the item as hidden.
                $item->forceFill(['hidden' => true])->save();

                return $item;
            },
        );

        return $this->saved($item, 'admin.navigation.edit', self::SAVED);
    }

    /**
     * The id of a target the model sent, or null when it sent none.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function id(array $arguments, string $key): ?int
    {
        $value = $arguments[$key] ?? null;

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
