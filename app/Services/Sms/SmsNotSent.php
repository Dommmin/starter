<?php

namespace App\Services\Sms;

use RuntimeException;

/**
 * A text message did not leave. The message carries only the provider's
 * error code, never the token, the number or the text.
 */
class SmsNotSent extends RuntimeException
{
    public static function withoutToken(): self
    {
        return new self('No SMSAPI token is set.');
    }

    public static function rejected(mixed $error, int $status): self
    {
        $code = is_scalar($error) ? (string) $error : 'unknown';

        return new self("SMSAPI rejected the message (error {$code}, HTTP {$status}).", is_numeric($error) ? (int) $error : 0);
    }
}
