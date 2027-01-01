<?php

use App\Actions\Content\AuditBlogDates;
use App\Models\Article;
use App\Models\ArticleTranslation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDOException;

/**
 * @param  list<string>  $lines
 */
function blogDatesAuditFile(array $lines): string
{
    $path = tempnam(sys_get_temp_dir(), 'blog-dates-audit-');
    file_put_contents($path, implode("\n", ['locale,slug,published_at', ...$lines])."\n");

    return $path;
}

/**
 * @param  list<string>  $lines
 * @return array{code: int, report: array{checked: int, different: int, rows: list<array{line: int, result: string}>}}
 */
function blogDatesAudit(array $lines): array
{
    $code = Artisan::call('audit:blog-dates', ['file' => blogDatesAuditFile($lines), '--json' => true]);

    return ['code' => $code, 'report' => json_decode(Artisan::output(), true)];
}

function blogDatesTranslation(string $locale, string $slug, ?string $publishedAt, string $state = 'published', ?Article $article = null): ArticleTranslation
{
    return ArticleTranslation::factory()
        ->for($article ?? Article::factory()->create())
        ->state(['locale' => $locale, 'slug' => $slug])
        ->{$state}($publishedAt === null ? null : Carbon::parse($publishedAt))
        ->create();
}

beforeEach(fn () => Carbon::setTestNow('2026-06-01T00:00:00Z'));

test('an export in another offset matches the same instant and one hour off does not', function () {
    blogDatesTranslation('pl', 'wiosna', '2026-07-01T08:00:00Z');

    $same = blogDatesAudit(['pl,wiosna,2026-07-01T10:00:00+02:00']);
    $shifted = blogDatesAudit(['pl,wiosna,2026-07-01T09:00:00Z']);

    expect($same['code'])->toBe(0)
        ->and($same['report'])->toBe(['checked' => 1, 'different' => 0, 'rows' => [['line' => 2, 'result' => 'ok']]])
        ->and($shifted['code'])->toBe(1)
        ->and($shifted['report']['rows'])->toBe([['line' => 2, 'result' => 'date_mismatch']]);
});

test('a scheduled publication with the same instant is correct', function () {
    blogDatesTranslation('pl', 'przyszlosc', '2026-09-01T08:00:00Z');

    expect(blogDatesAudit(['pl,przyszlosc,2026-09-01T10:00:00+02:00'])['report']['rows'])->toBe([['line' => 2, 'result' => 'ok']]);
});

test('the key is the exact locale and slug pair without a fallback language', function () {
    blogDatesTranslation('pl', 'wiosna', '2026-07-01T08:00:00Z');
    blogDatesTranslation('en', 'wiosna', '2026-07-02T08:00:00Z');

    $result = blogDatesAudit([
        'pl,wiosna,2026-07-01T08:00:00Z',
        'en,wiosna,2026-07-01T08:00:00Z',
        'de,wiosna,2026-07-01T08:00:00Z',
        'pl,Wiosna,2026-07-01T08:00:00Z',
    ]);

    expect(array_column($result['report']['rows'], 'result'))->toBe(['ok', 'date_mismatch', 'missing', 'missing']);
});

test('translations of an article in the trash are skipped', function () {
    $article = Article::factory()->create();
    blogDatesTranslation('pl', 'w-koszu', '2026-07-01T08:00:00Z', article: $article);
    $article->delete();

    expect(blogDatesAudit(['pl,w-koszu,2026-07-01T08:00:00Z'])['report']['rows'])->toBe([['line' => 2, 'result' => 'missing']]);
});

test('every result follows the order of the conditions', function () {
    blogDatesTranslation('pl', 'ok', '2026-07-01T08:00:00Z');
    blogDatesTranslation('pl', 'szkic', null, 'draft');
    blogDatesTranslation('pl', 'inna', '2026-07-01T08:00:00Z');
    blogDatesTranslation('pl', 'opublikowany-bez-daty', '2026-07-01T08:00:00Z')->forceFill(['published_at' => null])->save();

    $result = blogDatesAudit([
        'pl,brak,2026-07-01T08:00:00Z',
        'pl,ok,2026-07-01T08:00:00Z',
        'pl,szkic,2026-07-01T09:00:00Z',
        'pl,opublikowany-bez-daty,2026-07-01T08:00:00Z',
        'pl,inna,2026-07-01T08:00:01Z',
    ]);

    expect($result['code'])->toBe(1)
        ->and($result['report']['checked'])->toBe(5)
        ->and($result['report']['different'])->toBe(4)
        ->and(array_column($result['report']['rows'], 'result'))
        ->toBe(['missing', 'ok', 'unpublished', 'no_date', 'date_mismatch'])
        ->and(array_column($result['report']['rows'], 'line'))->toBe([2, 3, 4, 5, 6]);
});

