<?php

use App\Support\Redirects\RedirectCoverageInput;
use Illuminate\Support\Facades\File;

/**
 * Writes a synthetic CSV into a private temporary directory removed after
 * the test and returns its path.
 */
function coverageCsv(string $content, string $name = 'input.csv'): string
{
    $directory = sys_get_temp_dir().'/redirect-coverage-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($directory);
    $GLOBALS['redirect_coverage_dirs'][] = $directory;
    File::put($directory.'/'.$name, $content);

    return $directory.'/'.$name;
}

afterEach(function () {
    foreach ($GLOBALS['redirect_coverage_dirs'] ?? [] as $directory) {
        File::deleteDirectory($directory);
    }

    $GLOBALS['redirect_coverage_dirs'] = [];
});

test('a valid file is normalized like the redirect import with the default status and activity', function () {
    $path = coverageCsv(<<<'CSV'
    source,target
    "https://old.example/Oferta/?a=1",/nowa
    /Old//Page/,"https://other.example/x?y=1#z"
    CSV);

    $input = RedirectCoverageInput::read($path);

    expect($input['errors'])->toBe([])
        ->and($input['rows'])->toBe([
            ['line' => 2, 'source_path' => '/oferta', 'target' => '/nowa', 'status_code' => 301, 'is_active' => true],
            ['line' => 3, 'source_path' => '/old/page', 'target' => 'https://other.example/x?y=1#z', 'status_code' => 301, 'is_active' => true],
        ]);
});

test('optional columns, a semicolon delimiter and a BOM are read; the query and fragment of a relative target are kept', function () {
    $path = coverageCsv("\xEF\xBB\xBFsource;target;status_code;is_active\n/a;/b/?q=1#f;302;nie\n/c;/d;;\n");

    $input = RedirectCoverageInput::read($path);

    expect($input['errors'])->toBe([])
        ->and($input['rows'][0])->toBe(['line' => 2, 'source_path' => '/a', 'target' => '/b?q=1#f', 'status_code' => 302, 'is_active' => false])
        ->and($input['rows'][1])->toMatchArray(['status_code' => 301, 'is_active' => true]);
});

test('a header problem invalidates the file without echoing header names', function (string $header) {
    $result = RedirectCoverageInput::read(coverageCsv($header."\n/a,/b\n"));

    expect($result['rows'])->toBe([])
        ->and($result['errors'])->toHaveCount(1)
        ->and($result['errors'][0])->not->toContain('LEAKED_HEADER');
})->with([
    'unknown column' => 'source,target,LEAKED_HEADER',
    'missing target' => 'source,LEAKED_HEADER',
    'missing source' => 'target,LEAKED_HEADER',
    'duplicate column' => 'source,target,target,LEAKED_HEADER',
]);

test('a second source equal after normalization invalidates the whole file', function () {
    $path = coverageCsv("source,target\n/Oferta/,/a\nhttps://old.example/oferta?x=1,/b\n/other,/c\n");

    $input = RedirectCoverageInput::read($path);

    expect($input['rows'])->toBe([])
        ->and($input['errors'])->toBe(['Line 3: source repeats line 2 after normalization.']);
});

test('an invalid status code is rejected instead of replaced by the default', function (string $status) {
    $input = RedirectCoverageInput::read(coverageCsv("source,target,status_code\n/a,/b,{$status}\n"));

    expect($input['rows'])->toBe([])
        ->and($input['errors'])->toBe(['Line 2: status_code is missing or invalid.']);
})->with(['307', '303', '200', '0', '-301', 'abc', '301.0', '3 01']);

test('an invalid activity value is rejected', function () {
    $input = RedirectCoverageInput::read(coverageCsv("source,target,is_active\n/a,/b,maybe\n"));

    expect($input['rows'])->toBe([])
        ->and($input['errors'])->toBe(['Line 2: is_active is invalid.']);
});

test('missing, root, reserved and NUL-bearing sources and invalid targets are rejected', function (string $row, string $field) {
    $input = RedirectCoverageInput::read(coverageCsv("source,target\n{$row}\n"));

    expect($input['rows'])->toBe([])
        ->and($input['errors'])->toBe(["Line 2: {$field} is missing or invalid."]);
})->with([
    'empty source' => [',/b', 'source'],
    'root' => ['/,/b', 'source'],
    'full url without path' => ['https://old.example,/b', 'source'],
    'admin' => ['/admin/users,/b', 'source'],
    'health' => ['/up,/b', 'source'],
    'encoded NUL' => ['/a%00b,/b', 'source'],
    'raw NUL inside the source' => ["/a\0b,/b", 'source'],
    'overlong source' => ['/'.str_repeat('a', 600).',/b', 'source'],
    'empty target' => ['/a,', 'target'],
    'protocol-relative target' => ['/a,//evil.example', 'target'],
    'javascript target' => ['/a,javascript:alert(1)', 'target'],
    'relative target without slash' => ['/a,page', 'target'],
]);

