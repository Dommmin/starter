<?php

use App\Support\BlogDates\BlogDatesCsv;
use App\Support\BlogDates\PublishedAtParser;
use Illuminate\Support\Facades\Artisan;

/**
 * @param  list<string>  $lines
 */
function blogDatesFile(array $lines, string $header = 'locale,slug,published_at'): string
{
    $path = tempnam(sys_get_temp_dir(), 'blog-dates-');
    file_put_contents($path, implode("\n", [$header, ...$lines])."\n");

    return $path;
}

test('the parser converts every offset to the same UTC instant', function (string $value, int $expected) {
    expect(PublishedAtParser::toTimestamp($value))->toBe($expected);
})->with([
    'plus two hours' => ['2026-07-01T10:00:00+02:00', gmmktime(8, 0, 0, 7, 1, 2026)],
    'zulu' => ['2026-07-01T08:00:00Z', gmmktime(8, 0, 0, 7, 1, 2026)],
    'minus half hour' => ['2026-07-01T02:30:00-05:30', gmmktime(8, 0, 0, 7, 1, 2026)],
    'offset crossing midnight' => ['2026-07-02T01:00:00+17:00', gmmktime(8, 0, 0, 7, 1, 2026)],
    'leap day' => ['2028-02-29T00:00:00Z', gmmktime(0, 0, 0, 2, 29, 2028)],
]);

test('the parser rejects values that are not strict RFC 3339 instants', function (string $value) {
    expect(PublishedAtParser::toTimestamp($value))->toBeNull();
})->with([
    'no zone' => '2026-07-01T10:00:00',
    'fraction' => '2026-07-01T10:00:00.000Z',
    'no seconds' => '2026-07-01T10:00Z',
    'missing day' => '2026-02-30T10:00:00Z',
    'not a leap year' => '2027-02-29T00:00:00Z',
    'hour 24' => '2026-07-01T24:00:00+00:00',
    'minute 60' => '2026-07-01T10:60:00Z',
    'leap second' => '2026-07-01T10:00:60Z',
    'offset hour 24' => '2026-07-01T10:00:00+24:00',
    'offset minute 60' => '2026-07-01T10:00:00+01:60',
    'offset without colon' => '2026-07-01T10:00:00+0200',
    'lower case separators' => '2026-07-01t10:00:00z',
    'space separator' => '2026-07-01 10:00:00Z',
    'trailing newline' => "2026-07-01T10:00:00Z\n",
    'date only' => '2026-07-01',
    'garbage' => 'tomorrow',
]);

test('the parser keeps years 0001–0100 in the first century', function (string $value, string $iso) {
    expect(PublishedAtParser::toTimestamp($value))->toBe((new DateTimeImmutable($iso))->getTimestamp());
})->with([
    'year 1' => ['0001-01-01T00:00:00Z', '0001-01-01T00:00:00+00:00'],
    'year 50' => ['0050-06-15T12:30:45Z', '0050-06-15T12:30:45+00:00'],
    'year 69' => ['0069-12-31T23:59:59Z', '0069-12-31T23:59:59+00:00'],
    'year 70' => ['0070-01-01T00:00:00Z', '0070-01-01T00:00:00+00:00'],
    'year 100 is not a leap year' => ['0100-03-01T00:00:00+01:00', '0100-03-01T00:00:00+01:00'],
    'year 400 is a leap year' => ['0400-02-29T00:00:00Z', '0400-02-29T00:00:00+00:00'],
    'unix epoch' => ['1970-01-01T00:00:00Z', '1970-01-01T00:00:00+00:00'],
    'before the epoch' => ['1969-12-31T23:59:59Z', '1969-12-31T23:59:59+00:00'],
    'last year' => ['9999-12-31T23:59:59-23:59', '9999-12-31T23:59:59-23:59'],
]);

test('years 0001 and 0050 are different instants from 2001 and 2050', function () {
    expect(PublishedAtParser::toTimestamp('0001-01-01T00:00:00Z'))->not->toBe(PublishedAtParser::toTimestamp('2001-01-01T00:00:00Z'))
        ->and(PublishedAtParser::toTimestamp('0050-01-01T00:00:00Z'))->not->toBe(PublishedAtParser::toTimestamp('2050-01-01T00:00:00Z'))
        ->and(PublishedAtParser::toTimestamp('0001-01-01T00:00:00Z'))->toBe(-62135596800);
});

test('a valid file is read in order', function () {
    $path = blogDatesFile(['pl,wiosna,2026-07-01T10:00:00+02:00', 'en,spring,2026-07-01T09:00:00+01:00', 'en,summer,2026-07-01T08:00:00Z']);

    $input = BlogDatesCsv::load($path);

    expect($input['errors'])->toBe([])
        ->and(array_column($input['rows'], 'line'))->toBe([2, 3, 4])
        ->and(array_column($input['rows'], 'timestamp'))->toBe(array_fill(0, 3, gmmktime(8, 0, 0, 7, 1, 2026)));
});

test('the same slug in two languages is not a duplicate', function () {
    $input = BlogDatesCsv::load(blogDatesFile(['pl,wiosna,2026-07-01T08:00:00Z', 'en,wiosna,2026-07-01T08:00:00Z']));

    expect($input['errors'])->toBe([])->and($input['rows'])->toHaveCount(2);
});

