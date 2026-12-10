<?php

use App\Actions\Reports\BuildWeeklyReport;
use App\Enums\CommentStatus;
use App\Enums\ContactMessageStatus;
use App\Enums\NewsletterStatus;
use App\Mail\WeeklyReportMail;
use App\Models\Comment;
use App\Models\ContactMessage;
use App\Models\NewsletterSubscriber;
use App\Models\NotFoundLog;
use App\Models\PagespeedResult;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config([
        'ops.report.seo_audit' => false,
        'ops.backup.status_file' => null,
        'modules.newsletter' => true,
        'modules.comments' => true,
    ]);
});

test('the report counts only the last seven days and leaves out visitor data', function () {
    $this->freezeSecond();

    ContactMessage::factory()->create(['created_at' => now()->subDays(2)]);
    ContactMessage::factory()->create(['created_at' => now()->subDays(20), 'status' => ContactMessageStatus::Failed]);
    NewsletterSubscriber::factory()->create(['status' => NewsletterStatus::Active, 'confirmed_at' => now()->subDay()]);
    NewsletterSubscriber::factory()->create(['status' => NewsletterStatus::Active, 'confirmed_at' => now()->subDays(30)]);
    Comment::factory()->create(['status' => CommentStatus::Pending]);
    NotFoundLog::query()->create(['path' => '/old-offer', 'hits' => 9, 'last_seen_at' => now()->subDay()]);
    NotFoundLog::query()->create(['path' => '/ancient', 'hits' => 99, 'last_seen_at' => now()->subDays(40)]);

    $report = app(BuildWeeklyReport::class)->handle();

    expect($report['contact'])->toBe(['received' => 1, 'failed' => 1, 'channels' => [], 'pages' => []])
        ->and($report['newsletter'])->toBe(['new' => 1, 'active' => 2])
        ->and($report['comments'])->toBe(['pending' => 1])
        ->and($report['not_found'])->toBe(['paths' => 1, 'top' => [['path' => '/old-offer', 'hits' => 9]]])
        ->and($report['backup'])->toBe(['state' => 'unknown', 'age_hours' => null])
        ->and($report['seo'])->toBeNull();
});

test('disabled modules are left out of the report', function () {
    config(['modules.newsletter' => false, 'modules.comments' => false]);

    $report = app(BuildWeeklyReport::class)->handle();

    expect($report['newsletter'])->toBeNull()
        ->and($report['comments'])->toBeNull();
});

test('the backup state follows the status file', function (?int $hoursAgo, string $state) {
    $file = storage_path('framework/testing/weekly-report-backup');
    File::ensureDirectoryExists(dirname($file));
    File::delete($file);

    if ($hoursAgo !== null) {
        File::put($file, now()->subHours($hoursAgo)->toIso8601String());
    }

    config(['ops.backup.status_file' => $file, 'ops.backup.max_age_hours' => 26]);

    expect(app(BuildWeeklyReport::class)->handle()['backup']['state'])->toBe($state);
})->with([
    'fresh' => [3, 'ok'],
    'too old' => [60, 'stale'],
    'never' => [null, 'missing'],
]);

test('the seo crawl summary counts blockers and warnings', function () {
    config(['ops.report.seo_audit' => true, 'app.url' => 'https://site.test']);
    Http::fake(['*' => Http::response('', 404)]);

    $seo = app(BuildWeeklyReport::class)->handle()['seo'];

    expect($seo)->not->toBeNull()
        ->and($seo['blockers'])->toBeGreaterThan(0)
        ->and($seo['top'])->not->toBeEmpty();
});

test('the command mails every valid recipient and skips bad addresses', function () {
    Mail::fake();
    config(['ops.report.mail_to' => 'owner@example.test, not-an-address ,second@example.test']);

    $this->artisan('ops:weekly-report')->assertSuccessful();

    Mail::assertSent(WeeklyReportMail::class, fn (WeeklyReportMail $mail): bool => $mail->hasTo('owner@example.test')
        && $mail->hasTo('second@example.test')
        && count($mail->to) === 2);
});

test('the command sends nothing without a configured recipient', function (?string $value) {
    Mail::fake();
    config(['ops.report.mail_to' => $value]);

    $this->artisan('ops:weekly-report')->assertSuccessful();

    Mail::assertNothingSent();
})->with([null, '', 'nobody']);

test('the mail text shows the numbers and carries no visitor details', function () {
    ContactMessage::factory()->create(['name' => 'Jane Visitor', 'email' => 'jane@visitor.test', 'message' => 'Secret request']);
    NotFoundLog::query()->create(['path' => '/gone', 'hits' => 3, 'last_seen_at' => now()]);

    $text = (new WeeklyReportMail(app(BuildWeeklyReport::class)->handle()))->render();

    expect($text)->toContain('/gone')
        ->and($text)->not->toContain('Jane Visitor')
        ->and($text)->not->toContain('jane@visitor.test')
        ->and($text)->not->toContain('Secret request');
});

test('404 paths that could pass as text or links are counted but not listed', function () {
    foreach ([
        '/PLEASE-CALL-+48-123-AND-PAY-NOW' => 50,
        "/line\nbreak" => 40,
        '/https://evil.example/login' => 30,
        '/'.str_repeat('a', 120) => 20,
        '/old-offer' => 5,
    ] as $path => $hits) {
        NotFoundLog::query()->create(['path' => $path, 'hits' => $hits, 'last_seen_at' => now()]);
    }

    $notFound = app(BuildWeeklyReport::class)->handle()['not_found'];

    expect($notFound['paths'])->toBe(5)
        ->and($notFound['top'])->toBe([['path' => '/old-offer', 'hits' => 5]]);
});

test('the report is scheduled weekly on one server', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'ops:weekly-report'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 7 * * 1')
        ->and($event->onOneServer)->toBeTrue();
});

test('the report shows the newest PageSpeed run of each address and strategy', function () {
    $this->freezeSecond();

    $row = fn (string $strategy, int $score, int $daysAgo): array => [
        'url' => 'https://site.test/', 'strategy' => $strategy, 'performance_score' => $score,
        'lcp_ms' => 1840, 'cls' => 0.012, 'checked_at' => now()->subDays($daysAgo),
    ];
    PagespeedResult::query()->create($row('mobile', 60, 3));
    PagespeedResult::query()->create($row('mobile', 95, 1));
    PagespeedResult::query()->create($row('desktop', 99, 20));

    $report = app(BuildWeeklyReport::class)->handle();

    expect($report['pagespeed'])->toBe([['url' => 'https://site.test/', 'strategy' => 'mobile', 'score' => 95, 'lcp' => 1.8, 'cls' => 0.012]]);

    Mail::fake();
    $this->artisan('ops:weekly-report')->assertSuccessful();
});

test('the mail lists the PageSpeed results when there are any', function () {
    $report = app(BuildWeeklyReport::class)->handle();
    $report['pagespeed'] = [['url' => 'https://site.test/', 'strategy' => 'mobile', 'score' => 95, 'lcp' => 1.8, 'cls' => 0.012]];

    $rendered = (new WeeklyReportMail($report))->render();

    expect($rendered)->toContain('mobile')->toContain('95')->toContain('1.8');
});
