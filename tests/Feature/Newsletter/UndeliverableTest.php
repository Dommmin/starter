<?php

use App\Actions\Newsletter\MarkUndeliverable;
use App\Actions\Newsletter\Unsubscribe;
use App\Enums\NewsletterStatus;
use App\Jobs\FanOutArticleNewsletter;
use App\Jobs\SyncNewsletterSubscriber;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\NewsletterSetting;
use App\Models\NewsletterSubscriber;
use App\Notifications\Newsletter\ConfirmSubscription;
use App\Notifications\Newsletter\NewArticle;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    config(['modules.newsletter' => true, 'newsletter.mailerlite.api_key' => null]);
    Notification::fake();
    Http::preventStrayRequests();
});

function mailerLiteHook(array $payload, ?string $secret = 'hook-secret'): TestResponse
{
    $body = json_encode($payload);

    return test()->call('POST', '/webhooks/mailerlite', server: [
        'CONTENT_TYPE' => 'application/json',
        ...($secret === null ? [] : ['HTTP_SIGNATURE' => hash_hmac('sha256', $body, $secret)]),
    ], content: $body);
}

test('a bounced reader is not turned into unsubscribed by a later unsubscribe', function () {
    Queue::fake();
    $subscriber = NewsletterSubscriber::factory()->active()->create();

    app(MarkUndeliverable::class)->handle($subscriber, NewsletterStatus::Bounced);

    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Bounced)
        ->and($subscriber->unsubscribed_at)->not->toBeNull();
    Queue::assertPushed(SyncNewsletterSubscriber::class, 1);

    // The same report twice changes nothing and leaves no second job.
    app(MarkUndeliverable::class)->handle($subscriber->refresh(), NewsletterStatus::Bounced);
    app(Unsubscribe::class)->handle($subscriber->refresh());

    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Bounced);
    Queue::assertPushed(SyncNewsletterSubscriber::class, 1);
});

test('only a bounce or a complaint blocks an address', function () {
    $subscriber = NewsletterSubscriber::factory()->active()->create();

    expect(fn () => app(MarkUndeliverable::class)->handle($subscriber, NewsletterStatus::Unsubscribed))
        ->toThrow(InvalidArgumentException::class);

    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Active);
});

test('MailerLite bounce and spam map to the new statuses', function () {
    NewsletterSetting::factory()->create(['mailerlite_webhook_secret' => 'hook-secret']);
    $subscriber = NewsletterSubscriber::factory()->active()->create(['email' => 'reader@example.com']);

    mailerLiteHook(['event' => 'subscriber.bounced', 'email' => 'Reader@Example.com'])->assertOk();
    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Bounced);

    mailerLiteHook(['events' => [['type' => 'subscriber.spam_reported', 'subscriber' => ['email' => 'reader@example.com']]]])->assertOk();
    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Complained);

    // The provider itself reported it: nothing is sent back to it.
    Http::assertNothingSent();
});

test('a new sign-up from a bounced address asks for confirmation again', function () {
    $subscriber = NewsletterSubscriber::factory()->create([
        'email' => 'reader@example.com',
        'status' => NewsletterStatus::Bounced,
    ]);

    $this->from('/')->post(route('newsletter.store'), [
        'newsletter_email' => 'reader@example.com',
        'newsletter_consent' => true,
    ])->assertSessionHasNoErrors();

    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Pending);
    Notification::assertSentTo($subscriber, ConfirmSubscription::class);
});

test('fan-out skips bounced and complained readers', function () {
    $translation = ArticleTranslation::factory()->published()->for(Article::factory())
        ->create(['locale' => 'en', 'slug' => 'news']);
    $active = NewsletterSubscriber::factory()->active()->create(['locale' => 'en']);
    $bounced = NewsletterSubscriber::factory()->create(['locale' => 'en', 'status' => NewsletterStatus::Bounced]);
    $complained = NewsletterSubscriber::factory()->create(['locale' => 'en', 'status' => NewsletterStatus::Complained]);

    app()->call([new FanOutArticleNewsletter($translation->id), 'handle']);

    Notification::assertSentTo($active, NewArticle::class);
    Notification::assertNothingSentTo($bounced);
    Notification::assertNothingSentTo($complained);
});
