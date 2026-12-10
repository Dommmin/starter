<?php

namespace App\Http\Requests\Settings;

use App\Models\User;
use App\Rules\PushEndpoint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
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

    /**
     * An endpoint registered by another account moves to this one only when
     * both keys match too, which proves it is the same browser (a shared
     * computer). Knowing the address alone is not enough to take it over.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $existing = PushSubscription::findByEndpoint($this->string('endpoint')->toString());
            /** @var User $user */
            $user = $this->user();

            if ($existing === null || $user->ownsPushSubscription($existing)) {
                return;
            }

            if (! hash_equals((string) $existing->public_key, $this->string('public_key')->toString())
                || ! hash_equals((string) $existing->auth_token, $this->string('auth_token')->toString())) {
                $validator->errors()->add('endpoint', __('settings.push.failed'));
            }
        }];
    }
}