test('length limits count characters like the max rules, not bytes, at the boundary', function () {
    $ok = RedirectCoverageInput::read(coverageCsv("source,target\n/".str_repeat('ą', 511).',/'.str_repeat('ł', 2047)."\n"));
    $longSource = RedirectCoverageInput::read(coverageCsv("source,target\n/".str_repeat('ą', 512).",/b\n"));
    $longTarget = RedirectCoverageInput::read(coverageCsv("source,target\n/a,/".str_repeat('ł', 2048)."\n"));

    expect($ok['errors'])->toBe([])
        ->and(mb_strlen($ok['rows'][0]['source_path']))->toBe(512)
        ->and(strlen($ok['rows'][0]['source_path']))->toBeGreaterThan(512)
        ->and(mb_strlen($ok['rows'][0]['target']))->toBe(2048)
        ->and($longSource['errors'])->toBe(['Line 2: source is missing or invalid.'])
        ->and($longTarget['errors'])->toBe(['Line 2: target is missing or invalid.']);
});

test('a source that decodes to invalid UTF-8 is rejected instead of being silently altered', function (string $source) {
    $input = RedirectCoverageInput::read(coverageCsv("source,target\n{$source},/b\n"));

    expect($input['rows'])->toBe([])
        ->and($input['errors'])->toBe(['Line 2: source is missing or invalid.']);
})->with(['/a%FFb', '/%C3', 'https://old.example/%E0%A4%A']);

test('percent-encoded valid UTF-8 and an invalid query are not a problem of the path', function () {
    $input = RedirectCoverageInput::read(coverageCsv("source,target\n/Za%C5%BC%C3%B3%C5%82%C4%87?x=%FF,/b\n"));

    expect($input['errors'])->toBe([])
        ->and($input['rows'][0]['source_path'])->toBe('/zażółć');
});

test('a symbolic link is not a regular file input', function () {
    $path = coverageCsv("source,target\n/a,/b\n");
    $link = dirname($path).'/link.csv';
    symlink($path, $link);

    expect(RedirectCoverageInput::read($link)['errors'])->toBe(['The input file does not exist, is not a regular file or is not readable.'])
        ->and(RedirectCoverageInput::read($path)['errors'])->toBe([]);
});

test('errors name lines and fields but never cell values', function () {
    $input = RedirectCoverageInput::read(coverageCsv("source,target,status_code\n/SECRET_SOURCE,SECRET_TARGET,SECRET_CODE\n"));

    expect(implode("\n", $input['errors']))->not->toContain('SECRET');
});

test('only a local regular file within the size and record limits is accepted', function () {
    $directory = dirname(coverageCsv('x'));
    $limit = RedirectCoverageInput::MAX_ROWS;

    $manyRows = "source,target\n".implode("\n", array_map(fn (int $i): string => "/p{$i},/t", range(1, $limit + 1)))."\n";
    $exactRows = "source,target\n".implode("\n", array_map(fn (int $i): string => "/p{$i},/t", range(1, $limit)))."\n";
    $tooBig = "source,target\n/a,/".str_repeat('b', RedirectCoverageInput::MAX_BYTES)."\n";

    expect(RedirectCoverageInput::read($directory.'/missing.csv')['errors'])->toHaveCount(1)
        ->and(RedirectCoverageInput::read($directory)['errors'])->toHaveCount(1)
        ->and(RedirectCoverageInput::read('https://example.com/list.csv')['errors'])->toBe(['The input must be a path to a local CSV file.'])
        ->and(RedirectCoverageInput::read('php://stdin')['errors'])->toBe(['The input must be a path to a local CSV file.'])
        ->and(RedirectCoverageInput::read('file://'.$directory.'/input.csv')['errors'])->toBe(['The input must be a path to a local CSV file.'])
        ->and(RedirectCoverageInput::read(coverageCsv(''))['errors'])->toHaveCount(1)
        ->and(RedirectCoverageInput::read(coverageCsv("source,target\n"))['errors'])->toHaveCount(1)
        ->and(RedirectCoverageInput::read(coverageCsv($tooBig))['errors'])->toHaveCount(1)
        ->and(RedirectCoverageInput::read(coverageCsv($manyRows))['errors'])->toHaveCount(1)
        ->and(RedirectCoverageInput::read(coverageCsv($exactRows)))->toMatchArray(['errors' => []])
        ->and(RedirectCoverageInput::read(coverageCsv($exactRows))['rows'])->toHaveCount($limit);
});

test('the command exits with 2 and reports only lines and fields for invalid input', function () {
    $path = coverageCsv("source,target,status_code\n/SECRET_SOURCE,/b,303\n");

    $this->artisan('audit:redirect-coverage', ['file' => $path, '--json' => true])
        ->expectsOutputToContain('Line 2: status_code is missing or invalid.')
        ->doesntExpectOutputToContain('SECRET_SOURCE')
        ->assertExitCode(2);
});

test('the command exits with 2 for a missing or non-local file', function (string $file) {
    $this->artisan('audit:redirect-coverage', ['file' => $file])->assertExitCode(2);
})->with(['/nonexistent/redirect-coverage.csv', 'https://example.com/list.csv']);

test('the command documents its arguments, options and exit codes', function () {
    $command = Artisan::all()['audit:redirect-coverage'];

    expect($command->getDefinition()->hasArgument('file'))->toBeTrue()
        ->and($command->getDefinition()->hasOption('json'))->toBeTrue()
        ->and($command->getDescription())->toContain('0 all match', '1 differences', '2 invalid input', '3 database error');
});
