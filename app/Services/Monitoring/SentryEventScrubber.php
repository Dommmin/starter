<?php

namespace App\Services\Monitoring;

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
 * frame variables and the values inside database error messages.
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
        $exception->setValue(self::scrubMessage($exception->getValue()));

        foreach ($exception->getStacktrace()?->getFrames() ?? [] as $frame) {
            $frame->setVars([]);
        }

        return $exception;
    }

    /**
     * Database errors repeat the SQL, its bindings and the offending value
     * ("Duplicate entry 'jan@example.test'"). Keep the reason, drop the data.
     */
    private static function scrubMessage(string $message): string
    {
        $patterns = [
            '/\s*\(Connection:.*$/s' => '',
            "/(Duplicate entry )'.*?'( for key)/s" => "$1'[redacted]'$2",
            '/(Key \([^)]*\)=)\(.*?\)/s' => '$1([redacted])',
        ];

        return preg_replace(array_keys($patterns), array_values($patterns), $message) ?? '[unreadable message]';
    }
}
