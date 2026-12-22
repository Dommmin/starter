<?php

namespace App\Ai\Tools\Chat;

use App\Models\ChangeSet;
use App\Models\User;

/**
 * What every chat tool of one message works with: the author of the message,
 * the change set its writes belong to and the language the panel shows.
 * One instance per message.
 */
final class ChatToolContext
{
    /**
     * Plain refusal handed to the model instead of an exception.
     */
    public const string DENIED = 'Odmowa: brak uprawnień do tej treści.';

    public function __construct(
        public User $user,
        public ChangeSet $set,
        public string $locale,
    ) {}

    /**
     * Check the permission of the message author again, at the moment the
     * tool runs. Null when allowed, otherwise the refusal for the model.
     */
    public function authorize(string $ability, mixed $target): ?string
    {
        return $this->user->can($ability, $target) ? null : self::DENIED;
    }
}
