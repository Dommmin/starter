<?php

namespace App\Http\Requests\Newsletter;

use App\Http\Requests\Concerns\ChecksTurnstile;
use Illuminate\Foundation\Http\FormRequest;

class StoreNewsletterSubscriptionRequest extends FormRequest
{
    use ChecksTurnstile;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * `website` is the honeypot: people never see the field.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'newsletter_email' => ['required', 'string', 'email:rfc', 'max:254'],
            'newsletter_consent' => ['accepted'],
            'website' => ['nullable', 'string', 'max:200'],
            ...$this->turnstileRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->turnstileMessages();
    }
}
