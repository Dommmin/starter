<?php

use App\Enums\NewsletterStatus;
use App\Models\NewsletterSetting;
use App\Models\NewsletterSubscriber;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    config(['modules.newsletter' => true, 'newsletter.mailerlite.api_key' => null]);
    Http::preventStrayRequests();

    $this->topicArn = 'arn:aws:sns:eu-central-1:123456789012:newsletter';
    $this->certUrl = 'https://sns.eu-central-1.amazonaws.com/SimpleNotificationService-test.pem';

    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $csr = openssl_csr_new(['commonName' => 'sns.eu-central-1.amazonaws.com'], $key, ['digest_alg' => 'sha256']);
    $certificate = openssl_csr_sign($csr, null, $key, 365, ['digest_alg' => 'sha256']);
    openssl_x509_export($certificate, $certificatePem);

    $this->key = $key;
    Http::fake(['sns.eu-central-1.amazonaws.com/*' => Http::response($certificatePem, 200)]);
});

/**
 * Signs the payload the way SNS does: the canonical string of the keys that
 * belong to the message type, then the signature of the private key.
 */
function signSns(array $payload): array
{
    $keys = $payload['Type'] === 'Notification'
        ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type']
        : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];

    $string = '';

    foreach ($keys as $key) {
        if (isset($payload[$key])) {
            $string .= $key."\n".$payload[$key]."\n";
        }
    }

    openssl_sign($string, $signature, test()->key, $payload['SignatureVersion'] === '2' ? OPENSSL_ALGO_SHA256 : OPENSSL_ALGO_SHA1);

    return [...$payload, 'Signature' => base64_encode($signature)];
}

function snsNotification(array $message, array $overrides = []): array
{
    return signSns([
        'Type' => 'Notification',
        'MessageId' => 'message-id-1',
        'TopicArn' => test()->topicArn,
        'Message' => json_encode($message),
        'Timestamp' => '2026-12-18T12:00:00.000Z',
        'SignatureVersion' => '1',
        'SigningCertURL' => test()->certUrl,
        ...$overrides,
    ]);
}

function sesHook(array $payload): TestResponse
{
    return test()->call('POST', route('webhooks.ses'), server: [
        'CONTENT_TYPE' => 'text/plain; charset=UTF-8',
    ], content: json_encode($payload));
}

test('a permanent bounce blocks every known recipient', function () {
    NewsletterSetting::factory()->ses()->create(['ses_sns_topic_arn' => $this->topicArn]);
    $first = NewsletterSubscriber::factory()->active()->create(['email' => 'first@example.com']);
    $second = NewsletterSubscriber::factory()->active()->create(['email' => 'second@example.com']);

    sesHook(snsNotification([
        'notificationType' => 'Bounce',
        'bounce' => [
            'bounceType' => 'Permanent',
            'bouncedRecipients' => [
                ['emailAddress' => ' First@Example.com '],
                ['emailAddress' => 'second@example.com'],
                ['emailAddress' => 'unknown@example.com'],
            ],
        ],
    ]))->assertOk()->assertJson(['message' => 'ok']);

    expect($first->refresh()->status)->toBe(NewsletterStatus::Bounced)
        ->and($second->refresh()->status)->toBe(NewsletterStatus::Bounced)
        ->and(NewsletterSubscriber::query()->count())->toBe(2);
});

test('a complaint marks the reader', function () {
    NewsletterSetting::factory()->ses()->create(['ses_sns_topic_arn' => $this->topicArn]);
    $subscriber = NewsletterSubscriber::factory()->active()->create(['email' => 'reader@example.com']);

    sesHook(snsNotification([
        'notificationType' => 'Complaint',
        'complaint' => ['complainedRecipients' => [['emailAddress' => 'reader@example.com']]],
    ]))->assertOk();

    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Complained);
});

test('a transient bounce changes nothing', function () {
    NewsletterSetting::factory()->ses()->create(['ses_sns_topic_arn' => $this->topicArn]);
    $subscriber = NewsletterSubscriber::factory()->active()->create(['email' => 'reader@example.com']);

    sesHook(snsNotification([
        'notificationType' => 'Bounce',
        'bounce' => [
            'bounceType' => 'Transient',
            'bouncedRecipients' => [['emailAddress' => 'reader@example.com']],
        ],
    ]))->assertOk();

    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Active);
});

test('signature version 2 is accepted', function () {
    NewsletterSetting::factory()->ses()->create(['ses_sns_topic_arn' => $this->topicArn]);
    $subscriber = NewsletterSubscriber::factory()->active()->create(['email' => 'reader@example.com']);

    sesHook(snsNotification([
        'eventType' => 'Complaint',
        'complaint' => ['complainedRecipients' => [['emailAddress' => 'reader@example.com']]],
    ], ['SignatureVersion' => '2']))->assertOk();

    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Complained);
});

test('a wrong topic, a foreign certificate host or a bad signature change nothing', function (array $overrides, bool $tampered) {
    NewsletterSetting::factory()->ses()->create(['ses_sns_topic_arn' => $this->topicArn]);
    $subscriber = NewsletterSubscriber::factory()->active()->create(['email' => 'reader@example.com']);

    $payload = snsNotification([
        'notificationType' => 'Bounce',
        'bounce' => [
            'bounceType' => 'Permanent',
            'bouncedRecipients' => [['emailAddress' => 'reader@example.com']],
        ],
    ], $overrides);

    if ($tampered) {
        $payload['Signature'] = base64_encode(strrev(base64_decode($payload['Signature'])));
    }

    sesHook($payload)->assertForbidden();

    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Active);
    Http::assertNotSent(fn ($request): bool => ! str_contains($request->url(), 'sns.eu-central-1.amazonaws.com'));
})->with([
    'wrong topic' => [['TopicArn' => 'arn:aws:sns:eu-central-1:123456789012:other'], false],
    'foreign certificate host' => [['SigningCertURL' => 'https://sns.evil.example.com/cert.pem'], false],
    'certificate outside a .pem path' => [['SigningCertURL' => 'https://sns.eu-central-1.amazonaws.com/cert.txt'], false],
    'bad signature' => [[], true],
]);

test('the subscription is confirmed only on an AWS address', function () {
    NewsletterSetting::factory()->ses()->create(['ses_sns_topic_arn' => $this->topicArn]);

    $confirmation = fn (string $url): array => signSns([
        'Type' => 'SubscriptionConfirmation',
        'MessageId' => 'message-id-2',
        'TopicArn' => $this->topicArn,
        'Message' => 'You have chosen to subscribe.',
        'SubscribeURL' => $url,
        'Token' => 'token-1',
        'Timestamp' => '2026-12-18T12:00:00.000Z',
        'SignatureVersion' => '1',
        'SigningCertURL' => $this->certUrl,
    ]);

    sesHook($confirmation('https://evil.example/confirm'))->assertOk();
    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'evil.example'));

    sesHook($confirmation('https://sns.eu-central-1.amazonaws.com/?Action=ConfirmSubscription'))->assertOk();
    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'Action=ConfirmSubscription'));
});

test('without a topic in the settings the webhook is off', function () {
    $subscriber = NewsletterSubscriber::factory()->active()->create(['email' => 'reader@example.com']);

    sesHook(snsNotification([
        'notificationType' => 'Bounce',
        'bounce' => [
            'bounceType' => 'Permanent',
            'bouncedRecipients' => [['emailAddress' => 'reader@example.com']],
        ],
    ]))->assertNotFound();

    expect($subscriber->refresh()->status)->toBe(NewsletterStatus::Active);
});
