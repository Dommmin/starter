<?php

namespace App\Rules;

use App\Services\Spam\Turnstile;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accept a Turnstile token only when Cloudflare confirms it for the
 * visitor's address. A verification that cannot be completed refuses the
 * token with its own message, so an outage is visible, not silent.
 */
class TurnstileToken implements ValidationRule
{
    public function __construct(private readonly Turnstile $turnstile) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $result = $this->turnstile->verify((string) $value, request()->ip());

        if ($result === 'unavailable') {
            $fail(__('public.spam.unavailable'));
        } elseif ($result === 'failed') {
            $fail(__('public.spam.failed'));
        }
    }
}
