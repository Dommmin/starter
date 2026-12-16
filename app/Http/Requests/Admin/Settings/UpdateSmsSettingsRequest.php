<?php

namespace App\Http\Requests\Admin\Settings;

use App\Models\SiteSetting;
use App\Models\SmsSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * SMSAPI access from the System page. The token must be given while none is
 * stored.
 */
class UpdateSmsSettingsRequest extends FormRequest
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
            'api_token' => [
                'nullable',
                Rule::requiredIf(fn (): bool => $this->tokenIsRequired()),
                'string',
                'min:8',
                'max:512',
                'regex:/^\S+$/',
            ],
            // SMSAPI sender names: up to 11 characters.
            'sender_name' => ['nullable', 'string', 'max:11', 'regex:/^[A-Za-z0-9 ._-]+$/'],
        ];
    }

    public function apiToken(): ?string
    {
        $value = $this->string('api_token')->trim()->toString();

        return $value === '' ? null : $value;
    }

    public function senderName(): ?string
    {
        $value = $this->string('sender_name')->trim()->toString();

        return $value === '' ? null : $value;
    }

    private function tokenIsRequired(): bool
    {
        return blank(SmsSetting::query()->find(SmsSetting::SINGLETON_ID)?->api_token);
    }
}
