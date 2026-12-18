<?php

use App\Actions\LeadMagnets\RequestLeadMagnet;
use App\Actions\Newsletter\ConfirmSubscriber;
use App\Enums\NewsletterStatus;
use App\Models\LeadMagnet;
use App\Models\LeadMagnetRequest;
use App\Models\MediaAsset;
use App\Models\NewsletterSetting;
use App\Models\NewsletterSubscriber;
use App\Notifications\Newsletter\ConfirmSubscription;
use App\Notifications\Newsletter\LeadMagnetDelivery;
use App\Notifications\Newsletter\SubscriptionConfirmed;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    config([
        'modules.newsletter' => true,
        'modules.lead_magnets' => true,
        'newsletter.mailerlite.api_key' => null,
    ]);
    Notification::fake();

    $this->magnet = LeadMagnet::factory()->create([
        'slug' => 'checklist',
        'content' => ['en' => [
            'title' => 'Launch checklist',
            'description' => 'Everything to check before launch.',
            'cta_label' => 'Download',
        ]],
    ]);
});

function requestMagnet(LeadMagnet $magnet, string $email = 'reader@example.com'): void
{
    app(RequestLeadMagnet::class)->handle($magnet, $email, 'en', 'article');
}

test('a new address gets the confirmation and the requested magnet after confirming', function () {
    requestMagnet($this->magnet);

    $subscriber = NewsletterSubscriber::query()->sole();
    $request = LeadMagnetRequest::query()->sole();

    expect($subscriber->status)->toBe(NewsletterStatus::Pending)
        ->and($subscriber->source)->toBe('magnet:checklist')
        ->and($request->delivered_at)->toBeNull()
        ->and($request->last_sent_at)->toBeNull();
    Notification::assertSentToTimes($subscriber, ConfirmSubscription::class, 1);

    app(ConfirmSubscriber::class)->handle($subscriber);

    Notification::assertSentToTimes($subscriber, SubscriptionConfirmed::class, 1);
    Notification::assertSentTo($subscriber, SubscriptionConfirmed::class, function (SubscriptionConfirmed $mail) use ($subscriber): bool {
        return $mail->downloadUrl === null
            && count($mail->materials) === 1
            && $mail->materials[0]['title'] === 'Launch checklist'
            && str_contains($mail->materials[0]['url'], "/newsletter-subscriptions/{$subscriber->id}/materials/checklist");
    });
    Notification::assertNotSentTo($subscriber, LeadMagnetDelivery::class);

    expect($request->refresh()->delivered_at)->not->toBeNull()
        ->and($request->last_sent_at)->not->toBeNull();
});

test('confirming without requests keeps the welcome file', function () {
    $file = MediaAsset::factory()->pdf()->clean()->create();
    NewsletterSetting::factory()->create(['lead_magnet_media_id' => $file->id]);
    $subscriber = NewsletterSubscriber::factory()->create();

    app(ConfirmSubscriber::class)->handle($subscriber);

    Notification::assertSentTo($subscriber, SubscriptionConfirmed::class, function (SubscriptionConfirmed $mail) use ($subscriber): bool {
        return $mail->materials === []
            && $mail->downloadUrl !== null
            && str_contains($mail->downloadUrl, "/newsletter-subscriptions/{$subscriber->id}/download");
    });
});

test('an active reader gets the magnet at once', function () {
    $subscriber = NewsletterSubscriber::factory()->active()->create(['email' => 'reader@example.com']);

    requestMagnet($this->magnet);

    Notification::assertSentToTimes($subscriber, LeadMagnetDelivery::class, 1);
    Notification::assertNotSentTo($subscriber, ConfirmSubscription::class);

    $request = LeadMagnetRequest::query()->sole();
    expect($request->delivered_at)->not->toBeNull()
        ->and($request->last_sent_at)->not->toBeNull();
});

test('a second request within ten minutes sends nothing, after ten it sends again', function () {
    $subscriber = NewsletterSubscriber::factory()->active()->create(['email' => 'reader@example.com']);

    requestMagnet($this->magnet);
    requestMagnet($this->magnet);

    Notification::assertSentToTimes($subscriber, LeadMagnetDelivery::class, 1);

    $this->travel(11)->minutes();
    requestMagnet($this->magnet);

    Notification::assertSentToTimes($subscriber, LeadMagnetDelivery::class, 2);
    expect(LeadMagnetRequest::query()->count())->toBe(1);
});

