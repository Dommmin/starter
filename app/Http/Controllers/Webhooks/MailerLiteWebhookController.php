<?php

namespace App\Http\Controllers\Webhooks;

use App\Actions\Newsletter\Unsubscribe;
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
    private const array LEAVING = ['subscriber.unsubscribed', 'subscriber.bounced', 'subscriber.spam_reported'];

    public function __invoke(Request $request, Unsubscribe $unsubscribe): JsonResponse
    {
        $secret = (string) NewsletterSetting::current()->mailerlite_webhook_secret;

        abort_unless(
            $secret !== '' && hash_equals(hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('Signature')),
            401,
        );

        $payload = $request->json()->all();

        foreach (is_array($payload['events'] ?? null) ? $payload['events'] : [$payload] as $event) {
            if (! is_array($event) || ! in_array($event['type'] ?? $event['event'] ?? null, self::LEAVING, true)) {
                continue;
            }

            $email = $event['subscriber']['email'] ?? $event['email'] ?? null;

            if (! is_string($email)) {
                continue;
            }

            $subscriber = NewsletterSubscriber::query()->where('email', Str::lower(trim($email)))->first();

            if ($subscriber !== null) {
                $unsubscribe->handle($subscriber, sync: false);
            }
        }

        return response()->json(['message' => 'ok']);
    }
}