test('input problems invalidate the whole file', function (array $lines, string $header, string $expected) {
    $input = BlogDatesCsv::load(blogDatesFile($lines, $header));

    expect($input['rows'])->toBe([])
        ->and(implode("\n", $input['errors']))->toContain($expected);
})->with([
    'invalid date' => [['pl,wiosna,2026-02-30T10:00:00Z'], 'locale,slug,published_at', 'Line 2: published_at'],
    'date without zone' => [['pl,wiosna,2026-07-01T10:00:00'], 'locale,slug,published_at', 'Line 2: published_at'],
    'missing locale' => [['pl,a,2026-07-01T10:00:00Z', ',b,2026-07-01T10:00:00Z'], 'locale,slug,published_at', 'Line 3: locale, slug and published_at are required'],
    'missing slug' => [['pl,,2026-07-01T10:00:00Z'], 'locale,slug,published_at', 'Line 2: locale, slug and published_at are required'],
    'empty date' => [['pl,a,2026-07-01T10:00:00Z', 'pl,b,'], 'locale,slug,published_at', 'Line 3: locale, slug and published_at are required'],
    'blank date' => [['pl,a,   '], 'locale,slug,published_at', 'Line 2: locale, slug and published_at are required'],
    'missing date cell' => [['pl,a'], 'locale,slug,published_at', 'Line 2: locale, slug and published_at are required'],
    'NUL in the locale' => [["p\0l,a,2026-07-01T10:00:00Z"], 'locale,slug,published_at', 'Line 2: locale and slug must not contain NUL'],
    'NUL in the slug' => [["pl,a\0b,2026-07-01T10:00:00Z"], 'locale,slug,published_at', 'Line 2: locale and slug must not contain NUL'],
    'duplicate pair' => [['pl,a,2026-07-01T10:00:00Z', 'pl,a,2026-07-02T10:00:00Z'], 'locale,slug,published_at', 'Line 3: repeats the locale and slug of line 2'],
    'missing column' => [['pl,a'], 'locale,slug', 'must have the header locale,slug,published_at'],
    'unknown column' => [['pl,a,2026-07-01T10:00:00Z,x'], 'locale,slug,published_at,extra', 'must have the header locale,slug,published_at'],
    'no records' => [[], 'locale,slug,published_at', 'must have the header locale,slug,published_at'],
]);

test('untrusted header names are never echoed', function () {
    $header = "locale,slug,published_at,\e[31mevil-column\e[0m";
    $input = BlogDatesCsv::load(blogDatesFile(['pl,a,2026-07-01T10:00:00Z,x'], $header));
    $missing = BlogDatesCsv::load(blogDatesFile(['x,y'], "\e[31mevil-one,evil-two"));

    $code = Artisan::call('audit:blog-dates', ['file' => blogDatesFile(['x,y'], "\e[31mevil-one,evil-two")]);

    expect(implode("\n", [...$input['errors'], ...$missing['errors']]))->not->toContain('evil')->not->toContain("\e")
        ->and($code)->toBe(2)
        ->and(Artisan::output())->not->toContain('evil')->not->toContain("\e");
});

test('only a local regular file within the limits is accepted', function () {
    $tooManyRows = blogDatesFile(array_map(fn (int $i): string => "pl,slug-{$i},2026-07-01T10:00:00Z", range(1, 1001)));
    $tooBig = tempnam(sys_get_temp_dir(), 'blog-dates-');
    file_put_contents($tooBig, "locale,slug,published_at\npl,".str_repeat('a', BlogDatesCsv::MAX_BYTES).",\n");
    $atLimit = blogDatesFile(array_map(fn (int $i): string => "pl,slug-{$i},2026-07-01T10:00:00Z", range(1, 1000)));

    expect(BlogDatesCsv::load($tooManyRows)['errors'])->not->toBe([])
        ->and(BlogDatesCsv::load($tooBig)['errors'])->toBe(['The CSV file must not exceed 1 MiB.'])
        ->and(BlogDatesCsv::load($atLimit)['errors'])->toBe([])
        ->and(BlogDatesCsv::load(sys_get_temp_dir())['errors'])->not->toBe([])
        ->and(BlogDatesCsv::load('https://example.test/export.csv')['errors'])->not->toBe([])
        ->and(BlogDatesCsv::load('php://stdin')['errors'])->not->toBe([])
        ->and(BlogDatesCsv::load(sys_get_temp_dir().'/missing-blog-dates.csv')['errors'])->not->toBe([]);
});

test('the command reports input errors with code 2 and no record content', function () {
    $path = blogDatesFile(['pl,sekretny-slug,not-a-date']);

    $code = Artisan::call('audit:blog-dates', ['file' => $path, '--json' => true]);

    expect($code)->toBe(2)
        ->and(Artisan::output())->toContain('Line 2')
        ->not->toContain('sekretny-slug')
        ->not->toContain('not-a-date');
});

test('the command describes its arguments in the help', function () {
    $this->artisan('audit:blog-dates --help')
        ->expectsOutputToContain('locale,slug,published_at')
        ->assertSuccessful();
});
