<?php

namespace App\Http\Controllers\LeadMagnets;

use App\Enums\NewsletterStatus;
use App\Http\Controllers\Controller;
use App\Models\LeadMagnet;
use App\Models\LeadMagnetRequest;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The file behind a signed link of a material mail. Only a confirmed reader
 * who asked for this material gets it, and only while the material stays
 * deliverable.
 */
class LeadMagnetDownloadController extends Controller
{
    public function show(Request $request): StreamedResponse
    {
        $subscriber = NewsletterSubscriber::query()->findOrFail((int) $request->route('subscriber'));
        $magnet = LeadMagnet::query()->where('slug', (string) $request->route('magnet'))->first();

        $asked = $magnet === null ? null : LeadMagnetRequest::query()
            ->where('newsletter_subscriber_id', $subscriber->id)
            ->where('lead_magnet_id', $magnet->id)
            ->first();

        $file = $magnet?->file;

        abort_if(
            $subscriber->status !== NewsletterStatus::Active
                || $magnet === null
                || $file === null
                || ! $magnet->isDeliverable()
                || $asked === null,
            404,
        );

        $asked->update(['first_downloaded_at' => $asked->first_downloaded_at ?? now()]);

        return Storage::disk($file->disk)->download($file->path, $file->original_name);
    }
}
