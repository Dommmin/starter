<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Plain-text list of contact messages waiting for a reply: dates and panel
 * links only, never the sender or the text.
 */
class ContactReminderMail extends Mailable
{
    /**
     * @param  list<ContactMessage>  $messages
     */
    public function __construct(public readonly array $messages) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('admin.contact_reminder.subject', [
                'site' => config('app.name'),
                'count' => count($this->messages),
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.contact.reminder-text');
    }
}
