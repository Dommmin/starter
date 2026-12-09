<?php

use App\Services\Monitoring\SentryEventScrubber;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\Options;
use Sentry\Serializer\PayloadSerializer;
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
        ->and($scrubbed->getRequest())->toBe(['method' => 'POST', 'url' => 'https://client.test/contact'])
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
