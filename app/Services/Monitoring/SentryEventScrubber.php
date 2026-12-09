<?php

namespace App\Services\Monitoring;

use Sentry\Event;
use Sentry\EventHint;

/**
 * Strips personal data from an error event before it leaves the server.
 *
 * Kept: exception, stack trace, release, environment, request method and the
 * URL path. Removed: query string, cookies, headers, body, user, breadcrumbs,
 * extra data and the server name. Exception messages are sent as they are, so
 * code must not put personal data into them.
 */
final class SentryEventScrubber
{
    public static function scrub(Event $event, ?EventHint $hint = null): Event
    {
        $request = $event->getRequest();
        $url = is_string($request['url'] ?? null) ? strtok($request['url'], '?#') : null;

        $event->setRequest(array_filter([
            'method' => $request['method'] ?? null,
            'url' => $url === false ? null : $url,
        ]));
        $event->setUser(null);
        $event->setBreadcrumb([]);
        $event->setExtra([]);
        $event->setServerName(null);

        return $event;
    }
}
