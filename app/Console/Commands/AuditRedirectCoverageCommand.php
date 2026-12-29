<?php

namespace App\Console\Commands;

use App\Support\Redirects\RedirectCoverageInput;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('audit:redirect-coverage
    {file : Local CSV file (columns source, target, optional status_code and is_active; 1 to 1000 records, up to 1 MiB)}
    {--json : Print the report as JSON}')]
#[Description('Compare a CSV list of old addresses with the stored redirects (read only, no HTTP requests). Exit codes: 0 all match, 1 differences, 2 invalid input, 3 database error')]
class AuditRedirectCoverageCommand extends Command
{
    private const int INPUT_ERROR = 2;

    private const int MAX_LISTED_ERRORS = 50;

    public function handle(): int
    {
        $input = RedirectCoverageInput::read((string) $this->argument('file'));

        if ($input['errors'] !== []) {
            $this->writeErrors($input['errors']);

            return self::INPUT_ERROR;
        }

        return self::SUCCESS;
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
