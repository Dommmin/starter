<?php

namespace App\Console\Commands;

use App\Actions\Content\AuditBlogDates;
use App\Support\BlogDates\BlogDatesCsv;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

#[Signature('audit:blog-dates
    {file : Local CSV file with the columns locale,slug,published_at (up to 1 MiB and 1000 rows)}
    {--json : Print the report as JSON}')]
#[Description('Compare publication dates from a blog export with article translations (read only). Exit code 0: all match, 1: differences, 2: invalid input, 3: database error')]
class AuditBlogDatesCommand extends Command
{
    private const int DATABASE_ERROR = 3;

    public function handle(AuditBlogDates $audit): int
    {
        $input = BlogDatesCsv::load((string) $this->argument('file'));

        if ($input['errors'] !== []) {
            foreach ($input['errors'] as $error) {
                $this->output->getErrorStyle()->writeln($error);
            }

            return self::INVALID;
        }

        try {
            $rows = $audit->handle($input['rows']);
        } catch (QueryException) {
            $this->output->getErrorStyle()->writeln('The database check failed.');

            return self::DATABASE_ERROR;
        }

        $different = count(array_filter($rows, fn (array $row): bool => $row['result'] !== 'ok'));

        if ($this->option('json')) {
            $this->line((string) json_encode(['checked' => count($rows), 'different' => $different, 'rows' => $rows]));
        } else {
            $this->line(sprintf('Checked %d row(s), %d different.', count($rows), $different));

            foreach ($rows as $row) {
                $this->line(sprintf('Line %d: %s', $row['line'], $row['result']));
            }
        }

        return $different === 0 ? self::SUCCESS : self::FAILURE;
    }
}
