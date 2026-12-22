<?php

namespace App\Ai\Tools\Chat;

use App\Actions\Faqs\CreateFaq;
use App\Actions\Faqs\UpdateFaq;
use App\Ai\Tools\Chat\Concerns\RespondsWithChatResult;
use App\Ai\Tools\Chat\Concerns\ValidatesChatInput;
use App\Exceptions\ChangeSetClosed;
use App\Exceptions\ChangeSetFull;
use App\Http\Requests\Admin\Faqs\StoreFaqRequest;
use App\Models\Faq;
use App\Services\ChangeLog\ChangeRecorder;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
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
    use RespondsWithChatResult, ValidatesChatInput;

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

        $input = [
            'question' => $question,
            'answer' => $answer,
            'locale' => $this->context->locale,
            'published' => false,
        ];

        if (($error = $this->firstError($input, StoreFaqRequest::fieldRules())) !== null) {
            return $this->refused($error);
        }

        $faq = app(ChangeRecorder::class)->create($this->context->set, fn (): Faq => app(CreateFaq::class)->handle(
            $input,
            $this->context->user,
        ));

        return $this->saved($faq, 'admin.faqs.edit', $this->withUnverifiedWarning($this->context, 'Zapisano nowy, nieopublikowany wpis FAQ.', $arguments));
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

        $existing = $this->storedText($faq);

        $question = $this->text($arguments, 'question');
        $answer = $this->text($arguments, 'answer');

        if ($question === null && $answer === null) {
            return $this->refused(self::REQUIRED);
        }

        $input = [
            'question' => $question ?? $faq->question,
            'answer' => $answer ?? $faq->answer,
            'locale' => $faq->locale,
            'position' => $faq->position,
            'published' => false,
        ];

        if (($error = $this->firstError($input, StoreFaqRequest::fieldRules())) !== null) {
            return $this->refused($error);
        }

        app(ChangeRecorder::class)->update($this->context->set, $faq, fn (): Faq => app(UpdateFaq::class)->handle(
            $faq,
            Arr::only($input, ['question', 'answer']),
            $this->version($faq),
            $this->context->user,
        ));

        return $this->saved($faq, 'admin.faqs.edit', $this->withUnverifiedWarning($this->context, 'Zapisano zmiany nieopublikowanego wpisu FAQ.', $arguments, $existing));
    }
}
