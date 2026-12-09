<?php

namespace App\Http\Requests\Concerns;

use App\Services\Turnstile\TurnstileVerifier;
use Illuminate\Validation\Rule;

/**
 * Cloudflare Turnstile for a public form request. While Turnstile is off
 * the field is optional and ignored. While it is on, a missing token is a
 * validation error shown at the form (a visitor whose script was blocked can
 * react); a token Cloudflare rejects is reported by {@see self::turnstilePassed()}
 * and handled like the other spam signals. Merge {@see self::turnstileRules()}
 * into `rules()`.
 */
trait ChecksTurnstile
{
    private ?bool $turnstileResult = null;

    /**
     * @return array<string, list<mixed>>
     */
    protected function turnstileRules(): array
    {
        return [
            'turnstile_token' => [
                'nullable',
                Rule::requiredIf(fn (): bool => app(TurnstileVerifier::class)->isEnabled()),
                'string',
                'max:2048',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function turnstileMessages(): array
    {
        return ['turnstile_token.required' => __('common.turnstile.required')];
    }

    /**
     * Call only after validation passed. Verified once per request.
     */
    public function turnstilePassed(): bool
    {
        $token = $this->input('turnstile_token');

        return $this->turnstileResult ??= app(TurnstileVerifier::class)->passes(
            is_string($token) ? $token : null,
            $this->ip(),
        );
    }
}
