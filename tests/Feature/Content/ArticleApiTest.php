<?php

use App\Enums\AuditAction;
use App\Enums\PublicationStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\ArticleTranslation;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use App\Services\Localization\LocalizationManager;
use App\Services\Localization\LocalizedUrlGenerator;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    config([
        'modules.article_api' => true,
        'fortify.require_two_factor_for_admin' => true,
        'localization.public_locales' => ['pl', 'en'],
        'localization.public_default' => 'pl',
    ]);
    app()->forgetInstance(LocalizationConfig::class);
    app()->forgetInstance(LocalizationManager::class);
    app()->forgetInstance(LocalizedUrlGenerator::class);
});

function articleFile(array $front = [], string $body = 'Treść wpisu.'): UploadedFile
{
    $front += ['title' => 'Mój wpis', 'slug' => 'moj-wpis'];
    $yaml = '';

    foreach ($front as $key => $value) {
        $yaml .= "{$key}: {$value}\n";
    }

    return UploadedFile::fake()->createWithContent('post.md', "---\n{$yaml}---\n\n{$body}\n");
}

function apiAuthor(UserRole $role = UserRole::Admin, array $attributes = []): User
{
    $user = User::factory()->create($attributes + ['two_factor_confirmed_at' => now()]);
    $user->assignRole($role->value);

    return $user;
}

function apiToken(?User $user = null, array $abilities = ['articles:write']): string
{
    return ($user ?? apiAuthor())->createToken('test', $abilities)->plainTextToken;
}

function sendArticle(array $files, ?string $token): TestResponse
{
    app('auth')->forgetGuards();

    return test()->post('/api/v1/articles', $files, [
        'Accept' => 'application/json',
        ...($token === null ? [] : ['Authorization' => "Bearer {$token}"]),
    ]);
}

it('refuses a request without a token', function (): void {
    sendArticle(['pl' => articleFile()], null)->assertUnauthorized();

    expect(Article::query()->count())->toBe(0);
});

it('answers 404 while the module is off', function (): void {
    config(['modules.article_api' => false]);

    sendArticle(['pl' => articleFile()], apiToken())->assertNotFound();

    expect(Article::query()->count())->toBe(0);
});

it('refuses a token or an account that may not write articles', function (Closure $token): void {
    sendArticle(['pl' => articleFile()], $token())->assertForbidden();

    expect(Article::query()->count())->toBe(0);
})->with([
    'token without the ability' => [fn () => apiToken(abilities: ['other'])],
    'viewer' => [fn () => apiToken(apiAuthor(UserRole::Viewer))],
    'account without two-factor' => [fn () => apiToken(apiAuthor(attributes: ['two_factor_confirmed_at' => null]))],
    'unverified account' => [fn () => apiToken(apiAuthor(attributes: ['email_verified_at' => null]))],
]);

it('refuses to publish or schedule with a draft token', function (array $front): void {
    sendArticle(['pl' => articleFile($front)], apiToken())->assertForbidden();

    expect(Article::query()->count())->toBe(0);
})->with([
    'now' => [['status' => 'published']],
    'later' => [['status' => 'published', 'published_on' => '2099-01-01']],
]);

it('does not let a draft token change a scheduled article', function (): void {
    $author = apiAuthor();
    sendArticle(['pl' => articleFile(['status' => 'published', 'published_on' => '2099-01-01'])], apiToken($author, ['articles:write', 'articles:publish']))->assertCreated();

    sendArticle(['pl' => articleFile(['title' => 'Podmiana', 'status' => 'draft'])], apiToken($author))->assertForbidden();
    sendArticle(['en' => articleFile(['title' => 'Swap']), 'pl' => articleFile(['title' => 'Podmiana'])], apiToken($author))->assertForbidden();

    expect(ArticleTranslation::query()->sole()->title)->toBe('Mój wpis');
});

it('creates a draft with both languages, tags and series', function (): void {
    $series = ArticleSeries::query()->create(['name' => ['pl' => 'Seria', 'en' => 'Series']]);

    sendArticle([
        'pl' => articleFile(['tags' => '[Laravel, CI]', 'series' => 'Seria', 'series_part' => 2, 'excerpt' => 'Zajawka']),
        'en' => articleFile(['title' => 'My post', 'slug' => 'my-post'], 'Post body.'),
    ], apiToken())->assertCreated()->assertJsonPath('data.translations.pl.status', 'draft');

    $article = Article::query()->sole();
    $translations = $article->translations()->get()->keyBy('locale');

    expect($translations['pl']->body_markdown)->toBe('Treść wpisu.')
        ->and($translations['pl']->excerpt)->toBe('Zajawka')
        ->and($translations['pl']->status)->toBe(PublicationStatus::Draft)
        ->and($translations['en']->slug)->toBe('my-post')
        ->and($article->tags()->pluck('slug')->sort()->values()->all())->toBe(['ci', 'laravel'])
        ->and($article->series_id)->toBe($series->id)
        ->and($article->series_part)->toBe(2)
        ->and(AuditLog::query()->where('action', AuditAction::ArticleCreated)->count())->toBe(1);
});

it('schedules a publication with a publishing token', function (): void {
    $day = now()->addWeek()->toDateString();

    sendArticle(['pl' => articleFile(['status' => 'published', 'published_on' => $day])], apiToken(abilities: ['articles:write', 'articles:publish']))->assertCreated();

    expect(ArticleTranslation::query()->sole()->published_at?->toDateString())->toBe($day);
    $this->get('/articles/moj-wpis')->assertNotFound();

    $this->travelTo(now()->addWeeks(2));
    $this->get('/articles/moj-wpis')->assertOk();
});

