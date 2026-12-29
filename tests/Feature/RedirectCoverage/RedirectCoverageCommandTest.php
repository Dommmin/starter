<?php

use App\Actions\Redirects\CompareRedirectCoverage;
use App\Models\Redirect;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * @param  array<string, mixed>  $attributes
 */
function storedRedirect(string $source, string $target = '/new', int $status = 301, bool $active = true, array $attributes = []): Redirect
{
    $redirect = Redirect::query()->create(['source_path' => $source, 'target' => $target, 'status_code' => $status, 'is_active' => $active]);

    if ($attributes !== []) {
        Redirect::query()->whereKey($redirect->id)->toBase()->update($attributes);
    }

    return $redirect;
}

function auditCsv(string $content): string
{
    $directory = sys_get_temp_dir().'/redirect-coverage-cmd-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($directory);
    $GLOBALS['redirect_coverage_cmd_dirs'][] = $directory;
    File::put($directory.'/audit.csv', $content);

    return $directory.'/audit.csv';
}

afterEach(function () {
    foreach ($GLOBALS['redirect_coverage_cmd_dirs'] ?? [] as $directory) {
        File::deleteDirectory($directory);
    }

    $GLOBALS['redirect_coverage_cmd_dirs'] = [];
});

test('a fully matching file exits with 0 and prints the documented JSON', function () {
    storedRedirect('/oferta', '/nowa');

    $this->artisan('audit:redirect-coverage', ['file' => auditCsv("source,target\n\"https://old.example/Oferta/?a=1\",/nowa\n"), '--json' => true])
        ->expectsOutput('{"checked":1,"different":0,"rows":[{"line":2,"result":"ok"}]}')
        ->assertExitCode(0);
});

test('the first difference decides in the order missing, activity, status, target and the exit code is 1', function () {
    storedRedirect('/activity', '/old-target', 301, false);
    storedRedirect('/status', '/old-target', 302);
    storedRedirect('/target', '/old-target');
    storedRedirect('/fine', '/same');

    $csv = auditCsv(<<<'CSV'
    source,target,status_code,is_active
    /absent,/x,,
    /activity,/changed,302,
    /status,/changed,301,
    /target,/changed,301,
    /fine,/same,,
    CSV);

    $this->artisan('audit:redirect-coverage', ['file' => $csv, '--json' => true])
        ->expectsOutput('{"checked":5,"different":4,"rows":[{"line":2,"result":"missing"},{"line":3,"result":"activity_mismatch"},{"line":4,"result":"status_mismatch"},{"line":5,"result":"target_mismatch"},{"line":6,"result":"ok"}]}')
        ->assertExitCode(1);
});

test('the text mode lists the counts and every row in the order of the file', function () {
    storedRedirect('/a', '/x');

    $this->artisan('audit:redirect-coverage', ['file' => auditCsv("source,target\n/b,/x\n/a,/x\n")])
        ->expectsOutput('Checked 2 row(s), 1 different.')
        ->expectsOutput('Line 2: missing')
        ->expectsOutput('Line 3: ok')
        ->assertExitCode(1);
});

test('defaults mean 301 and active, and an explicitly inactive rule needs an inactive stored one', function () {
    storedRedirect('/default', '/x');
    storedRedirect('/off-ok', '/x', 301, false);
    storedRedirect('/off-active', '/x');

    $this->artisan('audit:redirect-coverage', ['file' => auditCsv("source,target,status_code,is_active\n/default,/x,,\n/off-ok,/x,301,no\n/off-active,/x,301,no\n"), '--json' => true])
        ->expectsOutput('{"checked":3,"different":1,"rows":[{"line":2,"result":"ok"},{"line":3,"result":"ok"},{"line":4,"result":"activity_mismatch"}]}')
        ->assertExitCode(1);
});

test('query, fragment and an external target are compared as text without a visit', function () {
    Http::preventStrayRequests();
    Http::fake();

    storedRedirect('/q', '/page?a=1#top');
    storedRedirect('/ext', 'https://other.example/Path?x=1#f');
    storedRedirect('/no-query', '/page');

    $csv = auditCsv("source,target\n/q,/page/?a=1#top\n/ext,\"https://other.example/Path?x=1#f\"\n/no-query,/page?a=1\n");

    $this->artisan('audit:redirect-coverage', ['file' => $csv, '--json' => true])
        ->expectsOutput('{"checked":3,"different":1,"rows":[{"line":2,"result":"ok"},{"line":3,"result":"ok"},{"line":4,"result":"target_mismatch"}]}')
        ->assertExitCode(1);

    Http::assertNothingSent();
});

