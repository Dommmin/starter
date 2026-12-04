<?php

namespace App\Http\Controllers\Contact;

use App\Actions\Contact\SubmitContactMessage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contact\StoreContactMessageRequest;
use App\Models\ContactForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Public contact form endpoint (rate limited by the `contact` limiter).
 * The response never reveals whether the mail was delivered, nor whether
 * the submission was discarded as spam, except that only a stored
 * submission flashes the analytics conversion (no fake conversions).
 */
class ContactMessageController extends Controller
{
    public function store(StoreContactMessageRequest $request, SubmitContactMessage $submitContactMessage): RedirectResponse
    {
        if (! $request->isSpam()) {
            $form = $request->contactForm();
            $conversionId = $this->claimSubmission($request);

            // A retry of the same submission (lost response, double click) gets
            // the id of the first one and creates no second message.
            if ($conversionId === null) {
                $conversionId = (string) Str::uuid();

                $submitContactMessage->handle(
                    name: $request->string('name')->trim()->toString(),
                    email: $request->string('email')->trim()->toString(),
                    message: $request->string('message')->toString(),
                    locale: app()->getLocale(),
                    form: $form,
                    fields: $request->extraFields(),
                );

                $this->rememberSubmission($request, $conversionId);
            }

            // Technical fields only: never the name, e-mail, message or a database id.
            Inertia::flash('conversion', [
                'event' => ($form->key ?? ContactForm::DEFAULT_KEY) === ContactForm::QUOTE_KEY
                    ? 'quote_requested'
                    : 'contact_form_submitted',
                'id' => $conversionId,
                'form' => $form->key ?? ContactForm::DEFAULT_KEY,
                'locale' => app()->getLocale(),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('public.contact.success')]);

        return back();
    }

    /**
     * Conversion id of an identical submission (same rendered form, same
     * content) stored within the last minutes, or null. Best effort: the
     * cache only covers retries, it is not a record of messages.
     */
    private function claimSubmission(StoreContactMessageRequest $request): ?string
    {
        $id = Cache::get($this->submissionKey($request));

        return is_string($id) ? $id : null;
    }

    private function rememberSubmission(StoreContactMessageRequest $request, string $conversionId): void
    {
        Cache::put($this->submissionKey($request), $conversionId, now()->addMinutes(10));
    }

    private function submissionKey(StoreContactMessageRequest $request): string
    {
        return 'contact-submission:'.hash('sha256', implode("\0", [
            $request->string('form_token')->toString(),
            $request->string('form')->toString(),
            $request->string('email')->trim()->toString(),
            $request->string('message')->toString(),
        ]));
    }
}
