<?php

namespace App\Ai\Tools\Chat\Concerns;

use App\Ai\Tools\Chat\ChatToolContext;
use App\Models\SiteSetting;
use App\Support\Assistant\UnverifiedFacts;
use App\Support\Audit\AuditSubjectLinks;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * The answer every chat write tool hands to the model: a short JSON object
 * with the outcome, the id of the record, the address of its editor (when the
 * author may open it) and a message in Polish.
 */
trait RespondsWithChatResult
{
    public const string FULL = 'Zestaw pełny: opublikuj albo odrzuć go przed dalszymi zmianami.';

    public const string NOT_FOUND = 'Nie znaleziono rekordu o podanym id.';

    public const string CLOSED = 'Zestaw został już opublikowany albo odrzucony.';

    protected function saved(Model $record, string $message): string
    {
        return $this->encode([
            'status' => 'saved',
            'id' => $record->getKey(),
            'editUrl' => AuditSubjectLinks::urlOf($record, $this->context->user),
            'message' => $message,
        ]);
    }

    /**
     * The message with one more sentence when the text the model wrote holds
     * contact details that neither the live settings nor the settings
     * proposal of the current set contain. A warning only: the save stands.
     *
     * @param  array<array-key, mixed>  $arguments  The arguments of the tool call; every text in them is scanned.
     */
    protected function withUnverifiedWarning(ChatToolContext $context, string $message, array $arguments, string $existing = ''): string
    {
        try {
            $texts = [];
            array_walk_recursive($arguments, function (mixed $value) use (&$texts): void {
                if (is_string($value)) {
                    $texts[] = $value;
                }
            });

            $text = implode("\n", $texts);

            if (! preg_match('/[@\d]/', $text)) {
                return $message;
            }

            $proposal = $context->set->entries()
                ->where('subject_type', (new SiteSetting)->getMorphClass())
                ->whereNull('undone_at')
                ->first()->after ?? [];

            $found = UnverifiedFacts::scan(
                $text,
                SiteSetting::query()->find(SiteSetting::SINGLETON_ID) ?? new SiteSetting,
                $proposal,
                $existing,
            );

            return $found === []
                ? $message
                : $message.' Uwaga: w treści są dane, których nie ma jeszcze w ustawieniach: '.implode(', ', $found).'. Jeśli podała je osoba, najpierw zapisz je w save_site_settings; w przeciwnym razie zamień je na [DO UZUPEŁNIENIA].';
        } catch (Throwable) {
            // The save already happened: a failed scan must not undo it.
            return $message;
        }
    }

    /**
     * The stored text of a record and of its translations, read before the
     * tool changes it: values already in it are not new to the warning.
     */
    protected function storedText(Model $record): string
    {
        $strings = static fn (Model $model): array => array_filter($model->getAttributes(), is_string(...));
        $parts = $strings($record);

        if (method_exists($record, 'translations')) {
            foreach ($record->translations()->get() as $translation) {
                $parts = [...$parts, ...$strings($translation)];
            }
        }

        return implode("\n", $parts);
    }

    protected function refused(string $message): string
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

    /**
     * A text argument of the model, or null when it is missing or blank.
     *
     * @param  array<string, mixed>  $arguments
     */
    protected function text(array $arguments, string $key): ?string
    {
        $value = $arguments[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * The version of the record the tool loaded (optimistic locking).
     */
    protected function version(Model $record): string
    {
        return $record->updated_at?->toDateTimeString() ?? now()->toDateTimeString();
    }
}
