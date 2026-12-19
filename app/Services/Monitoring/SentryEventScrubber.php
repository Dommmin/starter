<?php

namespace App\Services\Monitoring;

use App\Services\Ops\ClientIdentity;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\RequestException;
use PDOException;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\ExceptionDataBag;

/**
 * Strips personal data from an error event before it leaves the server.
 *
 * Kept: exception class, stack trace (file, line, function), release,
 * environment, request method and the matched route pattern, never the
 * concrete path (it can carry a reset or preview token). Removed: query
 * string, cookies, headers, body, user, breadcrumbs, extra data, server name,
 * frame variables, and the message of database and HTTP client errors, which
 * is replaced by the error codes only (their text repeats SQL, bindings,
 * offending rows and response bodies).
 */
final class SentryEventScrubber
{
    public static function scrub(Event $event, ?EventHint $hint = null): Event
    {
        $request = $event->getRequest();

        $event->setRequest(array_filter([
            'method' => $request['method'] ?? null,
            'url' => self::routeUrl($request['url'] ?? null),
        ]));
        $event->setUser(null);
        $event->setBreadcrumb([]);
        $event->setExtra([]);
        $event->setServerName(null);
        $event->setTags([...$event->getTags(), ...ClientIdentity::tags()]);
        $event->setExceptions(array_map(self::scrubException(...), $event->getExceptions()));

        return $event;
    }

    /**
     * Scheme, host and the matched route pattern (`/reset-password/{token}`).
     * Without a matched route only the host is kept.
     */
    private static function routeUrl(mixed $url): ?string
    {
        if (! is_string($url)) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['host'])) {
            return null;
        }

        $origin = ($parts['scheme'] ?? 'https').'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        $pattern = app()->bound('request') ? app('request')->route()?->uri() : null;

        return is_string($pattern) ? $origin.'/'.ltrim($pattern, '/') : $origin;
    }

    private static function scrubException(ExceptionDataBag $exception): ExceptionDataBag
    {
        $exception->setValue(self::scrubMessage($exception->getType(), $exception->getValue()));

        foreach ($exception->getStacktrace()?->getFrames() ?? [] as $frame) {
            $frame->setVars([]);
        }

        return $exception;
    }

    /**
     * Deny by default for database and HTTP client errors: keep only the
     * SQLSTATE or the status code. Other messages lose the values that
     * database-style texts are known to repeat.
     */
    private static function scrubMessage(string $type, string $message): string
    {
        if (is_a($type, QueryException::class, true) || is_a($type, PDOException::class, true)) {
            return preg_match('/SQLSTATE\[([A-Za-z0-9]+)\]/', $message, $state) === 1
                ? 'Database error, SQLSTATE '.$state[1]
                : 'Database error';
        }

        if (is_a($type, RequestException::class, true)) {
            return preg_match('/status code (\d{3})/', $message, $status) === 1
                ? 'HTTP request failed with status '.$status[1]
                : 'HTTP request failed';
        }

        $patterns = [
            '/\s*\(Connection:.*$/s' => '',
            '/\s+DETAIL:.*$/s' => '',
            '/(Failing row contains )\(.*?\)/s' => '$1([redacted])',
            "/(Duplicate entry )'.*?'( for key)/s" => "$1'[redacted]'$2",
            '/(Key \([^)]*\)=)\(.*?\)/s' => '$1([redacted])',
        ];

        return preg_replace(array_keys($patterns), array_values($patterns), $message) ?? '[unreadable message]';
    }
}
