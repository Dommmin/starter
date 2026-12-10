<?php

namespace App\Http\Requests\Settings;

use App\Rules\PushEndpoint;
use Illuminate\Foundation\Http\FormRequest;
use NotificationChannels\WebPush\PushSubscription;

/**
 * A browser's push subscription for the signed-in account.
 */
class StorePushSubscriptionRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'endpoint' => ['bail', 'required', 'string', 'max:'.PushSubscription::ENDPOINT_MAX_LENGTH, new PushEndpoint],
            'public_key' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9+\/_=-]+$/'],
            'auth_token' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9+\/_=-]+$/'],
        ];
    }
}