test('a published translation without a stored date is no_date, not a mismatch', function () {
    blogDatesTranslation('pl', 'bez-daty', '2026-07-01T08:00:00Z')->forceFill(['published_at' => null])->save();

    $result = blogDatesAudit(['pl,bez-daty,1970-01-01T00:00:00Z']);

    expect($result['code'])->toBe(1)
        ->and($result['report']['rows'])->toBe([['line' => 2, 'result' => 'no_date']]);
});

test('an ambiguous key wins over the other conditions', function () {
    $matches = new Collection([
        new ArticleTranslation(['locale' => 'pl', 'slug' => 'dubel', 'status' => 'draft']),
        new ArticleTranslation(['locale' => 'pl', 'slug' => 'dubel', 'status' => 'published', 'published_at' => '2026-07-01 08:00:00']),
    ]);

    expect((new AuditBlogDates)->classify(gmmktime(9, 0, 0, 7, 1, 2026), $matches))->toBe('ambiguous');
});

test('a row without a date makes the whole audit an input error', function () {
    blogDatesTranslation('pl', 'ok', '2026-07-01T08:00:00Z');

    $code = Artisan::call('audit:blog-dates', ['file' => blogDatesAuditFile(['pl,ok,2026-07-01T08:00:00Z', 'pl,ok2,']), '--json' => true]);

    expect($code)->toBe(2)->and(Artisan::output())->not->toContain('checked');
});

test('several matches for one key are ambiguous and a single one is not', function () {
    $published = fn (): ArticleTranslation => new ArticleTranslation(['locale' => 'pl', 'slug' => 'dubel', 'status' => 'published', 'published_at' => '2026-07-01 08:00:00']);
    $instant = gmmktime(8, 0, 0, 7, 1, 2026);
    $audit = new AuditBlogDates;

    expect($audit->classify($instant, new Collection([$published(), $published()])))->toBe('ambiguous')
        ->and($audit->classify($instant, new Collection([$published()])))->toBe('ok')
        ->and($audit->classify($instant, new Collection))->toBe('missing')
        ->and($audit->classify($instant, null))->toBe('missing');
});

test('the text report lists the counts and every row in file order', function () {
    blogDatesTranslation('pl', 'ok', '2026-07-01T08:00:00Z');

    $code = Artisan::call('audit:blog-dates', ['file' => blogDatesAuditFile(['pl,ok,2026-07-01T08:00:00Z', 'pl,brak,2026-07-01T08:00:00Z'])]);

    expect($code)->toBe(1)
        ->and(Artisan::output())->toBe("Checked 2 row(s), 1 different.\nLine 2: ok\nLine 3: missing\n");
});

test('invalid input exits with 2 and prints no partial report', function () {
    blogDatesTranslation('pl', 'ok', '2026-07-01T08:00:00Z');

    $code = Artisan::call('audit:blog-dates', ['file' => blogDatesAuditFile(['pl,ok,2026-07-01T08:00:00Z', 'pl,zly,not-a-date']), '--json' => true]);

    expect($code)->toBe(2)->and(Artisan::output())->not->toContain('"rows"')->not->toContain('checked');
});

test('a database failure exits with 3 and hides connection and record details', function () {
    DB::connection()->beforeExecuting(function (string $query, array $bindings) {
        if (str_contains($query, 'article_translations')) {
            throw new QueryException('mysql', $query, $bindings, new PDOException('SQLSTATE[HY000] host=db.internal password=hunter2'));
        }
    });

    $code = Artisan::call('audit:blog-dates', ['file' => blogDatesAuditFile(['pl,sekretny-slug,2026-07-01T08:00:00Z'])]);

    expect($code)->toBe(3)
        ->and(Artisan::output())->toBe("The database check failed.\n");
});
