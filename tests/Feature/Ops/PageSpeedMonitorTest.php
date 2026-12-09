<?php

use App\Mail\OpsAlertMail;
use App\Models\PagespeedResult;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/**
 * @param  array{score?: float, lcp?: float, cls?: float, tbt?: float}  $values
 */
function psiResponse(array $values = []): array
{
    return [
        'lighthouseResult' => [
            'categories' => ['performance' => ['score' => $values['score'] ?? 0.97]],
            'audits' => [
                'largest-contentful-paint' => ['numericValue' => $values['lcp'] ?? 1800.4],
                'cumulative-layout-shift' => ['numericValue' => $values['cls'] ?? 0.0123],
                'total-blocking-time' => ['numericValue' => $values['tbt'] ?? 40.2],
            ],
        ],
        'loadingExperience' => ['metrics' => ['INTERACTION_TO_NEXT_PAINT' => ['percentile' => 120]]],
    ];
}

function fakeSite(array $psi, mixed $llms = null): void
{
    Http::fake([
        'www.googleapis.com/*' => Http::response($psi),
        '*/llms.txt' => ($llms instanceof Closure ? $llms() : $llms) ?? Http::response("# Site\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']),
    ]);
}

beforeEach(function () {
    config([
        'app.url' => 'https://site.example.test',
        'ops.alerts.mail_to' => 'ops@example.test',
        'ops.pagespeed.urls' => null,
    ]);
    Mail::fake();
});

test('healthy results are stored for both strategies and raise no alert', function () {
    fakeSite(psiResponse());

    $this->artisan('ops:check-pagespeed')->assertSuccessful();

    expect(PagespeedResult::query()->count())->toBe(2)
        ->and(PagespeedResult::query()->where('strategy', 'mobile')->first())
        ->url->toBe('https://site.example.test/')
        ->performance_score->toBe(97)
        ->lcp_ms->toBe(1800)
        ->tbt_ms->toBe(40)
        ->inp_ms->toBe(120);
    Mail::assertNothingSent();
});

test('a slow page alerts once per URL and strategy and still stores the numbers', function () {
    fakeSite(psiResponse(['score' => 0.55, 'lcp' => 4200.0]));

    $this->artisan('ops:check-pagespeed')->assertFailed();

    expect(PagespeedResult::query()->count())->toBe(2);
    Mail::assertSent(OpsAlertMail::class, 2);
    Mail::assertSent(OpsAlertMail::class, fn (OpsAlertMail $mail): bool => $mail->event === 'ops.pagespeed.degraded'
        && $mail->context['performance_score'] === 55
        && $mail->context['lcp_ms'] === 4200);
});

test('a failing PageSpeed API is not reported as a site problem', function () {
    Http::fake([
        'www.googleapis.com/*' => Http::response([], 500),
        '*/llms.txt' => Http::response("# Site\n", 200, ['Content-Type' => 'text/plain']),
    ]);

    $this->artisan('ops:check-pagespeed')->assertSuccessful();

    expect(PagespeedResult::query()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('a missing or non-text llms.txt raises an alert', function (mixed $answer, string $problem) {
    fakeSite(psiResponse(), $answer);

    $this->artisan('ops:check-pagespeed')->assertFailed();

    Mail::assertSent(OpsAlertMail::class, fn (OpsAlertMail $mail): bool => $mail->event === 'ops.llms_txt.unavailable'
        && $mail->context['problem'] === $problem);
})->with([
    'not found' => [fn () => Http::response('', 404), 'status_404'],
    'html answer' => [fn () => Http::response('<html>', 200, ['Content-Type' => 'text/html']), 'not_text'],
    'empty body' => [fn () => Http::response('', 200, ['Content-Type' => 'text/plain']), 'empty'],
]);

test('the check can be switched off and old history is pruned', function () {
    PagespeedResult::query()->create(['url' => 'https://x.test/', 'strategy' => 'mobile', 'checked_at' => now()->subDays(200)]);
    fakeSite(psiResponse());

    $this->artisan('ops:check-pagespeed')->assertSuccessful();

    expect(PagespeedResult::query()->where('url', 'https://x.test/')->exists())->toBeFalse();

    config(['ops.pagespeed.enabled' => false]);
    Http::fake()->preventStrayRequests();
    $this->artisan('ops:check-pagespeed')->assertSuccessful();
});

test('the check is scheduled daily on one server', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'ops:check-pagespeed'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('30 3 * * *')
        ->and($event->onOneServer)->toBeTrue();
});
