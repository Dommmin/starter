<?php

namespace App\Actions\Redirects;

use App\Enums\RedirectCoverageResult;
use App\Support\Redirects\RedirectCoverageInput;
use Illuminate\Support\Facades\DB;

/**
 * Compares validated CSV rows with the stored redirects. Read only: one
 * query per chunk of sources through the query builder, so neither model
 * events, the redirect cache, the middleware nor the hit counters are
 * touched, and stored rows missing from the file do not matter.
 *
 * @phpstan-import-type CoverageRow from RedirectCoverageInput
 */
class CompareRedirectCoverage
{
    private const int CHUNK = 500;

    /**
     * @param  list<CoverageRow>  $rows
     * @return list<array{line: int, result: RedirectCoverageResult}>
     */
    public function handle(array $rows): array
    {
        $stored = [];

        foreach (array_chunk(array_column($rows, 'source_path'), self::CHUNK) as $sources) {
            $found = DB::table('redirects')->whereIn('source_path', $sources)->get(['source_path', 'target', 'status_code', 'is_active']);

            foreach ($found as $redirect) {
                // Keyed by the exact string: a case- or accent-insensitive
                // database collation must not turn a near match into "ok".
                $stored[(string) $redirect->source_path] = $redirect;
            }
        }

        return array_map(function (array $row) use ($stored): array {
            $redirect = $stored[$row['source_path']] ?? null;

            $result = match (true) {
                $redirect === null => RedirectCoverageResult::Missing,
                (bool) $redirect->is_active !== $row['is_active'] => RedirectCoverageResult::ActivityMismatch,
                (int) $redirect->status_code !== $row['status_code'] => RedirectCoverageResult::StatusMismatch,
                (string) $redirect->target !== $row['target'] => RedirectCoverageResult::TargetMismatch,
                default => RedirectCoverageResult::Ok,
            };

            return ['line' => $row['line'], 'result' => $result];
        }, $rows);
    }
}
