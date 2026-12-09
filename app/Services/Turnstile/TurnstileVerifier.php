<?php

namespace App\Services\Turnstile;

use App\Models\TurnstileSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;
use Throwable;

/**
 * Cloudflare Turnstile of the public forms (optional, keys from the panel).
 * Off until both keys are stored. Verification fails open: when Cloudflare
 * cannot answer, or rejects our own configuration, the submission is not
 * blocked and the other protections (honeypot, timing, rate limits) still
 * apply; the event is logged without the token or the secret. Only a
 * definite "not a human" answer from Cloudflare is a failure.
 */
class TurnstileVerifier
{
    /** Origin of the widget script, its challenge frame and its requests (CSP). */
    public const string ORIGIN = 'https://challenges.cloudflare.com';

    public const string VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Cached public site key ('' while off); the secret is never cached. */
    public const string CACHE_KEY = 'turnstile:site_key:v1';

    /**
     * Errors that mean our configuration or Cloudflare is at fault, never the
     * visitor. Codes a visitor can provoke with a forged token (`bad-request`,
     * `missing-input-response`, `invalid-input-response`, `timeout-or-duplicate`)
     * stay failures, or a bot could bypass the check by sending garbage.
     */
    private const array OUR_FAULT = ['missing-input-secret', 'invalid-input-secret', 'internal-error'];

    public function isEnabled(): bool
    {
        return $this->siteKey() !== null;
    }

    /**
     * Public site key for the widget; null while Turnstile is off.
     */
    public function siteKey(): ?string
    {
        try {
            $key = Cache::rememberForever(self::CACHE_KEY, function (): string {
                $setting = TurnstileSetting::query()->find(TurnstileSetting::SINGLETON_ID);

                return $setting?->isEnabled() === true ? (string) $setting->site_key : '';
            });
        } catch (Throwable $exception) {
            // Error pages share this too: an unavailable database or cache must not break them.
            report($exception);

            return null;
        }

        return $key !== '' ? $key : null;
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Whether the submission may proceed: Turnstile is off, Cloudflare
     * confirmed the token, or the check could not be made (fail open).
     */
    public function passes(#[SensitiveParameter] ?string $token, ?string $ip): bool
    {
        if (! $this->isEnabled()) {
            return true;
        }

        if ($token === null || $token === '') {
            return false;
        }

        $secret = TurnstileSetting::query()->find(TurnstileSetting::SINGLETON_ID)?->secret_key;

        if (! is_string($secret) || $secret === '') {
            return true;
        }

        try {
            $response = Http::asForm()
                ->timeout(5)
                ->post(self::VERIFY_URL, array_filter([
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => $ip,
                ]));
        } catch (ConnectionException) {
            Log::warning('Turnstile verification unavailable, letting the submission through.', ['reason' => 'connection']);

            return true;
        }

        if (! $response->successful()) {
            Log::warning('Turnstile verification unavailable, letting the submission through.', ['status' => $response->status()]);

            return true;
        }

        $body = $response->json();

        if (! is_array($body) || ! array_key_exists('success', $body)) {
            Log::warning('Turnstile verification returned an unexpected answer, letting the submission through.');

            return true;
        }

        if ($body['success'] === true) {
            return true;
        }

        $codes = is_array($body['error-codes'] ?? null) ? $body['error-codes'] : [];

        if (array_intersect(self::OUR_FAULT, $codes) !== []) {
            Log::error('Turnstile rejected the configured secret key, letting the submission through.', ['codes' => $codes]);

            return true;
        }

        return false;
    }
}
