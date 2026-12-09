<?php

namespace App\Http\Requests\Admin\Settings;

use App\Models\SearchConsoleSetting;
use App\Models\SiteSetting;
use App\Support\Seo\ServiceAccountKey;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Property address and, when given, the service account key file. The key is
 * required until one is stored.
 */
class UpdateSearchConsoleSettingsRequest extends FormRequest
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
            // The two ways Search Console names a property.
            'site_url' => ['required', 'string', 'max:255', 'regex:/^(sc-domain:[a-z0-9.-]+|https?:\/\/[^\s?#]+\/)$/'],
            'service_account' => [
                'nullable',
                Rule::requiredIf(fn (): bool => ! SearchConsoleSetting::query()->exists()),
                'string',
                'max:8192',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ServiceAccountKey::fromJson($value) === null) {
                        $fail('admin.searchStats.invalidKey')->translate();
                    }
                },
            ],
        ];
    }

    public function siteUrl(): string
    {
        return $this->string('site_url')->trim()->toString();
    }

    public function key(): ?ServiceAccountKey
    {
        $json = $this->string('service_account')->toString();

        return $json === '' ? null : ServiceAccountKey::fromJson($json);
    }
}
