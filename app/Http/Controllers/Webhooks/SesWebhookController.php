<?php

namespace App\Http\Controllers\Webhooks;

use App\Actions\Newsletter\RecordSesFeedback;
use App\Http\Controllers\Controller;
use App\Models\NewsletterSetting;
use App\Services\Newsletter\SnsMessageVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Bounces and complaints of Amazon SES, delivered by SNS. SNS posts the body
 * as text/plain, so the raw content is parsed here. The signature of the AWS
 * certificate replaces the CSRF token.
 */
class SesWebhookController extends Controller
{
    public function __invoke(Request $request, RecordSesFeedback $feedback): JsonResponse
    {
        $topicArn = (string) NewsletterSetting::current()->ses_sns_topic_arn;

        abort_if($topicArn === '', 404);

        $payload = json_decode($request->getContent(), true);

        abort_unless(is_array($payload) && SnsMessageVerifier::verify($payload, $topicArn), 403);

        $type = $payload['Type'] ?? null;

        if ($type === 'SubscriptionConfirmation') {
            $url = $payload['SubscribeURL'] ?? null;

            if (is_string($url) && SnsMessageVerifier::isAwsUrl($url)) {
                Http::timeout(10)->get($url);
            }
        }

        if ($type === 'Notification') {
            $message = json_decode((string) ($payload['Message'] ?? ''), true);

            if (is_array($message)) {
                $feedback->handle($message);
            }
        }

        return response()->json(['message' => 'ok']);
    }
}
