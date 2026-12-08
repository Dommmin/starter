<?php

namespace App\Http\Requests\Admin\Newsletter;

use App\Enums\MediaStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateNewsletterSettingsRequest extends FormRequest
{
    /** The route checks the policy. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * An empty secret field keeps the stored value.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'mailerlite_api_key' => ['nullable', 'string', 'min:8', 'max:2048', 'regex:/^\S+$/'],
            'mailerlite_webhook_secret' => ['nullable', 'string', 'min:8', 'max:255', 'regex:/^\S+$/'],
            'mailerlite_group_id' => ['nullable', 'string', 'max:100', 'regex:/^[0-9A-Za-z_-]+$/'],
            'lead_magnet_media_id' => ['nullable', 'integer', Rule::exists('media_assets', 'id')->where('status', MediaStatus::Clean->value)],
        ];
    }
}
