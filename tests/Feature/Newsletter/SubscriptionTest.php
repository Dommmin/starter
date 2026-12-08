<?php

use App\Enums\NewsletterStatus;
use App\Models\MediaAsset;
use App\Models\NewsletterSetting;
use App\Models\NewsletterSubscriber;
use App\Notifications\Newsletter\ConfirmSubscription;
use App\Notifications\Newsletter\SubscriptionConfirmed;
use App\Services\Newsletter\NewsletterLinks;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    config(['modules.newsletter' => true, 'newsletter.mailerlite.api_key' => null]);
    Notification::fake();
});

function signUp(string $email = 'Reader@Example.com', array $data = []): TestResponse
{
    return test()->from('/')->post(route('newsletter.store'), [
        'newsletter_email' => $email,
        'newsletter_consent' => true,
        ...$data,
    ]);
}

function links(): NewsletterLinks
{
    return app(NewsletterLinks::class);
}

test('a sign-up waits for confirmation and a repeat sends no second mail soon', function () {
    signUp()->assertRedirect('/');
    signUp('reader@example.com')->assertSessionHasNoErrors();

    $subscriber = NewsletterSubscriber::query()->sole();
    expect($subscriber->email)->toBe('reader@example.com')
        ->and($subscriber->status)->toBe(NewsletterStatus::Pending)
        ->and($subscriber->consented_at)->not->toBeNull();
    Notification::assertSentToTimes($subscriber, ConfirmSubscription::class, 1);

    $this->travel(11)->minutes();
    signUp();
    Notification::assertSentToTimes($subscriber, ConfirmSubscription::class, 2);
});

test('an active reader signing up again gets the same answer and no mail', function () {
    $subscriber = NewsletterSubscriber::factory()->active()->create(['email' => 'reader@example.com']);

    signUp()->assertSessionHasNoErrors();

    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Active);
    Notification::assertNothingSent();
});

test('the honeypot and a missing consent store nothing', function () {
    signUp('bot@example.com', ['website' => 'x'])->assertSessionHasNoErrors();
    signUp('reader@example.com', ['newsletter_consent' => false])->assertSessionHasErrors('newsletter_consent');

    expect(NewsletterSubscriber::query()->count())->toBe(0);
});

test('opening the confirm link changes nothing, the button confirms', function () {
    $subscriber = NewsletterSubscriber::factory()->create();
    $url = links()->confirm($subscriber);

    $this->get($url)->assertOk();
    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Pending);

    $this->post($url)->assertRedirect($url);

    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Active);
    Notification::assertSentTo($subscriber, SubscriptionConfirmed::class);
});

test('a tampered or expired confirm link is refused', function () {
    $subscriber = NewsletterSubscriber::factory()->create();
    $url = links()->confirm($subscriber);

    $this->post($url.'x')->assertForbidden();
    $this->travel(8)->days();
    $this->post($url)->assertForbidden();

    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Pending);
});

test('unsubscribing works and an old confirm link does not bring the reader back', function () {
    $subscriber = NewsletterSubscriber::factory()->create();
    $confirm = links()->confirm($subscriber);
    $unsubscribe = links()->unsubscribe($subscriber);

    $this->get($unsubscribe)->assertOk();
    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Pending);

    $this->post($unsubscribe);
    $this->post($confirm);

    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Unsubscribed);
});

test('the gift is downloadable only by an active reader through the signed link', function () {
    Storage::fake('media');
    $file = MediaAsset::factory()->create(['disk' => 'media', 'path' => 'gift.pdf', 'mime' => 'application/pdf', 'original_name' => 'gift.pdf', 'status' => 'clean']);
    Storage::disk('media')->put('gift.pdf', '%PDF-1.7');
    NewsletterSetting::factory()->create(['lead_magnet_media_id' => $file->id]);
    $subscriber = NewsletterSubscriber::factory()->active()->create();
    $url = links()->download($subscriber);

    $this->get($url)->assertOk()->assertDownload('gift.pdf');

    $subscriber->update(['status' => NewsletterStatus::Unsubscribed]);
    $this->get($url)->assertNotFound();
});

test('a disabled module has no confirm page and stores nothing', function () {
    $subscriber = NewsletterSubscriber::factory()->create();
    $url = links()->confirm($subscriber);
    config(['modules.newsletter' => false]);

    $this->get($url)->assertNotFound();
    signUp('other@example.com')->assertNotFound();

    expect(NewsletterSubscriber::query()->count())->toBe(1);
});

test('unconfirmed sign-ups older than 30 days are pruned', function () {
    NewsletterSubscriber::factory()->create(['consented_at' => now()->subDays(31)]);
    $kept = NewsletterSubscriber::factory()->active()->create(['consented_at' => now()->subDays(31)]);

    $this->artisan('model:prune', ['--model' => [NewsletterSubscriber::class]]);

    expect(NewsletterSubscriber::query()->pluck('id')->all())->toBe([$kept->id]);
});