test('the check changes no counters or timestamps, ignores other stored redirects and leaves the redirect cache alone', function () {
    $this->freezeSecond();
    $hitAt = now()->subDay();
    $tracked = storedRedirect('/tracked', '/x', 301, true, ['hits' => 7, 'last_hit_at' => $hitAt]);
    storedRedirect('/outside', '/elsewhere', 302, false, ['hits' => 3]);
    Cache::forget('redirects.map');
    $before = DB::table('redirects')->orderBy('id')->get()->all();

    $this->artisan('audit:redirect-coverage', ['file' => auditCsv("source,target,status_code,is_active\n/tracked,/changed,302,no\n"), '--json' => true])
        ->expectsOutput('{"checked":1,"different":1,"rows":[{"line":2,"result":"activity_mismatch"}]}')
        ->assertExitCode(1);

    expect(DB::table('redirects')->orderBy('id')->get()->all())->toEqual($before)
        ->and(Redirect::query()->findOrFail($tracked->id)->hits)->toBe(7)
        ->and(Cache::has('redirects.map'))->toBeFalse();
});

test('the same input gives byte-identical output and 100 rows need one redirects query', function () {
    foreach (range(1, 100) as $i) {
        storedRedirect("/page-{$i}", "/new-{$i}", $i % 2 === 0 ? 302 : 301);
    }

    $csv = auditCsv("source,target\n".implode("\n", array_map(fn (int $i): string => "/page-{$i},/new-{$i}", range(1, 100)))."\n");
    $outputs = [];
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    foreach ([1, 2] as $run) {
        $queries = [];
        expect(Artisan::call('audit:redirect-coverage', ['file' => $csv, '--json' => true]))->toBe(1);
        $outputs[$run] = Artisan::output();
    }

    $domainQueries = array_filter($queries, fn (string $sql): bool => str_contains($sql, 'redirects'));

    expect($outputs[1])->toBe($outputs[2])
        ->and(json_decode($outputs[1], true)['different'])->toBe(50)
        ->and($domainQueries)->toHaveCount(1);
});

/**
 * Replaces the comparison with one that throws the given exception.
 */
function failingCoverageComparison(Throwable $exception): void
{
    app()->instance(CompareRedirectCoverage::class, new class($exception) extends CompareRedirectCoverage
    {
        public function __construct(private readonly Throwable $exception) {}

        public function handle(array $rows): array
        {
            throw $this->exception;
        }
    });
}

test('a database failure exits with 3 and reveals neither the exception nor the records', function (Closure $exception) {
    failingCoverageComparison($exception());

    $this->artisan('audit:redirect-coverage', ['file' => auditCsv("source,target\n/SECRET_SOURCE,/b\n")])
        ->expectsOutputToContain('could not be read from the database')
        ->doesntExpectOutputToContain('SECRET')
        ->assertExitCode(3);
})->with([
    'query exception' => [fn () => new QueryException('mysql', 'select * from redirects where source_path = ?', ['/SECRET_SOURCE'], new PDOException('SQLSTATE[HY000] [2002] host=SECRET_HOST'))],
    'connection failure' => [fn () => new PDOException('SQLSTATE[HY000] [2002] host=SECRET_HOST')],
]);

test('a program error is not reported as a database error', function () {
    failingCoverageComparison(new RuntimeException('programming mistake'));

    expect(fn () => Artisan::call('audit:redirect-coverage', ['file' => auditCsv("source,target\n/a,/b\n")]))
        ->toThrow(RuntimeException::class, 'programming mistake');
});

test('invalid input exits with 2 and prints no partial report', function () {
    storedRedirect('/a', '/b');

    $this->artisan('audit:redirect-coverage', ['file' => auditCsv("source,target\n/a,/b\n/c,\n"), '--json' => true])
        ->doesntExpectOutputToContain('"checked"')
        ->expectsOutputToContain('Line 3: target is missing or invalid.')
        ->assertExitCode(2);
});
