<?php

namespace App\Http\Controllers\Contact;

use App\Actions\Contact\SubmitContactMessage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contact\StoreContactMessageRequest;
use App\Models\ContactForm;
use Illuminate\Http\RedirectResponse;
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

            $submitContactMessage->handle(
                name: $request->string('name')->trim()->toString(),
                email: $request->string('email')->trim()->toString(),
                message: $request->string('message')->toString(),
                locale: app()->getLocale(),
                form: $form,
                fields: $request->extraFields(),
                source: $request->leadSource(),
            );

            // Technical fields only: never the name, e-mail, message or a database id.
            Inertia::flash('conversion', [
                'event' => 'contact_form_submitted',
                'id' => (string) Str::uuid(),
                'form' => $form->key ?? ContactForm::DEFAULT_KEY,
                'locale' => app()->getLocale(),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('public.contact.success')]);

        return back();
    }
}
