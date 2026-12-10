<?php

namespace App\Http\Requests\Admin\Settings;

use App\Models\SiteSetting;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Contact address sent to the push services with every notification (VAPID
 * subject).
 */
class UpdatePushSettingsRequest extends FormRequest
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
            'contact_email' => ['required', 'string', 'email:rfc', 'max:255'],
        ];
    }
}
