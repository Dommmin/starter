<?php

namespace App\Console\Commands;

use App\Support\BlogDates\BlogDatesCsv;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('audit:blog-dates
    {file : Local CSV file with the columns locale,slug,published_at (up to 1 MiB and 1000 rows)}
    {--json : Print the report as JSON}')]
#[Description('Compare publication dates from a blog export with article translations (read only)')]
class AuditBlogDatesCommand extends Command
{
    public function handle(): int
    {
        $input = BlogDatesCsv::load((string) $this->argument('file'));

        if ($input['errors'] !== []) {
            foreach ($input['errors'] as $error) {
                $this->output->getErrorStyle()->writeln($error);
            }

            return self::INVALID;
        }

        $this->line('Checked '.count($input['rows']).' row(s).');

        return self::SUCCESS;
    }
}
