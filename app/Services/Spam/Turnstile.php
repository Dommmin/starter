<?php

namespace App\Services\Spam;

use App\Rules\TurnstileToken;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Cloudflare Turnstile, an optional challenge on public forms. It is on only
 * while both `TURNSTILE_SITE_KEY` and `TURNSTILE_SECRET_KEY` are set; without
 * them every form relies on the honeypot, the fill time and the rate limit.
 * A token is single use and checked on the server; a failed or unreachable
 * verification refuses the submission.
 */
class Turnstile
{
    public const string ENDPOINT = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public const string FIELD = 'turnstile_token';

    public function enabled(): bool
    {
        return $this->siteKey() !== null && $this->secretKey() !== null;
    }

    public function siteKey(): ?string
    {
        return $this->configured('services.turnstile.site_key');
    }

    /**
     * Validation rules of the token field: empty while the challenge is off.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return $this->enabled()
            ? [self::FIELD => ['required', 'string', 'max:2048', new TurnstileToken($this)]]
            : [];
    }

    /**
     * @return 'passed'|'failed'|'unavailable'
     */
    public function verify(string $token, ?string $ip): string
    {
        try {
            $response = Http::asForm()->timeout(5)->post(self::ENDPOINT, array_filter([
                'secret' => $this->secretKey(),
                'response' => $token,
                'remoteip' => $ip,
            ]));
        } catch (ConnectionException) {
            return 'unavailable';
        }

        if ($response->serverError()) {
            return 'unavailable';
        }

        return $response->json('success') === true ? 'passed' : 'failed';
    }

    private function secretKey(): ?string
    {
        return $this->configured('services.turnstile.secret_key');
    }

    private function configured(string $key): ?string
    {
        $value = config($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
