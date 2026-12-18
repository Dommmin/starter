<?php

namespace App\Ai\Tools\Chat;

use App\Actions\Faqs\CreateFaq;
use App\Actions\Faqs\UpdateFaq;
use App\Exceptions\ChangeSetFull;
use App\Models\Faq;
use App\Services\ChangeLog\ChangeRecorder;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Saves one faq in the change set of the message. A new faq is created
 * unpublished in the language of the message; an existing one is only
 * changed while it is unpublished, because a published faq has no working
 * copy.
 */
final class SaveFaqDraftTool implements Tool
{
    public const string FULL = 'Zestaw pełny: opublikuj albo odrzuć go przed dalszymi zmianami.';

    public const string NOT_FOUND = 'Nie znaleziono rekordu o podanym id.';

    public const string REQUIRED = 'Pytanie i odpowiedź są wymagane.';

    public const string PUBLISHED = 'Odmowa: wpis FAQ jest opublikowany. Ukryj go albo zmień go ręcznie.';

    public function __construct(private readonly ChatToolContext $context) {}

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): string
    {
        return 'Saves one faq entry. Without an id a new unpublished faq is created in the language of the message; '
            .'with an id an unpublished faq is changed. A published faq is refused: hide it first or edit it by hand.';
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): string
    {
        $arguments = $request->all();
        $id = isset($arguments['id']) && $arguments['id'] !== '' ? (int) $arguments['id'] : null;

        try {
            return $id === null ? $this->create($arguments) : $this->change($id, $arguments);
        } catch (ChangeSetFull) {
            return $this->refused(self::FULL);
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
            'id' => $schema->integer()
                ->description('Id of the faq to change; leave it out to create a new unpublished faq.'),
            'question' => $schema->string()
                ->description('The question.')
                ->required(),
            'answer' => $schema->string()
                ->description('The answer, as plain text or simple HTML.')
                ->required(),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function create(array $arguments): string
    {
        if (($denied = $this->context->authorize('create', Faq::class)) !== null) {
            return $this->refused($denied);
        }

        $question = $this->text($arguments, 'question');
        $answer = $this->text($arguments, 'answer');

        if ($question === null || $answer === null) {
            return $this->refused(self::REQUIRED);
        }

        $faq = app(ChangeRecorder::class)->create($this->context->set, fn (): Faq => app(CreateFaq::class)->handle(
            [
                'question' => $question,
                'answer' => $answer,
                'locale' => $this->context->locale,
                'published' => false,
            ],
            $this->context->user,
        ));

        return $this->saved($faq, 'Zapisano nowy, nieopublikowany wpis FAQ.');
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function change(int $id, array $arguments): string
    {
        $faq = Faq::query()->find($id);

        if ($faq === null) {
            return $this->refused(self::NOT_FOUND);
        }

        if (($denied = $this->context->authorize('update', $faq)) !== null) {
            return $this->refused($denied);
        }

        if ($faq->published) {
            return $this->refused(self::PUBLISHED);
        }

        $attributes = [];

        if (($question = $this->text($arguments, 'question')) !== null) {
            $attributes['question'] = $question;
        }

        if (($answer = $this->text($arguments, 'answer')) !== null) {
            $attributes['answer'] = $answer;
        }

        if ($attributes === []) {
            return $this->refused(self::REQUIRED);
        }

        app(ChangeRecorder::class)->update($this->context->set, $faq, fn (): Faq => app(UpdateFaq::class)->handle(
            $faq,
            $attributes,
            $this->version($faq),
            $this->context->user,
        ));

        return $this->saved($faq, 'Zapisano zmiany nieopublikowanego wpisu FAQ.');
    }

    private function version(Faq $faq): string
    {
        return $faq->updated_at?->toDateTimeString() ?? now()->toDateTimeString();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function text(array $arguments, string $key): ?string
    {
        $value = $arguments[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function saved(Faq $faq, string $message): string
    {
        return $this->encode([
            'status' => 'saved',
            'id' => $faq->id,
            'editUrl' => route('admin.faqs.edit', $faq),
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
