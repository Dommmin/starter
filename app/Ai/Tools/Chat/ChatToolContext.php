<?php

namespace App\Ai\Tools\Chat;

use App\Models\ChangeSet;
use App\Models\User;
use Spatie\Permission\PermissionRegistrar;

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
     * tool runs: the author is read again and the permissions kept in memory
     * are dropped, so a role changed while the message runs counts at once.
     * Null when allowed, otherwise the refusal for the model.
     */
    public function authorize(string $ability, mixed $target): ?string
    {
        $author = User::query()->find($this->user->id);

        if ($author === null) {
            return self::DENIED;
        }

        $this->user = $author;
        app(PermissionRegistrar::class)->clearPermissionsCollection();

        return $author->can($ability, $target) ? null : self::DENIED;
    }
}
