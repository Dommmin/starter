<?php

namespace App\Ai\Tools\Chat;

use App\Actions\Home\UpdateHomeSection;
use App\Exceptions\ChangeSetFull;
use App\Models\HomeSection;
use App\Services\ChangeLog\ChangeRecorder;
use Exception;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Spatie\LaravelData\Data;

/**
 * Saves the texts of one home page section in the change set of the message.
 * A section is only changed while it is switched off, so nothing a visitor
 * sees changes before the person publishes the set. Sections are never
 * created or removed.
 */
final class SaveHomeSectionDraftTool implements Tool
{
    public const string FULL = 'Zestaw pełny: opublikuj albo odrzuć go przed dalszymi zmianami.';

    public const string NOT_FOUND = 'Nie znaleziono rekordu o podanym id.';

    public const string ENABLED = 'Odmowa: sekcja strony głównej jest włączona. Ukryj ją albo zmień ją ręcznie.';

    public const string CONTENT_REQUIRED = 'Podaj obiekt JSON z polami tekstowymi sekcji.';

    public const string FIELD_UNSUPPORTED = 'Pole sekcji nie istnieje albo nie jest polem tekstowym.';

    public const string FAILED = 'Nie udało się zapisać sekcji: treść nie pasuje do schematu sekcji.';

    public function __construct(private readonly ChatToolContext $context) {}

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): string
    {
        return 'Saves the text fields of one home page section, given its id and the new texts as a JSON object. '
            .'A section that is switched on is refused: hide it first or edit it by hand.';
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
        } catch (Exception) {
            return $this->refused(self::FAILED);
        }

        try {
            app(ChangeRecorder::class)->update($this->context->set, $section, fn (): HomeSection => app(UpdateHomeSection::class)->handle(
                $section,
                $this->context->user,
                $content,
                $section->updated_at?->toDateTimeString() ?? now()->toDateTimeString(),
            ));
        } catch (ChangeSetFull) {
            return $this->refused(self::FULL);
        } catch (ValidationException $exception) {
            return $this->refused($exception->validator->errors()->first());
        } catch (Exception) {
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
     * The stored content with the given text fields laid over it. Only
     * fields the section already has and that hold text are accepted, so the
     * model cannot add keys or change images and links.
     *
     * @throws ValidationException When a field is unknown or is not a text field.
     */
    private function content(HomeSection $section, string $json): Data
    {
        /** @var array<string, mixed>|null $given */
        $given = json_decode($json, true);

        if (! is_array($given) || $given === [] || array_is_list($given)) {
            throw ValidationException::withMessages(['content' => self::CONTENT_REQUIRED]);
        }

        $stored = $section->content->toArray();

        foreach ($given as $field => $value) {
            $current = $stored[$field] ?? null;

            if (! array_key_exists($field, $stored) || (! is_string($current) && $current !== null)) {
                throw ValidationException::withMessages(['content' => self::FIELD_UNSUPPORTED]);
            }

            if (! is_string($value)) {
                throw ValidationException::withMessages(['content' => self::FIELD_UNSUPPORTED]);
            }

            $stored[$field] = $value;
        }

        return $section->type->contentClass()::from($stored);
    }

    private function saved(HomeSection $section, string $message): string
    {
        return $this->encode([
            'status' => 'saved',
            'id' => $section->id,
            'editUrl' => route('admin.home-sections.edit', $section),
            'message' => $message,
        ]);
    }

    private function refused(string $message): string
    {
        return $this->encode([
            'status' => 'refused',
            'id' => null,
            'editUrl' => null,
            'message' => $message,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encode(array $payload): string
    {
        return (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
