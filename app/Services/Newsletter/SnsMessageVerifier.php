<?php

namespace App\Services\Newsletter;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The proof that a message really comes from Amazon SNS: the topic of the
 * panel settings, a certificate published by AWS and the signature of the
 * canonical string of the message. Nothing is fetched from an address outside
 * SNS.
 */
class SnsMessageVerifier
{
    /** Keys of the canonical string, in the order SNS signs them. */
    private const array SIGNED_KEYS = [
        'Notification' => ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'],
        'SubscriptionConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
        'UnsubscribeConfirmation' => ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'],
    ];

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function verify(array $payload, string $topicArn): bool
    {
        if (($payload['TopicArn'] ?? null) !== $topicArn) {
            return false;
        }

        $certUrl = $payload['SigningCertURL'] ?? null;

        if (! is_string($certUrl) || ! self::isAwsUrl($certUrl) || ! str_ends_with((string) parse_url($certUrl, PHP_URL_PATH), '.pem')) {
            return false;
        }

        $keys = self::SIGNED_KEYS[$payload['Type'] ?? ''] ?? null;

        if ($keys === null) {
            return false;
        }

        $string = '';

        foreach ($keys as $key) {
            $value = $payload[$key] ?? null;

            if ($value === null && $key === 'Subject') {
                continue;
            }

            if (! is_string($value)) {
                return false;
            }

            $string .= $key."\n".$value."\n";
        }

        $algorithm = match ((string) ($payload['SignatureVersion'] ?? '')) {
            '1' => OPENSSL_ALGO_SHA1,
            '2' => OPENSSL_ALGO_SHA256,
            default => null,
        };

        $signature = is_string($payload['Signature'] ?? null) ? base64_decode($payload['Signature'], true) : false;

        if ($algorithm === null || $signature === false) {
            return false;
        }

        $certificate = self::certificate($certUrl);

        return $certificate !== null && openssl_verify($string, $signature, $certificate, $algorithm) === 1;
    }

    public static function isAwsUrl(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && preg_match('/^sns\.[a-z0-9-]+\.amazonaws\.com$/', (string) ($parts['host'] ?? '')) === 1;
    }

    private static function certificate(string $url): ?string
    {
        try {
            return Cache::remember('sns-certificate:'.hash('sha256', $url), now()->addDay(), fn (): string => Http::timeout(10)
                ->get($url)
                ->throw()
                ->body());
        } catch (Throwable) {
            return null;
        }
    }
}
