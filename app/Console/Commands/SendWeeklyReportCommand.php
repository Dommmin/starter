<?php

namespace App\Console\Commands;

use App\Actions\Reports\BuildWeeklyReport;
use App\Mail\WeeklyReportMail;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

#[Signature('ops:weekly-report')]
#[Description('Mail the site owner a summary of the last seven days')]
class SendWeeklyReportCommand extends Command
{
    public function handle(BuildWeeklyReport $report): int
    {
        $recipients = array_values(array_filter(array_map(
            trim(...),
            explode(',', (string) config('ops.report.mail_to')),
        ), fn (string $address): bool => filter_var($address, FILTER_VALIDATE_EMAIL) !== false));

        if ($recipients === []) {
            $this->components->info('Weekly report skipped: REPORT_EMAIL is not configured.');

            return self::SUCCESS;
        }

        Mail::to($recipients)->send(new WeeklyReportMail($report->handle()));

        $this->components->info(sprintf('Weekly report sent to %d recipient(s).', count($recipients)));

        return self::SUCCESS;
    }
}
