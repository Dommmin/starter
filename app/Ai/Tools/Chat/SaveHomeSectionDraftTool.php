<?php

namespace App\Ai\Tools\Chat;

use App\Actions\Home\UpdateHomeSection;
use App\Ai\Tools\Chat\Concerns\RespondsWithChatResult;
use App\Ai\Tools\Chat\Concerns\ValidatesChatInput;
use App\Exceptions\ChangeSetClosed;
use App\Exceptions\ChangeSetFull;
use App\Http\Requests\Admin\HomeSections\HomeSectionContentRules;
use App\Models\HomeSection;
use App\Services\ChangeLog\ChangeRecorder;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Spatie\LaravelData\Data;
use Throwable;

/**
 * Saves the texts of one home page section in the change set of the message.
 * A section is only changed while it is switched off, so nothing a visitor
 * sees changes before the person publishes the set. Sections are never
 * created or removed.
 */
final class SaveHomeSectionDraftTool implements Tool
{
    use RespondsWithChatResult, ValidatesChatInput;

    public const string ENABLED = 'Odmowa: sekcja strony głównej jest włączona. Ukryj ją albo zmień ją ręcznie.';

    public const string CONTENT_REQUIRED = 'Podaj obiekt JSON z polami tekstowymi sekcji.';

    public const string FIELD_UNSUPPORTED = 'Pole sekcji nie istnieje albo nie jest polem tekstowym.';

    public const string FAILED = 'Nie udało się zapisać sekcji: treść nie pasuje do schematu sekcji.';

    /**
     * The text fields the model may write, per section type. Ids, images,
     * variants, links, form keys, booleans and numbers are never writable.
     * A star stands for the position of an item.
     *
     * @var array<string, list<string>>
     */
    private const array WRITABLE_FIELDS = [
        'hero' => ['eyebrow', 'title', 'description', 'primaryAction.label', 'secondaryAction.label', 'stats.*.value', 'stats.*.label'],
        'cta' => ['title', 'description', 'primaryAction.label', 'secondaryAction.label'],
        'features' => ['title', 'description', 'items.*.title', 'items.*.description'],
        'testimonials' => ['title', 'items.*.author', 'items.*.role', 'items.*.quote', 'stats.*.value', 'stats.*.label'],
        'faq' => ['title', 'description'],
        'latest_articles' => ['title'],
        'portfolio' => ['title', 'description', 'items.*.title', 'items.*.category', 'items.*.description'],
        'team' => ['title', 'description', 'items.*.name', 'items.*.role', 'items.*.bio'],
        'pricing' => ['title', 'description', 'note', 'items.*.name', 'items.*.period', 'items.*.description'],
        'services' => ['title', 'description'],
        'switcher' => ['title', 'description', 'items.*.label', 'items.*.title', 'items.*.text'],
        'contact' => ['title', 'description'],
    ];

    /**
     * An empty item of the lists the model may add to. Testimonials and
     * figures are absent on purpose: the model must not invent them.
     *
     * @var array<string, array<string, mixed>>
     */
    private const array NEW_ITEMS = [
        'features' => ['title' => null, 'description' => null, 'icon' => null],
        'portfolio' => ['title' => null, 'category' => null, 'description' => null, 'imageId' => null, 'url' => null],
        'team' => ['name' => null, 'role' => null, 'bio' => null, 'photoId' => null, 'skills' => []],
        'switcher' => ['label' => null, 'title' => null, 'text' => null, 'imageId' => null, 'action' => null],
        'pricing' => [
            'name' => null, 'priceMinor' => null, 'currency' => 'PLN', 'priceFrom' => false, 'period' => null,
            'description' => null, 'features' => [], 'highlighted' => false, 'action' => null, 'serviceId' => null,
        ],
    ];

    /**
     * The only link targets the model may give a button, and only in the
     * section types that have buttons. Everything else (login, pages by id,
     * addresses) stays a manual panel decision.
     *
     * @var list<string>
     */
    public const array BUTTON_TARGETS = ['contact', 'services', 'articles', 'projects'];

    private const array BUTTON_TYPES = ['hero', 'cta'];

