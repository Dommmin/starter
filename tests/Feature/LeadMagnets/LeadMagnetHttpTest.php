<?php

use App\Enums\MediaStatus;
use App\Enums\NewsletterStatus;
use App\Models\LeadMagnet;
use App\Models\LeadMagnetRequest;
use App\Models\NewsletterSubscriber;
use App\Models\TurnstileSetting;
use App\Services\Newsletter\NewsletterLinks;
use App\Services\Turnstile\TurnstileVerifier;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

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

function askForMagnet(array $overrides = []): TestResponse
{
    return test()->from('/')->post(route('lead-magnets.store'), [
        'magnet' => 'checklist',
        'newsletter_email' => 'reader@example.com',
        'newsletter_consent' => true,
        'source' => 'article',
        ...$overrides,
    ]);
}

function downloadUrl(NewsletterSubscriber $subscriber, LeadMagnet $magnet): string
{
    return app(NewsletterLinks::class)->leadMagnet($subscriber, $magnet);
}

test('the answer is the same for new, active and unsubscribed addresses', function () {
    NewsletterSubscriber::factory()->active()->create(['email' => 'active@example.com']);
    NewsletterSubscriber::factory()->create(['email' => 'left@example.com', 'status' => NewsletterStatus::Unsubscribed]);

    $answers = collect(['new@example.com', 'active@example.com', 'left@example.com'])
        ->map(fn (string $email): TestResponse => askForMagnet(['newsletter_email' => $email]));

    $answers->each(function (TestResponse $answer): void {
        $answer->assertRedirect('/')
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('public.newsletter.success')]);
    });

    expect($answers->map(fn (TestResponse $answer): int => $answer->status())->unique()->values()->all())->toBe([302])
        ->and(LeadMagnetRequest::query()->count())->toBe(3);
});

test('honeypot and failed turnstile record nothing', function () {
    askForMagnet(['website' => 'https://spam.example'])->assertSessionHasNoErrors();

    TurnstileSetting::factory()->create(['secret_key' => 'synthetic-turnstile-secret']);
    app(TurnstileVerifier::class)->forget();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);

    askForMagnet(['turnstile_token' => 'bad-token'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('public.newsletter.success')]);

    expect(LeadMagnetRequest::query()->count())->toBe(0)
        ->and(NewsletterSubscriber::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('a disabled or unknown magnet is a validation error', function () {
    LeadMagnet::factory()->disabled()->create(['slug' => 'old']);
    LeadMagnet::factory()->withoutFile()->create(['slug' => 'no-file']);

    askForMagnet(['magnet' => 'old'])->assertSessionHasErrors('magnet');
    askForMagnet(['magnet' => 'no-file'])->assertSessionHasErrors('magnet');
    askForMagnet(['magnet' => 'missing'])->assertSessionHasErrors('magnet');
    askForMagnet(['source' => 'footer'])->assertSessionHasErrors('source');

    expect(LeadMagnetRequest::query()->count())->toBe(0)
        ->and(NewsletterSubscriber::query()->count())->toBe(0);
});

test('module off gives 404', function () {
    $subscriber = NewsletterSubscriber::factory()->active()->create();
    LeadMagnetRequest::factory()->create([
        'lead_magnet_id' => $this->magnet->id,
        'newsletter_subscriber_id' => $subscriber->id,
    ]);
    $url = downloadUrl($subscriber, $this->magnet);

    config(['modules.lead_magnets' => false]);

    askForMagnet()->assertNotFound();
    $this->get($url)->assertNotFound();

    expect(LeadMagnetRequest::query()->count())->toBe(1);
});

test('an active reader with a request downloads the file and the first download is remembered', function () {
    Storage::fake('media');
    $file = $this->magnet->file;
    Storage::disk('media')->put($file->path, '%PDF-1.7');
    $subscriber = NewsletterSubscriber::factory()->active()->create();
    $request = LeadMagnetRequest::factory()->create([
        'lead_magnet_id' => $this->magnet->id,
        'newsletter_subscriber_id' => $subscriber->id,
    ]);
    $url = downloadUrl($subscriber, $this->magnet);

    $this->get($url)->assertOk()->assertDownload($file->original_name);

    $first = $request->refresh()->first_downloaded_at;
    expect($first)->not->toBeNull();

    $this->travel(1)->minutes();
    $this->get($url)->assertOk();

    expect($request->refresh()->first_downloaded_at->equalTo($first))->toBeTrue();
});

test('the download is refused without a request, after leaving, for a material taken down, unscanned or gone', function () {
    Storage::fake('media');
    $file = $this->magnet->file;
    Storage::disk('media')->put($file->path, '%PDF-1.7');
    $subscriber = NewsletterSubscriber::factory()->active()->create();
    $url = downloadUrl($subscriber, $this->magnet);

    $this->get($url)->assertNotFound();

    $request = LeadMagnetRequest::factory()->create([
        'lead_magnet_id' => $this->magnet->id,
        'newsletter_subscriber_id' => $subscriber->id,
    ]);
    $this->get($url)->assertOk();

    $subscriber->update(['status' => NewsletterStatus::Unsubscribed]);
    $this->get($url)->assertNotFound();
    $subscriber->update(['status' => NewsletterStatus::Active]);

    $this->magnet->update(['enabled' => false]);
    $this->get($url)->assertNotFound();
    $this->magnet->update(['enabled' => true]);

    $file->forceFill(['status' => MediaStatus::Quarantine])->save();
    $this->get($url)->assertNotFound();
    $file->forceFill(['status' => MediaStatus::Clean])->save();

    $this->magnet->delete();
    $this->get($url)->assertNotFound();
});

test('a tampered or expired download link is refused', function () {
    $subscriber = NewsletterSubscriber::factory()->active()->create();
    $request = LeadMagnetRequest::factory()->create([
        'lead_magnet_id' => $this->magnet->id,
        'newsletter_subscriber_id' => $subscriber->id,
    ]);
    $url = downloadUrl($subscriber, $this->magnet);

    $this->get($url.'x')->assertForbidden();
    $this->travel(8)->days();
    $this->get($url)->assertForbidden();

    expect($request->refresh()->first_downloaded_at)->toBeNull();
});
