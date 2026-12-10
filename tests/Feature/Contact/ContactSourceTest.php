<?php

use App\Actions\Reports\BuildWeeklyReport;
use App\Enums\LeadChannel;
use App\Http\Requests\Contact\StoreContactMessageRequest;
use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
});

/**
 * @return array<string, mixed>
 */
function sourcePayload(mixed $source): array
{
    return [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.test',
        'message' => 'I would like a quote.',
        'website' => '',
        'form_token' => StoreContactMessageRequest::issueFormToken(now()->subSeconds(10)),
        'source' => $source,
    ];
}

test('a submission stores where the visitor came from, without queries', function () {
    $this->post(route('contact.store'), sourcePayload([
        'page' => '/services/renovation?email=ada@example.test',
        'landing' => '/articles/prices#costs',
        'referrer' => 'https://www.google.com/search?q=private+words',
        'utm_source' => 'newsletter',
        'utm_medium' => 'email',
        'utm_campaign' => 'spring-2026',
    ]))->assertSessionHasNoErrors();

    expect(ContactMessage::query()->sole())
        ->source_page->toBe('/services/renovation')
        ->source_landing->toBe('/articles/prices')
        ->source_referrer->toBe('google.com')
        ->source_utm_source->toBe('newsletter')
        ->source_utm_medium->toBe('email')
        ->source_utm_campaign->toBe('spring-2026');
});

test('a bad source value is dropped and the message is still stored', function (mixed $source) {
    $this->post(route('contact.store'), sourcePayload($source))->assertSessionHasNoErrors();

    expect(ContactMessage::query()->sole())
        ->source_page->toBeNull()
        ->source_landing->toBeNull()
        ->source_referrer->toBeNull()
        ->source_utm_source->toBeNull();
})->with([
    'not an array' => ['google'],
    'nested arrays' => [['page' => ['/a'], 'referrer' => ['x'], 'utm_source' => ['y']]],
    'absolute and script urls' => [['page' => '//evil.test/a', 'landing' => 'javascript:alert(1)', 'referrer' => 'ftp://files.test']],
    'too long' => [['page' => '/'.str_repeat('a', 300), 'utm_source' => str_repeat('a', 101)]],
    'an e-mail address or markup' => [['utm_source' => 'ada@example.test', 'page' => "/a\nb"]],
]);

test('paths that carry a secret token are never stored', function (string $path) {
    $this->post(route('contact.store'), sourcePayload(['page' => '/contact', 'landing' => $path]));

    expect(ContactMessage::query()->sole())
        ->source_page->toBe('/contact')
        ->source_landing->toBeNull();
})->with(['/shared-preview/abc123', '/de/reset-password/abc123', '/newsletter-subscriptions/4/confirm', '/email/verify/1/abc']);

test('the own site is not a referrer', function () {
    $this->post(route('contact.store'), sourcePayload(['page' => '/contact', 'referrer' => url('/articles')]));

    expect(ContactMessage::query()->sole()->source_referrer)->toBeNull();
});

test('the channel follows from the stored source', function (array $attributes, ?LeadChannel $channel) {
    expect(ContactMessage::factory()->create($attributes)->sourceChannel())->toBe($channel);
})->with([
    'no data' => [[], null],
    'campaign wins' => [['source_page' => '/', 'source_referrer' => 'google.com', 'source_utm_source' => 'ads'], LeadChannel::Campaign],
    'search' => [['source_page' => '/', 'source_referrer' => 'google.pl'], LeadChannel::Search],
    'social' => [['source_page' => '/', 'source_referrer' => 'l.facebook.com'], LeadChannel::Social],
    'another site' => [['source_page' => '/', 'source_referrer' => 'notgoogle.com'], LeadChannel::Referral],
    'direct' => [['source_page' => '/'], LeadChannel::Direct],
]);

test('the panel shows the source of a message', function () {
    $message = ContactMessage::factory()->create([
        'source_page' => '/services',
        'source_landing' => '/articles/prices',
        'source_referrer' => 'google.com',
    ]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.contact.show', $message))
        ->assertInertia(fn ($page) => $page
            ->where('contactMessage.source.channel', 'search')
            ->where('contactMessage.source.referrer', 'google.com')
            ->where('contactMessage.source.landing', '/articles/prices')
            ->where('contactMessage.source.page', '/services')
            ->where('contactMessage.source.campaign', null));
});

test('the export carries the source columns', function () {
    ContactMessage::factory()->create([
        'source_page' => '/services',
        'source_utm_source' => '=cmd',
    ]);

    $csv = $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.contact.export'))
        ->assertOk()
        ->streamedContent();

    expect($csv)->toContain('/services')->toContain("'=cmd");
});

test('the weekly report counts channels and pages without raw referrers or campaigns', function () {
    config(['ops.report.seo_audit' => false]);
    ContactMessage::factory()->count(2)->create(['source_page' => '/services', 'source_referrer' => 'google.com']);
    ContactMessage::factory()->create(['source_page' => '/<b>x</b>', 'source_utm_campaign' => 'secret-campaign']);
    ContactMessage::factory()->create();
    ContactMessage::factory()->create(['source_page' => '/old', 'created_at' => now()->subDays(8)]);

    $report = app(BuildWeeklyReport::class)->handle();

    expect($report['contact']['channels'])->toBe(['search' => 2, 'campaign' => 1])
        ->and($report['contact']['pages'])->toBe([['path' => '/services', 'count' => 2]]);

    $mail = view('mail.report.weekly-text', ['report' => $report])->render();

    expect($mail)->toContain('/services')
        ->not->toContain('secret-campaign')
        ->not->toContain('google.com');
});