    private const array BUTTONS = ['primaryAction', 'secondaryAction'];

    public function __construct(private readonly ChatToolContext $context) {}

    /**
     * Whether the section type has buttons the model may create.
     */
    public static function hasButtons(string $type): bool
    {
        return in_array($type, self::BUTTON_TYPES, true);
    }

    /**
     * The text fields the model may write in a section of the given type.
     *
     * @return list<string>
     */
    public static function writableFields(string $type): array
    {
        return self::WRITABLE_FIELDS[$type] ?? [];
    }

    /**
     * The writable text fields the section holds right now, as dotted paths
     * (`items.0.title`) with their current text: the paths to give this tool.
     * A button that does not exist yet has no path, because its link target
     * cannot be set from here.
     *
     * @return array<string, string>
     */
    public static function writableValues(HomeSection $section): array
    {
        $writable = self::writableFields($section->type->value);
        $values = [];

        foreach (self::flatten($section->content->toArray()) as $path => $value) {
            if (is_string($value) && self::isWritable($writable, (string) $path)) {
                $values[(string) $path] = $value;
            }
        }

        return $values;
    }

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): string
    {
        return 'Saves the text fields of one home page section, given its id and the new texts as a JSON object. '
            .'A section that is switched on is refused: hide it first or edit it by hand. '
            .'To add items to the list of a features, team, portfolio, pricing or switcher section, give the whole list: {"items":[{...},{...}]}. '
            .'Item fields: features title, description; team name, role, bio; portfolio title, category, description; pricing name, period, description; switcher label, title, text. '
            .'Hero and cta buttons: {"primaryAction":{"label":"...","target":"contact|services|articles|projects"}}.';
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): string
    {
        $arguments = $request->all();
        $id = (int) ($arguments['id'] ?? 0);

        if ($id === 0) {
            return $this->refused(self::NOT_FOUND);
        }

        $section = HomeSection::query()->find($id);

        if ($section === null) {
            return $this->refused(self::NOT_FOUND);
        }

        if (($denied = $this->context->authorize('update', $section)) !== null) {
            return $this->refused($denied);
        }

        if ($section->enabled) {
            return $this->refused(self::ENABLED);
        }

        try {
            $content = $this->content($section, (string) ($arguments['content'] ?? ''));
        } catch (ValidationException $exception) {
            return $this->refused($exception->validator->errors()->first());
        } catch (Throwable) {
            return $this->refused(self::FAILED);
        }

        try {
            app(ChangeRecorder::class)->update($this->context->set, $section, fn (): HomeSection => app(UpdateHomeSection::class)->handle(
                $section,
                $this->context->user,
                $content,
                $this->version($section),
            ));
        } catch (ChangeSetFull) {
            return $this->refused(self::FULL);
        } catch (ChangeSetClosed) {
            return $this->refused(self::CLOSED);
        } catch (ValidationException $exception) {
            return $this->refused($exception->validator->errors()->first());
        } catch (Throwable) {
            return $this->refused(self::FAILED);
        }

        return $this->saved($section, 'Zapisano zmiany wyłączonej sekcji strony głównej.');
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()
                ->description('Id of the home page section, as returned by list_content.')
                ->required(),
            'content' => $schema->string()
                ->description('JSON object with the new values of the text fields of the section, for example {"title":"New title"}.')
                ->required(),
        ];
    }

    /**
     * The stored content with the given text fields laid over it. Only the
     * text fields listed for the section type are accepted, so the model
     * cannot add keys or change images, links, ids and switches. The merged
     * content is validated with the rules of the panel form.
     *
     * @throws ValidationException When a field is not writable or the content breaks a rule.
     */
    private function content(HomeSection $section, string $json): Data
    {
        /** @var array<mixed>|null $given */
        $given = json_decode($json, true);

        if (! is_array($given) || $given === [] || array_is_list($given)) {
            throw ValidationException::withMessages(['content' => self::CONTENT_REQUIRED]);
        }

        $writable = self::WRITABLE_FIELDS[$section->type->value];
        $stored = $section->content->toArray();

        $flat = self::flatten($given);

        foreach (self::BUTTONS as $button) {
            $this->button($section, $stored, $flat, $button);
        }

        $stored = $this->withNewItems($section->type->value, $stored, $flat);

        foreach ($flat as $field => $value) {
            if (! is_string($value) || ! self::isWritable($writable, $field) || ! Arr::has($stored, $field)) {
                throw ValidationException::withMessages(['content' => self::FIELD_UNSUPPORTED]);
            }

            data_set($stored, $field, $value);
        }

        $validator = $this->validator(
            ['content' => $stored],
            app(HomeSectionContentRules::class)->rules($section->type, $section->locale, $this->context->user, $section->content),
        );

        if ($validator->fails()) {
            throw ValidationException::withMessages(['content' => (string) $validator->errors()->first()]);
        }

        /** @var array<string, mixed> $validated */
        $validated = $validator->validated()['content'];

        try {
            return $section->type->contentClass()::from([...$stored, ...$validated]);
        } catch (Throwable) {
            throw ValidationException::withMessages(['content' => self::FAILED]);
        }
    }

    /**
     * The content with an empty item appended for every position that follows
     * the last stored one without a gap; a position beyond that stays unknown
     * and is refused.
     *
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $flat
     * @return array<string, mixed>
     */
    private function withNewItems(string $type, array $stored, array $flat): array
    {
        $item = self::NEW_ITEMS[$type] ?? null;

        if ($item === null || ! is_array($stored['items'] ?? null)) {
            return $stored;
        }

        $fields = array_keys($flat);

        for ($index = count($stored['items']); preg_grep("/^items\\.{$index}\\./", $fields) !== []; $index++) {
            $stored['items'][] = $item;
        }

        return $stored;
    }

    /**
     * Applies a button of a hero or cta given as `label` and `target`: the
     * target must be on the closed list and the label comes with it. The
     * fields are taken out of `$flat`; a label-only edit of an existing
     * button is left to the ordinary text path.
     *
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $flat
     *
     * @throws ValidationException When the section has no buttons or the target is not allowed.
     */
    private function button(HomeSection $section, array &$stored, array &$flat, string $button): void
    {
        $label = $flat["{$button}.label"] ?? null;
        $target = $flat["{$button}.target"] ?? null;
        $others = array_filter(array_keys($flat), static fn (string $field): bool => str_starts_with($field, "{$button}.") && ! in_array($field, ["{$button}.label", "{$button}.target"], true));

        if ($target === null && $others === []) {
            return;
        }

        $exists = is_array($stored[$button] ?? null);

        if (! self::hasButtons($section->type->value)
            || $others !== []
            || ! is_string($target)
            || ! in_array($target, self::BUTTON_TARGETS, true)
            || ! is_string($label)
            || ($label === '' && ! $exists)) {
            throw ValidationException::withMessages(['content' => self::FIELD_UNSUPPORTED]);
        }

        $stored[$button] = ['label' => $label, 'target' => $target];
        unset($flat["{$button}.label"], $flat["{$button}.target"]);
    }

    /**
     * The given fields as dotted paths, so a nested object
     * (`{"primaryAction":{"label":"A"}}`) and a dotted key
     * (`{"primaryAction.label":"A"}`) are checked the same way. An empty
     * array is kept as a value and refused later; it never names a field.
     *
     * @param  array<mixed>  $fields
     * @return array<string, mixed>
     */
    private static function flatten(array $fields, string $prefix = ''): array
    {
        $flat = [];

        foreach ($fields as $key => $value) {
            $path = $prefix.$key;

            if (is_array($value) && $value !== []) {
                $flat += self::flatten($value, $path.'.');
            } else {
                $flat[$path] = $value;
            }
        }

        return $flat;
    }

    /**
     * @param  list<string>  $writable
     */
    private static function isWritable(array $writable, string $field): bool
    {
        foreach ($writable as $pattern) {
            $regex = '/^'.str_replace('\\*', '\\d+', preg_quote($pattern, '/')).'$/';

            if (preg_match($regex, $field) === 1) {
                return true;
            }
        }

        return false;
    }
}
