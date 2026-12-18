<?php

namespace App\Ai\Tools\Chat\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * The answer every chat write tool hands to the model: a short JSON object
 * with the outcome, the id of the record, the address of its editor and a
 * message in Polish.
 */
trait RespondsWithChatResult
{
    public const string FULL = 'Zestaw pełny: opublikuj albo odrzuć go przed dalszymi zmianami.';

    public const string NOT_FOUND = 'Nie znaleziono rekordu o podanym id.';

    public const string CLOSED = 'Zestaw został już opublikowany albo odrzucony.';

    protected function saved(Model $record, string $editRoute, string $message): string
    {
        return $this->encode([
            'status' => 'saved',
            'id' => $record->getKey(),
            'editUrl' => route($editRoute, $record),
            'message' => $message,
        ]);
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
