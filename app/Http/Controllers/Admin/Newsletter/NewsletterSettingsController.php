<?php

namespace App\Http\Controllers\Admin\Newsletter;

use App\Actions\Newsletter\SendSesTestMail;
use App\Actions\Newsletter\UpdateNewsletterSettings;
use App\Enums\MediaStatus;
use App\Enums\SesRegion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Newsletter\SendSesTestMailRequest;
use App\Http\Requests\Admin\Newsletter\UpdateNewsletterSettingsRequest;
use App\Models\MediaAsset;
use App\Models\NewsletterSetting;
use App\Models\User;
use App\Support\Permissions\OfferedTargets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NewsletterSettingsController extends Controller
{
    private const int FILES_LISTED = 100;

    /** Secrets are reported as set or not set, never sent. */
    public function edit(Request $request): Response
    {
        $setting = NewsletterSetting::current();

        $files = OfferedTargets::media($request->user(), array_filter([$setting->lead_magnet_media_id]))->query()
            ->where('status', MediaStatus::Clean)
            ->whereNotIn('mime', MediaAsset::IMAGE_MIMES)
            ->latest('id')
            ->limit(self::FILES_LISTED)
            ->get(['id', 'original_name']);

        return Inertia::render('admin/newsletter/settings', [
            'hasApiKey' => filled($setting->mailerlite_api_key),
            'hasWebhookSecret' => filled($setting->mailerlite_webhook_secret),
            'groupId' => $setting->mailerlite_group_id,
            'leadMagnetId' => $setting->lead_magnet_media_id,
            'files' => $files->map(fn (MediaAsset $file): array => ['id' => $file->id, 'name' => $file->original_name])->all(),
            'webhookUrl' => route('webhooks.mailerlite'),
            'delivery' => $setting->delivery->value,
            'sesRegion' => $setting->ses_region,
            'hasSesUsername' => filled($setting->ses_smtp_username),
            'hasSesPassword' => filled($setting->ses_smtp_password),
            'sesConfigurationSet' => $setting->ses_configuration_set,
            'sesSnsTopicArn' => $setting->ses_sns_topic_arn,
            'sesRatePerSecond' => $setting->ses_rate_per_second,
            'fromName' => $setting->from_name,
            'fromAddress' => $setting->from_address,
            'defaultFrom' => config('mail.from.address'),
            'regions' => array_map(fn (SesRegion $region): string => $region->value, SesRegion::cases()),
            'sesWebhookUrl' => route('webhooks.ses'),
        ]);
    }

    public function update(UpdateNewsletterSettingsRequest $request, UpdateNewsletterSettings $update): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $update->handle($request->validated(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.newsletter.saved')]);

        return back();
    }

    /**
     * Send one mail with the values of the form; nothing is stored.
     */
    public function test(SendSesTestMailRequest $request, SendSesTestMail $send): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $setting = NewsletterSetting::current();
        $values = $request->validated();

        $username = (string) ($values['ses_smtp_username'] ?? '') ?: (string) $setting->ses_smtp_username;
        $password = (string) ($values['ses_smtp_password'] ?? '') ?: (string) $setting->ses_smtp_password;
        $from = [
            'address' => (string) ($values['from_address'] ?? '') ?: (string) config('mail.from.address'),
            'name' => (string) ($values['from_name'] ?? '') ?: (string) config('mail.from.name'),
        ];

        $error = $send->handle((string) $values['ses_region'], $username, $password, $from, (string) $user->email);

        if ($error !== null) {
            return back()->withErrors(['ses_test' => $error]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.newsletter.sesTestSent')]);

        return back();
    }
}
