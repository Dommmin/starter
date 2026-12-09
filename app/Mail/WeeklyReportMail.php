<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Plain-text weekly summary for the site owner. Not queued: it is sent once
 * a week by the scheduler and a failure must surface in the command.
 */
class WeeklyReportMail extends Mailable
{
    /**
     * @param  array<string, mixed>  $report  Shape of BuildWeeklyReport::handle().
     */
    public function __construct(public readonly array $report) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('admin.weekly_report.subject', ['site' => config('app.name')]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.report.weekly-text', with: ['report' => $this->report]);
    }
}
