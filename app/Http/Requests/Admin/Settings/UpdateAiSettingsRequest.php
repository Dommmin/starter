<?php

namespace App\Http\Requests\Admin\Settings;

use App\Enums\AiProvider;
use App\Models\AiProviderCredential;
use App\Models\AiSetting;
use App\Models\SiteSetting;
use App\Support\Assistant\AiEndpointUrl;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * AI provider settings from the AI page. A required key must be given when
 * none is stored for the provider, or when its address changes; a stored key
 * is never carried over to another provider or address.
 */
class UpdateAiSettingsRequest extends FormRequest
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
        $provider = AiProvider::tryFrom($this->string('provider')->toString());

        return [
            'provider' => ['required', Rule::enum(AiProvider::class)],
            'api_key' => [
                'nullable',
                Rule::requiredIf(fn (): bool => $this->keyIsRequired($provider)),
                'string',
                'min:8',
                'max:512',
                'regex:/^\S+$/',
            ],
            // The name ends up in request paths, so no spaces, `?`, `#` or `..`.
            'model' => [
                'nullable',
                Rule::requiredIf(fn (): bool => $this->modelIsRequired($provider)),
                'string',
                'max:191',
                'regex:/^(?!.*\.\.)[A-Za-z0-9~][A-Za-z0-9._:@\/+~-]*$/',
            ],
            'url' => $provider?->usesUrl() === true
                ? ['required', 'string', 'max:2048', function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! app(AiEndpointUrl::class)->isAllowed($value)) {
                        $fail('admin.ai.urlNotAllowed')->translate();
                    }
                }]
                : ['nullable'],
            'region' => $provider?->usesRegion() === true
                ? ['required', 'string', 'max:32', 'regex:/^[a-z]{2}(-[a-z]+)+-\d$/']
                : ['nullable'],
        ];
    }

    public function provider(): AiProvider
    {
        return $this->enum('provider', AiProvider::class) ?? AiProvider::Anthropic;
    }

    public function apiKey(): ?string
    {
        return $this->optional('api_key');
    }

    public function modelName(): ?string
    {
        return $this->optional('model');
    }

    public function url(): ?string
    {
        return $this->provider()->usesUrl() ? $this->optional('url') : null;
    }

    public function region(): ?string
    {
        return $this->provider()->usesRegion() ? $this->optional('region') : null;
    }

    private function optional(string $field): ?string
    {
        $value = $this->string($field)->trim()->toString();

        return $value === '' ? null : $value;
    }

    /**
     * The model is picked from a list that needs saved settings, so a provider
     * that is not active yet may be stored without it. Azure has no list: its
     * name is typed at once.
     */
    private function modelIsRequired(?AiProvider $provider): bool
    {
        if ($provider === null || ! $provider->requiresModel()) {
            return false;
        }

        if ($provider === AiProvider::Azure) {
            return true;
        }

        if (AiSetting::query()->find(AiSetting::SINGLETON_ID)?->provider === $provider) {
            return true;
        }

        $saved = AiProviderCredential::byProvider()[$provider->value] ?? null;

        return $saved !== null && $saved->url === $this->optional('url');
    }

    private function keyIsRequired(?AiProvider $provider): bool
    {
        if ($provider === null || ! $provider->requiresKey()) {
            return false;
        }

        $saved = AiProviderCredential::byProvider()[$provider->value] ?? null;

        return $saved === null
            || blank($saved->api_key)
            || ($provider->usesUrl() && $saved->url !== $this->optional('url'));
    }
}
