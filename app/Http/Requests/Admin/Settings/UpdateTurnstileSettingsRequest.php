<?php

namespace App\Http\Requests\Admin\Settings;

use App\Models\SiteSetting;
use App\Models\TurnstileSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cloudflare Turnstile keys from the System page. The secret key must be
 * given while none is stored.
 */
class UpdateTurnstileSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', SiteSetting::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'site_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
            'secret_key' => [
                'nullable',
                Rule::requiredIf(fn (): bool => $this->secretIsRequired()),
                'string',
                'min:8',
                'max:512',
                'regex:/^\S+$/',
            ],
        ];
    }

    public function siteKey(): string
    {
        return $this->string('site_key')->trim()->toString();
    }

    public function secretKey(): ?string
    {
        $value = $this->string('secret_key')->trim()->toString();

        return $value === '' ? null : $value;
    }

    private function secretIsRequired(): bool
    {
        return blank(TurnstileSetting::query()->find(TurnstileSetting::SINGLETON_ID)?->secret_key);
    }
}
