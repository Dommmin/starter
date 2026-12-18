<?php

namespace App\Http\Controllers\Webhooks;

use App\Actions\Newsletter\MarkUndeliverable;
use App\Actions\Newsletter\Unsubscribe;
use App\Enums\NewsletterStatus;
use App\Http\Controllers\Controller;
use App\Models\NewsletterSetting;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * MailerLite reports readers who left, bounced or complained. The `Signature`
 * header is the HMAC-SHA256 of the raw body with the webhook secret.
 */
class MailerLiteWebhookController extends Controller
{
    private const array UNDELIVERABLE = [
        'subscriber.bounced' => NewsletterStatus::Bounced,
        'subscriber.spam_reported' => NewsletterStatus::Complained,
    ];

    private const array LEAVING = ['subscriber.unsubscribed', 'subscriber.bounced', 'subscriber.spam_reported'];

    public function __invoke(Request $request, Unsubscribe $unsubscribe, MarkUndeliverable $undeliverable): JsonResponse
    {
        $secret = (string) NewsletterSetting::current()->mailerlite_webhook_secret;

        abort_unless(
            $secret !== '' && hash_equals(hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('Signature')),
            401,
        );

        $payload = $request->json()->all();

        foreach (is_array($payload['events'] ?? null) ? $payload['events'] : [$payload] as $event) {
            $type = is_array($event) ? ($event['type'] ?? $event['event'] ?? null) : null;

            if (! is_string($type) || ! in_array($type, self::LEAVING, true)) {
                continue;
            }

            $email = $event['subscriber']['email'] ?? $event['email'] ?? null;

            if (! is_string($email)) {
                continue;
            }

            $subscriber = NewsletterSubscriber::query()->where('email', Str::lower(trim($email)))->first();

            if ($subscriber === null) {
                continue;
            }

            $status = self::UNDELIVERABLE[$type] ?? null;

            // The provider reported it: nothing is sent back to it.
            $status === null
                ? $unsubscribe->handle($subscriber, sync: false)
                : $undeliverable->handle($subscriber, $status, sync: false);
        }

        return response()->json(['message' => 'ok']);
    }
}
