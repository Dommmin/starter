<?php

namespace App\Http\Requests\Admin\Newsletter;

use App\Enums\MediaStatus;
use App\Enums\NewsletterDelivery;
use App\Enums\SesRegion;
use App\Models\NewsletterSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'delivery' => ['required', Rule::enum(NewsletterDelivery::class)],
            'ses_region' => ['nullable', Rule::enum(SesRegion::class), 'required_if:delivery,ses'],
            'ses_smtp_username' => ['nullable', 'string', 'min:8', 'max:255', 'regex:/^\S+$/'],
            'ses_smtp_password' => ['nullable', 'string', 'min:8', 'max:255', 'regex:/^\S+$/'],
            'ses_configuration_set' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{1,64}$/'],
            'ses_sns_topic_arn' => ['nullable', 'string', 'regex:/^arn:aws:sns:[a-z0-9-]+:\d{12}:[A-Za-z0-9_-]{1,256}$/'],
            'ses_rate_per_second' => ['nullable', 'integer', 'between:1,50'],
            'from_name' => ['nullable', 'string', 'max:100'],
            'from_address' => ['nullable', 'email:rfc', 'max:254'],
        ];
    }

    /**
     * SES needs a login and a password, unless one is already stored.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('delivery') !== NewsletterDelivery::Ses->value) {
                return;
            }

            $setting = NewsletterSetting::current();

            foreach (['ses_smtp_username', 'ses_smtp_password'] as $field) {
                if (blank($this->input($field)) && blank($setting->{$field})) {
                    $validator->errors()->add($field, __('validation.required', ['attribute' => $validator->getDisplayableAttribute($field)]));
                }
            }
        }];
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

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['ses_region.required_if' => __('validation.required')];
    }
}
