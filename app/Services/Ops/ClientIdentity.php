<?php

namespace App\Services\Ops;

/**
 * Which deployment this is: the client slug, the starter version and the
 * release name. They label alert mails, log records and Sentry events, so one
 * inbox or one Sentry organisation can serve many clients.
 *
 * Every value is checked against a strict pattern and dropped when it does not
 * match, so nothing odd can reach a mail subject, a log line or an event.
 */
final class ClientIdentity
{
    private const ID_PATTERN = '/\A[a-z0-9][a-z0-9-]{0,39}\z/';

    private const VERSION_PATTERN = '/\A[A-Za-z0-9._-]{1,32}\z/';

    private const RELEASE_PATTERN = '/\A[A-Za-z0-9._@+:-]{1,128}\z/';

    /**
     * The client slug from OPS_CLIENT_ID, or null when unset or not a slug.
     */
    public static function id(): ?string
    {
        $id = config('ops.client_id');

        return is_string($id) && preg_match(self::ID_PATTERN, $id) === 1 ? $id : null;
    }

    /**
     * The starter version from the STARTER_VERSION file, or null.
     */
    public static function starterVersion(): ?string
    {
        $file = base_path('STARTER_VERSION');
        $version = is_readable($file) ? file_get_contents($file) : false;

        $version = is_string($version) ? trim($version) : '';

        return preg_match(self::VERSION_PATTERN, $version) === 1 ? $version : null;
    }

    /**
     * Tags for a Sentry event; a value that is not known is left out.
     *
     * @return array<string, string>
     */
    public static function tags(): array
    {
        return array_filter([
            'client' => self::id(),
            'starter_version' => self::starterVersion(),
        ]);
    }

    /**
     * The first usable release name: the explicit one, else the content of the
     * RELEASE file that the deploy writes into the release directory.
     */
    public static function release(mixed $explicit, string $file): ?string
    {
        $fromFile = is_readable($file) ? file_get_contents($file) : false;

        foreach ([$explicit, is_string($fromFile) ? $fromFile : null] as $candidate) {
            $candidate = is_string($candidate) ? trim($candidate) : '';

            if (preg_match(self::RELEASE_PATTERN, $candidate) === 1) {
                return $candidate;
            }
        }

        return null;
    }
}