test('repeated requests do not push the window', function () {
    $subscriber = NewsletterSubscriber::factory()->active()->create(['email' => 'reader@example.com']);
    $sent = null;

    requestMagnet($this->magnet);
    $sent = LeadMagnetRequest::query()->sole()->last_sent_at;

    $this->travel(5)->minutes();
    requestMagnet($this->magnet);
    $this->travel(4)->minutes();
    requestMagnet($this->magnet);

    Notification::assertSentToTimes($subscriber, LeadMagnetDelivery::class, 1);
    expect(LeadMagnetRequest::query()->sole()->last_sent_at->equalTo($sent))->toBeTrue();

    $this->travel(2)->minutes();
    requestMagnet($this->magnet);

    Notification::assertSentToTimes($subscriber, LeadMagnetDelivery::class, 2);
});

test('the first sign-up source is the magnet, an existing source stays', function () {
    requestMagnet($this->magnet, 'new@example.com');

    expect(NewsletterSubscriber::query()->where('email', 'new@example.com')->sole()->source)->toBe('magnet:checklist');

    $known = NewsletterSubscriber::factory()->create(['email' => 'known@example.com', 'source' => 'footer']);
    requestMagnet($this->magnet, 'known@example.com');

    expect($known->refresh()->source)->toBe('footer');
});

test('bounced, complained and unsubscribed readers go through a fresh confirmation', function (NewsletterStatus $status) {
    $subscriber = NewsletterSubscriber::factory()->create(['email' => 'reader@example.com', 'status' => $status]);

    requestMagnet($this->magnet);

    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Pending);
    Notification::assertSentToTimes($subscriber, ConfirmSubscription::class, 1);
    Notification::assertNotSentTo($subscriber, LeadMagnetDelivery::class);
})->with([
    'bounced' => [NewsletterStatus::Bounced],
    'complained' => [NewsletterStatus::Complained],
    'unsubscribed' => [NewsletterStatus::Unsubscribed],
]);

test('a disabled magnet records nothing and sends nothing', function () {
    $disabled = LeadMagnet::factory()->disabled()->create(['slug' => 'old']);

    requestMagnet($disabled);

    expect(LeadMagnetRequest::query()->count())->toBe(0)
        ->and(NewsletterSubscriber::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('the material title falls back to another language', function () {
    $magnet = LeadMagnet::factory()->create([
        'slug' => 'szablon',
        'content' => ['pl' => [
            'title' => 'Szablon oferty',
            'description' => 'Gotowy szablon.',
            'cta_label' => 'Pobierz',
        ]],
    ]);
    $subscriber = NewsletterSubscriber::factory()->create(['email' => 'reader@example.com']);

    requestMagnet($magnet);
    app(ConfirmSubscriber::class)->handle($subscriber);

    Notification::assertSentTo($subscriber, SubscriptionConfirmed::class, function (SubscriptionConfirmed $mail): bool {
        return $mail->materials[0]['title'] === 'Szablon oferty';
    });
});

test('a queued material mail is dropped for a reader who left or a material taken down', function () {
    $subscriber = NewsletterSubscriber::factory()->active()->create();
    $mail = new LeadMagnetDelivery($this->magnet, 'https://example.test/download', 'https://example.test/unsubscribe');

    expect($mail->shouldSend($subscriber, 'mail'))->toBeTrue();

    $subscriber->update(['status' => NewsletterStatus::Unsubscribed]);
    expect($mail->shouldSend($subscriber, 'mail'))->toBeFalse();

    $subscriber->update(['status' => NewsletterStatus::Active]);
    $this->magnet->update(['enabled' => false]);
    expect($mail->shouldSend($subscriber, 'mail'))->toBeFalse();
});

test('with the module switched off, confirming keeps the welcome file', function () {
    $file = MediaAsset::factory()->pdf()->clean()->create();
    NewsletterSetting::factory()->create(['lead_magnet_media_id' => $file->id]);
    requestMagnet($this->magnet);
    config(['modules.lead_magnets' => false]);
    $subscriber = NewsletterSubscriber::query()->sole();

    app(ConfirmSubscriber::class)->handle($subscriber);

    Notification::assertSentTo($subscriber, SubscriptionConfirmed::class, fn (SubscriptionConfirmed $mail): bool => $mail->materials === [] && $mail->downloadUrl !== null);
    expect(LeadMagnetRequest::query()->sole()->delivered_at)->toBeNull();
});

test('one material is a button in the confirmation mail, several are links with safe titles', function () {
    $subscriber = NewsletterSubscriber::factory()->active()->create(['locale' => 'en']);

    $one = (new SubscriptionConfirmed('https://example.test/leave', null, [['title' => 'Checklist', 'url' => 'https://example.test/a']]))->toMail($subscriber);
    $two = (new SubscriptionConfirmed('https://example.test/leave', null, [
        ['title' => 'Check]list', 'url' => 'https://example.test/a'],
        ['title' => 'Template', 'url' => 'https://example.test/b'],
    ]))->toMail($subscriber);

    expect($one->actionUrl)->toBe('https://example.test/a')
        ->and(implode("\n", $two->introLines))->toContain('[Check)list](https://example.test/a)', '[Template](https://example.test/b)');
});
