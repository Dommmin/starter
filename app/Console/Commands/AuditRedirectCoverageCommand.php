<?php

namespace App\Console\Commands;

use App\Actions\Redirects\CompareRedirectCoverage;
use App\Enums\RedirectCoverageResult;
use App\Support\Redirects\RedirectCoverageInput;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use PDOException;

#[Signature('audit:redirect-coverage
    {file : Local CSV file (columns source, target, optional status_code and is_active; 1 to 1000 records, up to 1 MiB)}
    {--json : Print the report as JSON}')]
#[Description('Compare a CSV list of old addresses with the stored redirects (read only, no HTTP requests). Exit codes: 0 all match, 1 differences, 2 invalid input, 3 database error')]
class AuditRedirectCoverageCommand extends Command
{
    private const int INPUT_ERROR = 2;

    private const int DATABASE_ERROR = 3;

    private const int MAX_LISTED_ERRORS = 50;

    public function handle(CompareRedirectCoverage $compare): int
    {
        $input = RedirectCoverageInput::read((string) $this->argument('file'));

        if ($input['errors'] !== []) {
            $this->writeErrors($input['errors']);

            return self::INPUT_ERROR;
        }

        try {
            $rows = $compare->handle($input['rows']);
        } catch (PDOException) {
            // Only database failures (Laravel's QueryException extends
            // PDOException); a program error is not reported as one and
            // surfaces normally. No message, host or SQL of the exception:
            // it may carry connection details or cell values.
            $this->writeErrors(['The redirects could not be read from the database; the check was not completed.']);

            return self::DATABASE_ERROR;
        }

        $different = count(array_filter($rows, fn (array $row): bool => $row['result'] !== RedirectCoverageResult::Ok));

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'checked' => count($rows),
                'different' => $different,
                'rows' => array_map(fn (array $row): array => ['line' => $row['line'], 'result' => $row['result']->value], $rows),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            $this->line(sprintf('Checked %d row(s), %d different.', count($rows), $different));

            foreach ($rows as $row) {
                $this->line(sprintf('Line %d: %s', $row['line'], $row['result']->value));
            }
        }

        return $different === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  list<string>  $errors
     */
    private function writeErrors(array $errors): void
    {
        $style = $this->getOutput()->getErrorStyle();

        foreach (array_slice($errors, 0, self::MAX_LISTED_ERRORS) as $error) {
            $style->writeln($error);
        }

        if (count($errors) > self::MAX_LISTED_ERRORS) {
            $style->writeln(sprintf('...and %d more problem(s).', count($errors) - self::MAX_LISTED_ERRORS));
        }
    }
}
