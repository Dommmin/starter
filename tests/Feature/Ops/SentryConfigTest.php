<?php

use App\Services\Monitoring\SentryEventScrubber;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\Options;
use Sentry\Serializer\PayloadSerializer;
use Sentry\Stacktrace;
use Sentry\State\HubInterface;
use Sentry\UserDataBag;

test('error tracking is off and sends nothing without a DSN', function () {
    $options = app(HubInterface::class)->getClient()?->getOptions();

    expect(config('sentry.dsn'))->toBeEmpty()
        ->and($options?->getDsn())->toBeNull();
});

test('the SDK is set up to keep personal data and traces on the server', function () {
    $options = app(HubInterface::class)->getClient()?->getOptions();

    expect(config('sentry.send_default_pii'))->toBeFalse()
        ->and(config('sentry.traces_sample_rate'))->toBeNull()
        ->and(config('sentry.enable_logs'))->toBeFalse()
        ->and(config('sentry.breadcrumbs'))->each->toBeFalse()
        ->and($options?->shouldSendDefaultPii())->toBeFalse()
        ->and($options?->getBeforeSendCallback())->toBe([SentryEventScrubber::class, 'scrub']);
});

test('the scrubber removes request data, user, breadcrumbs and extra data but keeps the error', function () {
    $event = Event::createEvent();
    $event->setMessage('Something failed');
    $event->setServerName('web-1.internal');
    $event->setUser(UserDataBag::createFromUserIdentifier('42'));
    $event->setExtra(['email' => 'jan@example.test']);
    $event->setBreadcrumb([new Breadcrumb(Breadcrumb::LEVEL_INFO, Breadcrumb::TYPE_DEFAULT, 'sql', 'select * from users where email = ?')]);
    $event->setRequest([
        'method' => 'POST',
        'url' => 'https://client.test/contact?email=jan@example.test&token=secret#x',
        'query_string' => 'email=jan@example.test',
        'cookies' => ['laravel_session' => 'secret'],
        'headers' => ['Authorization' => 'Bearer secret'],
        'data' => ['message' => 'private text'],
    ]);

    $scrubbed = SentryEventScrubber::scrub($event);

    expect($scrubbed->getMessage())->toBe('Something failed')
        ->and($scrubbed->getRequest())->toBe(['method' => 'POST', 'url' => 'https://client.test'])
        ->and($scrubbed->getUser())->toBeNull()
        ->and($scrubbed->getBreadcrumbs())->toBe([])
        ->and($scrubbed->getExtra())->toBe([])
        ->and($scrubbed->getServerName())->toBeNull();
});

test('a scrubbed event contains none of the personal values anywhere', function () {
    $event = Event::createEvent();
    $event->setRequest([
        'url' => 'https://client.test/?email=jan@example.test',
        'cookies' => ['s' => 'secret-cookie'],
        'data' => ['message' => 'private text'],
    ]);

    $json = (new PayloadSerializer(new Options))->serialize(SentryEventScrubber::scrub($event));

    expect($json)->not->toContain('jan@example.test')
        ->not->toContain('secret-cookie')
        ->not->toContain('private text');
});

test('the scrubber sends the route pattern instead of a path that carries a token', function () {
    $url = 'https://client.test/reset-password/secret-token?email=jan@example.test';
    $request = Request::create($url);
    $request->setRouteResolver(fn () => (new Route('GET', 'reset-password/{token}', fn () => null))->bind($request));
    app()->instance('request', $request);

    $event = Event::createEvent();
    $event->setRequest(['method' => 'GET', 'url' => $url]);

    $scrubbed = SentryEventScrubber::scrub($event);
    $json = (new PayloadSerializer(new Options))->serialize($scrubbed);

    expect($scrubbed->getRequest()['url'])->toBe('https://client.test/reset-password/{token}')
        ->and($json)->not->toContain('secret-token')
        ->not->toContain('jan@example.test');
});

test('the scrubber removes values from database errors and frame variables', function (string $message, string $secret) {
    $frame = new Frame('handle', 'app/Foo.php', 10, null, 'app/Foo.php', ['password' => 'hunter2']);
    $event = Event::createEvent();
    $event->setExceptions([
        new ExceptionDataBag(new RuntimeException($message), new Stacktrace([$frame])),
    ]);

    $json = (new PayloadSerializer(new Options))->serialize(SentryEventScrubber::scrub($event));

    expect($json)->not->toContain($secret)
        ->not->toContain('hunter2')
        ->toContain('RuntimeException');
})->with([
    'bindings in SQL' => ['SQLSTATE[23000]: boom (Connection: mysql, SQL: insert into users (email) values (jan@example.test))', 'jan@example.test'],
    'duplicate entry' => ["SQLSTATE[23000]: Duplicate entry 'jan@example.test' for key 'users_email_unique'", 'jan@example.test'],
    'postgres failing row' => ['SQLSTATE[23502]: not null violation: Failing row contains (1, jan@example.test, hunter2)', 'jan@example.test'],
    'postgres detail' => ['SQLSTATE[23505]: unique violation. DETAIL: Key (email)=(jan@example.test) exists.', 'jan@example.test'],
    'postgres key' => ['SQLSTATE[23505]: Key (email)=(jan@example.test) already exists.', 'jan@example.test'],
]);

test('database and HTTP client errors keep only their codes, whatever the message says', function () {
    $query = new QueryException('pgsql', 'insert into users (email) values (?)', ['jan@example.test'], new PDOException('SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value violates unique constraint "users_email_unique" for jan@example.test'));
    $http = new RequestException(new Illuminate\Http\Client\Response(new Response(422, [], '{"email":"jan@example.test"}')));

    $event = Event::createEvent();
    $event->setExceptions([
        new ExceptionDataBag($query),
        new ExceptionDataBag($http),
        new ExceptionDataBag(new PDOException('SQLSTATE[HY000]: no code row 1, jan@example.test')),
    ]);

    $scrubbed = SentryEventScrubber::scrub($event);
    $values = array_map(fn (ExceptionDataBag $e): string => $e->getValue(), $scrubbed->getExceptions());

    expect($values)->toBe([
        'Database error, SQLSTATE 23505',
        'HTTP request failed with status 422',
        'Database error, SQLSTATE HY000',
    ]);
});

test('a scrubbed event carries the client and starter version tags and keeps the tags it had', function () {
    config(['ops.client_id' => 'acme']);
    $version = trim((string) file_get_contents(base_path('STARTER_VERSION')));
    $event = Event::createEvent();
    $event->setTags(['queue' => 'default']);

    $scrubbed = SentryEventScrubber::scrub($event);

    expect($scrubbed->getTags())->toBe([
        'queue' => 'default',
        'client' => 'acme',
        'starter_version' => $version,
    ]);
});

test('the sentry config names no provider host, so a self-hosted DSN needs no code change', function () {
    $config = (string) file_get_contents(config_path('sentry.php'));

    expect($config)->not->toContain('sentry.io')
        ->and($config)->not->toContain('ingest.');
});
