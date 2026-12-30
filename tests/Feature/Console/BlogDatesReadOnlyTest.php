<?php

use App\Models\Article;
use App\Models\ArticleTranslation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Creates 100 translations and the CSV lines checking them: a mix of
 * matching, shifted, draft, trashed and unknown rows.
 *
 * @return list<string>
 */
function blogDatesHundredLines(): array
{
    $lines = [];

    foreach (range(1, 100) as $i) {
        $article = Article::factory()->create();
        $translation = ArticleTranslation::factory()
            ->for($article)
            ->state(['locale' => 'pl', 'slug' => "artykul-{$i}"]);

        if ($i % 4 === 0) {
            $translation->draft()->create();
        } else {
            $translation->published(Carbon::parse('2026-07-01T08:00:00Z'))->create();
        }

        if ($i % 4 === 2) {
            $article->delete();
        }

        $lines[] = "pl,artykul-{$i},".($i % 3 === 0 ? '2026-07-01T09:00:00Z' : '2026-07-01T10:00:00+02:00');
    }

    return $lines;
}

function blogDatesRun(string $path): array
{
    return [Artisan::call('audit:blog-dates', ['file' => $path, '--json' => true]), Artisan::output()];
}

test('repeating the audit at a frozen time gives the same report and leaves the data untouched', function () {
    Carbon::setTestNow('2026-06-01T00:00:00Z');
    $path = tempnam(sys_get_temp_dir(), 'blog-dates-readonly-');
    file_put_contents($path, implode("\n", ['locale,slug,published_at', ...blogDatesHundredLines()])."\n");

    $before = [
        'articles' => DB::table('articles')->orderBy('id')->get()->all(),
        'translations' => DB::table('article_translations')->orderBy('id')->get()->all(),
    ];
    $writes = [];
    DB::listen(function ($query) use (&$writes): void {
        if (! str_starts_with(strtolower(ltrim($query->sql)), 'select')) {
            $writes[] = $query->sql;
        }
    });

    $first = blogDatesRun($path);
    $second = blogDatesRun($path);

    expect($first)->toBe($second)
        ->and($first[0])->toBe(1)
        ->and($writes)->toBe([])
        ->and(DB::table('articles')->orderBy('id')->get()->all())->toEqual($before['articles'])
        ->and(DB::table('article_translations')->orderBy('id')->get()->all())->toEqual($before['translations']);
});

test('records outside the file do not change the result', function () {
    Carbon::setTestNow('2026-06-01T00:00:00Z');
    $path = tempnam(sys_get_temp_dir(), 'blog-dates-readonly-');
    file_put_contents($path, implode("\n", ['locale,slug,published_at', ...blogDatesHundredLines()])."\n");

    $alone = blogDatesRun($path);

    foreach (range(1, 20) as $i) {
        ArticleTranslation::factory()->for(Article::factory()->create())
            ->published(Carbon::parse('2026-07-05T08:00:00Z'))
            ->create(['locale' => 'pl', 'slug' => "poza-plikiem-{$i}"]);
    }

    expect(blogDatesRun($path))->toBe($alone);
});

test('checking 100 translations uses at most five domain queries and none per row', function () {
    Carbon::setTestNow('2026-06-01T00:00:00Z');
    $path = tempnam(sys_get_temp_dir(), 'blog-dates-readonly-');
    file_put_contents($path, implode("\n", ['locale,slug,published_at', ...blogDatesHundredLines()])."\n");

    DB::flushQueryLog();
    DB::enableQueryLog();
    blogDatesRun($path);
    $domain = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'article'));
    DB::disableQueryLog();

    expect(count($domain))->toBeLessThanOrEqual(5)->toBe(1);
});
