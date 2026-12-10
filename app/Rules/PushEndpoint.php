<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An https URL on a known browser push service (config webpush.allowed_hosts).
 * The server later sends a request there, so anything else is refused.
 */
class PushEndpoint implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $parts = is_string($value) ? parse_url($value) : false;
        $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';

        $allowed = is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['user'])
            && ! isset($parts['port'])
            // The column is ASCII; browsers send encoded URLs only.
            && preg_match('/^[\x21-\x7E]+$/', (string) $value) === 1
            && ! str_contains((string) $value, '\\')
            && collect((array) config('webpush.allowed_hosts'))->contains(
                fn (string $pattern): bool => str_starts_with($pattern, '.')
                    ? str_ends_with($host, $pattern)
                    : $host === $pattern,
            );

        if (! $allowed) {
            $fail(__('settings.push.unsupported'));
        }
    }
}
