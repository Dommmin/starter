<?php

namespace App\Http\Controllers\Newsletter;

use App\Actions\Newsletter\ConfirmSubscriber;
use App\Actions\Newsletter\Unsubscribe;
use App\Enums\NewsletterStatus;
use App\Http\Controllers\Controller;
use App\Models\NewsletterSetting;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pages behind the signed links of the newsletter mails. Opening a link
 * changes nothing (mail scanners follow links); the button posts back to the
 * same signed address.
 */
class NewsletterActionController extends Controller
{
    public function showConfirm(Request $request): Response
    {
        return $this->page($request, 'confirm', NewsletterStatus::Pending);
    }

    public function confirm(Request $request, ConfirmSubscriber $confirm): RedirectResponse
    {
        $confirm->handle($this->subscriber($request));

        return redirect()->to($request->fullUrl());
    }

    public function showUnsubscribe(Request $request): Response
    {
        $subscriber = $this->subscriber($request);
        $left = in_array($subscriber->status, [
            NewsletterStatus::Unsubscribed,
            NewsletterStatus::Bounced,
            NewsletterStatus::Complained,
        ], true);

        return $this->page($request, 'unsubscribe', $left ? null : $subscriber->status);
    }

    public function unsubscribe(Request $request, Unsubscribe $unsubscribe): RedirectResponse
    {
        $unsubscribe->handle($this->subscriber($request));

        return redirect()->to($request->fullUrl());
    }

    public function download(Request $request): StreamedResponse
    {
        $file = NewsletterSetting::current()->leadMagnet;

        abort_if(
            $this->subscriber($request)->status !== NewsletterStatus::Active || $file === null || ! $file->hasPassedScan(),
            404,
        );

        return Storage::disk($file->disk)->download($file->path, $file->original_name);
    }

    /**
     * @param  NewsletterStatus|null  $asks  The status in which there is still something to press.
     */
    private function page(Request $request, string $action, ?NewsletterStatus $asks): Response
    {
        return Inertia::render('newsletter/status', [
            'action' => $action,
            'submitUrl' => $this->subscriber($request)->status === $asks ? $request->fullUrl() : null,
        ]);
    }

    private function subscriber(Request $request): NewsletterSubscriber
    {
        return NewsletterSubscriber::query()->findOrFail((int) $request->route('subscriber'));
    }
}
