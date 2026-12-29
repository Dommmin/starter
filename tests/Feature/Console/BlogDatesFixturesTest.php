<?php

use App\Models\Article;
use App\Models\ArticleTranslation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;

/**
 * Synthetic data that the fixtures in tests/Fixtures/BlogDates describe:
 *
 *   pl/wiosna     published 2026-07-01 08:00 UTC
 *   en/spring     published 2026-07-01 08:00 UTC
 *   pl/lato-plan  published, scheduled for 2026-09-01 08:00 UTC
 *   pl/szkic      draft
 */
function blogDatesFixtureData(): void
{
    Carbon::setTestNow('2026-06-01T00:00:00Z');

    foreach ([['pl', 'wiosna', '2026-07-01T08:00:00Z'], ['en', 'spring', '2026-07-01T08:00:00Z'], ['pl', 'lato-plan', '2026-09-01T08:00:00Z']] as [$locale, $slug, $at]) {
        ArticleTranslation::factory()->for(Article::factory()->create())
            ->published(Carbon::parse($at))
            ->create(['locale' => $locale, 'slug' => $slug]);
    }

    ArticleTranslation::factory()->for(Article::factory()->create())
        ->draft()
        ->create(['locale' => 'pl', 'slug' => 'szkic']);
}

function blogDatesFixtureRun(string $name): array
{
    $code = Artisan::call('audit:blog-dates', ['file' => base_path("tests/Fixtures/BlogDates/{$name}.csv"), '--json' => true]);

    return [$code, trim(Artisan::output())];
}

test('valid.csv matches every translation and exits with 0', function () {
    blogDatesFixtureData();

    expect(blogDatesFixtureRun('valid'))->toBe([
        0,
        '{"checked":3,"different":0,"rows":[{"line":2,"result":"ok"},{"line":3,"result":"ok"},{"line":4,"result":"ok"}]}',
    ]);
});

test('mismatch.csv reports each kind of difference and exits with 1', function () {
    blogDatesFixtureData();

    expect(blogDatesFixtureRun('mismatch'))->toBe([
        1,
        '{"checked":5,"different":4,"rows":[{"line":2,"result":"date_mismatch"},{"line":3,"result":"ok"},{"line":4,"result":"missing"},{"line":5,"result":"unpublished"},{"line":6,"result":"date_mismatch"}]}',
    ]);
});

test('invalid.csv is an input error with exit code 2 and no report', function () {
    blogDatesFixtureData();

    [$code, $output] = blogDatesFixtureRun('invalid');

    expect($code)->toBe(2)
        ->and($output)->toStartWith('Line 2:')
        ->not->toContain('checked');
});
