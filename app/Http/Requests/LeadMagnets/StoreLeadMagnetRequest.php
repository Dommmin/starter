<?php

namespace App\Http\Requests\LeadMagnets;

use App\Http\Requests\Concerns\ChecksTurnstile;
use App\Models\LeadMagnet;
use Closure;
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
     * material that can be delivered can be asked for.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'magnet' => ['required', 'string', 'max:120', function (string $attribute, mixed $value, Closure $fail): void {
                if (! LeadMagnet::query()->offered()->where('slug', $value)->exists()) {
                    $fail(__('validation.exists'));
                }
            }],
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
