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

    /**
     * Field names as the panel shows them.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'delivery' => __('admin.newsletter.delivery'),
            'ses_region' => __('admin.newsletter.sesRegion'),
            'ses_smtp_username' => __('admin.newsletter.sesUsername'),
            'ses_smtp_password' => __('admin.newsletter.sesPassword'),
            'ses_configuration_set' => __('admin.newsletter.sesConfigurationSet'),
            'ses_sns_topic_arn' => __('admin.newsletter.sesSnsTopicArn'),
            'ses_rate_per_second' => __('admin.newsletter.sesRatePerSecond'),
            'from_name' => __('admin.newsletter.fromName'),
            'from_address' => __('admin.newsletter.fromAddress'),
        ];
    }
}
