<?php

use App\Actions\Newsletter\SendArticleNewsletter;
use App\Enums\NewsletterStatus;
use App\Jobs\FanOutArticleNewsletter;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\NewsletterSetting;
use App\Models\NewsletterSubscriber;
use App\Notifications\Newsletter\NewArticle;
use App\Services\Newsletter\NewsletterLinks;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    config(['modules.newsletter' => true, 'newsletter.mailerlite.api_key' => null]);
    Http::preventStrayRequests();

    $this->translation = ArticleTranslation::factory()->published()
        ->for(Article::factory())->create(['locale' => 'en', 'slug' => 'news']);
});

function webhook(array $payload, ?string $secret = 'hook-secret'): TestResponse
{
    $body = json_encode($payload);

    return test()->call('POST', '/webhooks/mailerlite', server: [
        'CONTENT_TYPE' => 'application/json',
        ...($secret === null ? [] : ['HTTP_SIGNATURE' => hash_hmac('sha256', $body, $secret)]),
    ], content: $body);
}

test('a broadcast reaches active readers of that language once', function () {
    Notification::fake();
    $reader = NewsletterSubscriber::factory()->active()->create(['locale' => 'en']);
    NewsletterSubscriber::factory()->create(['locale' => 'en']);
    NewsletterSubscriber::factory()->active()->create(['locale' => 'pl']);

    app(SendArticleNewsletter::class)->handle($this->translation);

    Notification::assertSentTo($reader, NewArticle::class);
    Notification::assertCount(1);
    expect($this->translation->refresh()->newsletter_sent_at)->not->toBeNull();

    expect(fn () => app(SendArticleNewsletter::class)->handle($this->translation))
        ->toThrow(ValidationException::class);
    Notification::assertCount(1);
});

test('a long list is mailed in batches, each reader once', function () {
    Notification::fake();
    Queue::fake();
    NewsletterSubscriber::factory()->active()->count(FanOutArticleNewsletter::BATCH + 1)->create(['locale' => 'en']);

    app()->call([new FanOutArticleNewsletter($this->translation->id), 'handle']);

    Notification::assertCount(FanOutArticleNewsletter::BATCH);
    Queue::assertPushed(FanOutArticleNewsletter::class, 1);
    $next = Queue::pushed(FanOutArticleNewsletter::class)->first();

    app()->call([$next, 'handle']);

    Notification::assertCount(FanOutArticleNewsletter::BATCH + 1);
    Queue::assertPushed(FanOutArticleNewsletter::class, 1);
});

test('an unpublished article is not sent', function () {
    Notification::fake();
    NewsletterSubscriber::factory()->active()->create();
    $this->translation->update(['status' => 'draft', 'published_at' => null]);

    expect(fn () => app(SendArticleNewsletter::class)->handle($this->translation))
        ->toThrow(ValidationException::class);
    Notification::assertNothingSent();
});

test('a queued mail is dropped for a reader who left or an article taken down', function () {
    $reader = NewsletterSubscriber::factory()->active()->create();
    $mail = new NewArticle($this->translation, 'https://example.test/articles/news', 'https://example.test/u');

    expect($mail->shouldSend($reader, 'mail'))->toBeTrue();

    $reader->update(['status' => NewsletterStatus::Unsubscribed]);
    expect($mail->shouldSend($reader, 'mail'))->toBeFalse();

    $reader->update(['status' => NewsletterStatus::Active]);
    $this->translation->update(['status' => 'draft', 'published_at' => null]);
    expect($mail->shouldSend($reader, 'mail'))->toBeFalse();
});

test('confirming and leaving are copied to MailerLite when a key is set', function () {
    Notification::fake();
    NewsletterSetting::factory()->create(['mailerlite_api_key' => 'panel-key-123', 'mailerlite_group_id' => '77']);
    Http::fake(['connect.mailerlite.com/*' => Http::response(['data' => []], 200)]);
    $subscriber = NewsletterSubscriber::factory()->create(['email' => 'reader@example.com']);

    $this->post(app(NewsletterLinks::class)->confirm($subscriber));
    $this->post(app(NewsletterLinks::class)->unsubscribe($subscriber));

    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer panel-key-123')
        && $request['status'] === 'active' && $request['groups'] === ['77'] && $request['resubscribe'] === true);
    Http::assertSent(fn ($request) => $request['status'] === 'unsubscribed');
});

test('a signed webhook unsubscribes, an unsigned one changes nothing', function (array $payload, NewsletterStatus $status) {
    NewsletterSetting::factory()->create(['mailerlite_webhook_secret' => 'hook-secret']);
    $subscriber = NewsletterSubscriber::factory()->active()->create(['email' => 'reader@example.com']);

    webhook($payload, null)->assertUnauthorized();
    webhook($payload, 'wrong')->assertUnauthorized();
    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Active);

    webhook($payload)->assertOk();
    expect($subscriber->refresh()->status)->toBe($status);
})->with([
    'single' => [['event' => 'subscriber.unsubscribed', 'email' => 'Reader@Example.com'], NewsletterStatus::Unsubscribed],
    'batch' => [['events' => [['type' => 'subscriber.bounced', 'subscriber' => ['email' => 'reader@example.com']]]], NewsletterStatus::Bounced],
]);
