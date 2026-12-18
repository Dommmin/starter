<?php

namespace App\Http\Requests\Admin\Newsletter;

use App\Enums\SesRegion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Values of the panel form for one test mail. The secrets may stay empty; the
 * controller fills them from the stored settings.
 */
class SendSesTestMailRequest extends FormRequest
{
    /** The route checks the policy. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'ses_region' => ['required', Rule::enum(SesRegion::class)],
            'ses_smtp_username' => ['nullable', 'string', 'min:8', 'max:255', 'regex:/^\S+$/'],
            'ses_smtp_password' => ['nullable', 'string', 'min:8', 'max:255', 'regex:/^\S+$/'],
            'from_name' => ['nullable', 'string', 'max:100'],
            'from_address' => ['nullable', 'email:rfc', 'max:254'],
        ];
    }
}
