<?php

namespace App\Http\Controllers\Admin\Newsletter;

use App\Actions\Newsletter\UpdateNewsletterSettings;
use App\Enums\MediaStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Newsletter\UpdateNewsletterSettingsRequest;
use App\Models\MediaAsset;
use App\Models\NewsletterSetting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class NewsletterSettingsController extends Controller
{
    private const int FILES_LISTED = 100;

    /** Secrets are reported as set or not set, never sent. */
    public function edit(): Response
    {
        $setting = NewsletterSetting::current();

        $files = MediaAsset::query()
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
}
