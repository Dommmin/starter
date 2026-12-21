<?php

namespace App\Console\Commands;

use App\Actions\Reports\BuildWeeklyReport;
use App\Mail\WeeklyReportMail;
use App\Services\Ops\OpsRecipients;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

#[Signature('ops:weekly-report')]
#[Description('Mail the site owner a summary of the last seven days')]
class SendWeeklyReportCommand extends Command
{
    public function handle(BuildWeeklyReport $report, OpsRecipients $recipients): int
    {
        $recipients = $recipients->report();

        if ($recipients === []) {
            $this->components->info('Weekly report skipped: no report recipient is configured (panel or REPORT_EMAIL).');

            return self::SUCCESS;
        }

        Mail::to($recipients)->send(new WeeklyReportMail($report->handle()));

        $this->components->info(sprintf('Weekly report sent to %d recipient(s).', count($recipients)));

        return self::SUCCESS;
    }
}
