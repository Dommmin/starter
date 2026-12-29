<?php

use App\Models\Redirect;
use Illuminate\Support\Facades\Artisan;

/*
 * Data matching tests/Fixtures/RedirectCoverage: the same rows are prepared
 * by hand for the acceptance run on an isolated synthetic database.
 */
function seedCoverageFixtureRedirects(): void
{
    foreach ([
        ['/oferta', '/nowa', 301, true],
        ['/uslugi', '/services', 302, true],
        ['/archiwum', '/blog', 301, false],
        ['/zażółć', 'https://new.example/path?x=1#f', 301, true],
        ['/not-in-any-file', '/elsewhere', 301, true],
    ] as [$source, $target, $status, $active]) {
        Redirect::query()->create(['source_path' => $source, 'target' => $target, 'status_code' => $status, 'is_active' => $active]);
    }
}

function runCoverageFixture(string $name): array
{
    $code = Artisan::call('audit:redirect-coverage', ['file' => base_path("tests/Fixtures/RedirectCoverage/{$name}.csv"), '--json' => true]);

    return [$code, Artisan::output()];
}

test('the valid fixture matches the prepared data with exit code 0', function () {
    seedCoverageFixtureRedirects();

    expect(runCoverageFixture('valid'))->toBe([0, '{"checked":4,"different":0,"rows":[{"line":2,"result":"ok"},{"line":3,"result":"ok"},{"line":4,"result":"ok"},{"line":5,"result":"ok"}]}'."\n"]);
});

test('the mismatch fixture reports every kind of difference with exit code 1', function () {
    seedCoverageFixtureRedirects();

    expect(runCoverageFixture('mismatch'))->toBe([1, '{"checked":5,"different":4,"rows":[{"line":2,"result":"ok"},{"line":3,"result":"target_mismatch"},{"line":4,"result":"activity_mismatch"},{"line":5,"result":"status_mismatch"},{"line":6,"result":"missing"}]}'."\n"]);
});

test('the invalid fixture exits with 2 and no report', function () {
    seedCoverageFixtureRedirects();

    [$code, $output] = runCoverageFixture('invalid');

    expect($code)->toBe(2)
        ->and($output)->not->toContain('"checked"');
});