it('updates an unpublished article and keeps what the files do not carry', function (): void {
    $token = apiToken();
    sendArticle(['pl' => articleFile(['tags' => '[CI]']), 'en' => articleFile(['title' => 'My post', 'slug' => 'my-post'])], $token)->assertCreated();
    ArticleTranslation::query()->where('locale', 'pl')->update(['seo_title' => 'Z panelu']);

    sendArticle(['pl' => articleFile(['title' => 'Nowy tytuł'])], $token)->assertOk();

    $translations = Article::query()->sole()->translations()->get()->keyBy('locale');

    expect($translations['pl']->title)->toBe('Nowy tytuł')
        ->and($translations['pl']->seo_title)->toBe('Z panelu')
        ->and($translations)->toHaveKey('en')
        ->and(Article::query()->sole()->tags()->count())->toBe(1);
});

it('does not change an article that visitors can already read', function (): void {
    $token = apiToken(abilities: ['articles:write', 'articles:publish']);
    sendArticle(['pl' => articleFile(['status' => 'published'])], $token)->assertCreated();

    sendArticle(['pl' => articleFile(['title' => 'Podmiana'])], $token)->assertConflict();

    expect(ArticleTranslation::query()->sole()->title)->toBe('Mój wpis');
});

it('rejects invalid files without saving anything', function (Closure $files, string $error): void {
    sendArticle($files(), apiToken())->assertUnprocessable()->assertJsonValidationErrors($error);

    expect(Article::query()->count())->toBe(0);
})->with([
    'no default language' => [fn () => ['en' => articleFile()], 'pl'],
    'no title' => [fn () => ['pl' => articleFile(['title' => '""'])], 'translations.pl.title'],
    'broken header' => [fn () => ['pl' => articleFile(['title' => '"niedomknięty'])], 'pl'],
    'no header' => [fn () => ['pl' => UploadedFile::fake()->createWithContent('a.md', 'sama treść')], 'translations.pl.title'],
    'slug as a list' => [fn () => ['pl' => articleFile(['slug' => '[a, b]'])], 'pl'],
    'nested tags through aliases' => [fn () => ['pl' => articleFile(['x' => '&a [b, b]', 'tags' => '[*a, *a]'])], 'pl'],
    'unknown series' => [fn () => ['pl' => articleFile(['series' => 'Nie ma', 'series_part' => 1])], 'series'],
]);

it('refuses writes on the public demo', function (): void {
    config(['demo.enabled' => true]);

    sendArticle(['pl' => articleFile()], apiToken())->assertForbidden();

    expect(Article::query()->count())->toBe(0);
});

it('issues tokens from the server and revokes them, with an audit trail', function (): void {
    $user = apiAuthor(UserRole::Editor, ['email' => 'author@example.test']);

    $this->artisan('content-api:token', ['email' => 'author@example.test'])->assertSuccessful();
    expect($user->tokens()->sole()->abilities)->toBe(['articles:write'])
        ->and($user->tokens()->sole()->expires_at?->isFuture())->toBeTrue();

    $this->artisan('content-api:token', ['email' => 'author@example.test', '--publish' => true])->assertSuccessful();
    expect($user->tokens()->latest('id')->first()->abilities)->toBe(['articles:write', 'articles:publish']);

    $this->artisan('content-api:revoke', ['email' => 'author@example.test'])->assertSuccessful();

    expect($user->tokens()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', AuditAction::ApiTokenIssued)->count())->toBe(2)
        ->and(AuditLog::query()->where('action', AuditAction::ApiTokenRevoked)->count())->toBe(1);
});

it('does not issue a token to an account that cannot write articles', function (): void {
    $user = apiAuthor(UserRole::Viewer, ['email' => 'reader@example.test']);

    $this->artisan('content-api:token', ['email' => 'reader@example.test'])->assertFailed();

    expect($user->tokens()->count())->toBe(0);
});

it('removes the tokens of a deleted account', function (): void {
    $user = apiAuthor();
    $token = apiToken($user);
    $user->delete();

    sendArticle(['pl' => articleFile()], $token)->assertUnauthorized();

    expect($user->tokens()->count())->toBe(0);
});

it('lists articles, tags and series, drafts included', function (): void {
    $series = ArticleSeries::query()->create(['name' => ['pl' => 'Seria', 'en' => 'Series']]);
    $token = apiToken();
    sendArticle(['pl' => articleFile(['tags' => '[CI]', 'series' => 'Seria', 'series_part' => 2])], $token)->assertCreated();
    app('auth')->forgetGuards();

    $this->getJson('/api/v1/articles', ['Authorization' => "Bearer {$token}"])
        ->assertOk()
        ->assertJsonPath('data.0.translations.pl.slug', 'moj-wpis')
        ->assertJsonPath('data.0.translations.pl.status', 'draft')
        ->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/tags', ['Authorization' => "Bearer {$token}"])->assertOk()->assertJsonPath('data.0.slug', 'ci');
    $this->getJson('/api/v1/series', ['Authorization' => "Bearer {$token}"])
        ->assertOk()
        ->assertJsonPath('data.0.name.pl', 'Seria')
        ->assertJsonPath('data.0.taken_parts', [2]);
});

it('refuses the lists without a token or panel access', function (string $path): void {
    $this->getJson($path)->assertUnauthorized();
    app('auth')->forgetGuards();

    $this->getJson($path, ['Authorization' => 'Bearer '.apiToken(apiAuthor(attributes: ['two_factor_confirmed_at' => null]))])
        ->assertForbidden();
})->with(['/api/v1/articles', '/api/v1/tags', '/api/v1/series']);
