<?php

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\SearchConsoleSetting;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false, 'inertia.ssr.enabled' => false]);
    Http::preventStrayRequests();
});

function searchStatsAdmin(): User
{
    $admin = User::factory()->admin()->create();
    test()->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

    return $admin;
}

/**
 * A key pair generated for the test; nothing outside it accepts the key.
 */
function syntheticPrivateKey(): string
{
    static $pem = null;

    if ($pem === null) {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $pem);
    }

    return $pem;
}

/**
 * @param  array<string, mixed>  $override
 */
function serviceAccountJson(array $override = []): string
{
    return (string) json_encode([
        'type' => 'service_account',
        'client_email' => 'reports@example-project.iam.gserviceaccount.com',
        'private_key' => syntheticPrivateKey(),
        'token_uri' => 'https://attacker.example/token',
        ...$override,
    ]);
}

function connectedSearchConsole(): SearchConsoleSetting
{
    return SearchConsoleSetting::factory()->create(['private_key' => syntheticPrivateKey()]);
}

test('an administrator connects Search Console; the key is stored encrypted, audited without its value', function () {
    searchStatsAdmin();

    $this->put(route('admin.search-stats.connection.update'), [
        'site_url' => 'sc-domain:example.com',
        'service_account' => serviceAccountJson(),
    ])->assertRedirect(route('admin.search-stats.index'))->assertSessionHasNoErrors();

    $setting = SearchConsoleSetting::query()->sole();
    expect($setting->private_key)->toBe(syntheticPrivateKey())
        ->and(DB::table('search_console_settings')->value('private_key'))->not->toContain('PRIVATE KEY')
        ->and($setting->toArray())->not->toHaveKey('private_key');

    $audit = AuditLog::query()->sole();
    expect($audit->action)->toBe(AuditAction::SearchConsoleUpdated)
        ->and($audit->changes['private_key'])->toBe(['redacted' => true])
        ->and(json_encode($audit->changes))->not->toContain('PRIVATE KEY');
});

test('the property address can change without pasting the key again', function () {
    searchStatsAdmin();
    connectedSearchConsole();

    $this->put(route('admin.search-stats.connection.update'), [
        'site_url' => 'https://example.com/',
        'service_account' => '',
    ])->assertSessionHasNoErrors();

    expect(SearchConsoleSetting::query()->sole())
        ->site_url->toBe('https://example.com/')
        ->private_key->toBe(syntheticPrivateKey());
});

test('a wrong key file or address is refused and the pasted key is not kept in the session', function (array $input, string $field) {
    searchStatsAdmin();

    $this->put(route('admin.search-stats.connection.update'), [
        'site_url' => 'sc-domain:example.com',
        'service_account' => serviceAccountJson(),
        ...$input,
    ])->assertSessionHasErrors($field);

    expect(SearchConsoleSetting::query()->exists())->toBeFalse()
        ->and(session()->getOldInput())->not->toHaveKey('service_account');
})->with([
    'not a key file' => [['service_account' => '{"type":"authorized_user"}'], 'service_account'],
    'foreign account address' => [['service_account' => '{"type":"service_account","client_email":"someone@example.com","private_key":"x"}'], 'service_account'],
    'no key at all' => [['service_account' => ''], 'service_account'],
    'address with a query' => [['site_url' => 'https://example.com/?a=1'], 'site_url'],
]);

test('only an administrator with a confirmed password may change the connection', function () {
    connectedSearchConsole();

    $this->actingAs(User::factory()->editor()->create())
        ->delete(route('admin.search-stats.connection.destroy'))
        ->assertForbidden();

    $this->actingAs(User::factory()->admin()->create())
        ->delete(route('admin.search-stats.connection.destroy'))
        ->assertRedirect(route('password.confirm'));

    expect(SearchConsoleSetting::query()->exists())->toBeTrue()
        ->and(AuditLog::query()->exists())->toBeFalse();
});

test('disconnecting deletes the stored key', function () {
    searchStatsAdmin();
    connectedSearchConsole();

    $this->delete(route('admin.search-stats.connection.destroy'))
        ->assertRedirect(route('admin.search-stats.index'));

    expect(SearchConsoleSetting::query()->exists())->toBeFalse()
        ->and(AuditLog::query()->sole()->action)->toBe(AuditAction::SearchConsoleUpdated);
});

test('without a connection the screen asks Google nothing', function () {
    searchStatsAdmin();

    $this->get(route('admin.search-stats.index'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/search/index')
        ->where('connection.connected', false)
        ->where('report', null));
});

test('the deferred report signs in at the fixed Google address and is cached', function () {
    $this->actingAs(User::factory()->editor()->create());
    connectedSearchConsole();
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'synthetic-token']),
        'www.googleapis.com/*' => Http::response(['rows' => [
            ['keys' => ['laravel starter'], 'clicks' => 12, 'impressions' => 300, 'ctr' => 0.04, 'position' => 7.5],
        ]]),
    ]);

    $load = fn () => $this->get(route('admin.search-stats.index'))->assertInertia(fn (Assert $page) => $page
        ->where('connection.clientEmail', null)
        ->missing('report')
        ->loadDeferredProps(fn (Assert $deferred) => $deferred
            ->where('report.error', null)
            ->where('report.clicks', 12)
            ->where('report.queries.0.key', 'laravel starter')));

    $load();
    $load();

    Http::assertSentCount(4);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/sites/sc-domain%3Aexample.com/searchAnalytics/query'));
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'attacker.example'));
});

test('a refusal from Google becomes a named error', function (int $tokenStatus, int $apiStatus, string $error) {
    searchStatsAdmin();
    connectedSearchConsole();
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'synthetic-token'], $tokenStatus),
        'www.googleapis.com/*' => Http::response([], $apiStatus),
    ]);

    $this->get(route('admin.search-stats.index'))->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $deferred) => $deferred->where('report.error', $error)));
})->with([
    'refused key' => [400, 200, 'credentials'],
    'no access to the property' => [200, 403, 'access'],
    'Google down' => [200, 503, 'unavailable'],
]);
