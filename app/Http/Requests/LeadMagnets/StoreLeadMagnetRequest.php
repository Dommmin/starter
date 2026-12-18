<?php

namespace App\Http\Requests\LeadMagnets;

use App\Http\Requests\Concerns\ChecksTurnstile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeadMagnetRequest extends FormRequest
{
    use ChecksTurnstile;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * `website` is the honeypot: people never see the field. Only a
     * switched-on material can be asked for.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'magnet' => ['required', 'string', 'max:120', Rule::exists('lead_magnets', 'slug')->where('enabled', true)],
            'newsletter_email' => ['required', 'string', 'email:rfc', 'max:254'],
            'newsletter_consent' => ['accepted'],
            'website' => ['nullable', 'string', 'max:200'],
            'source' => ['required', 'string', Rule::in(['article', 'page'])],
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
