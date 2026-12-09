<?php

use App\Enums\AuditAction;
use App\Http\Requests\Contact\StoreContactMessageRequest;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\AuditLog;
use App\Models\Comment;
use App\Models\ContactMessage;
use App\Models\TurnstileSetting;
use App\Models\User;
use App\Services\Turnstile\TurnstileVerifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

const SYNTHETIC_TURNSTILE_SECRET = 'synthetic-turnstile-secret';

beforeEach(function () {
    config([
        'fortify.require_two_factor_for_admin' => false,
        'modules.comments' => true,
        'newsletter.mailerlite.api_key' => 'test-key',
        'newsletter.mailerlite.group_id' => '42',
    ]);
    Queue::fake();
    Notification::fake();
});

function turnstileOn(): void
{
    TurnstileSetting::factory()->create(['secret_key' => SYNTHETIC_TURNSTILE_SECRET]);
    app(TurnstileVerifier::class)->forget();
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function turnstileContactPayload(array $overrides = []): array
{
    return [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.test',
        'message' => 'Hello, I would like to know more.',
        'website' => '',
        'form_token' => StoreContactMessageRequest::issueFormToken(now()->subSeconds(10)),
        ...$overrides,
    ];
}

function turnstileAdmin(): User
{
    $admin = User::factory()->admin()->create();
    test()->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

    return $admin;
}

// Administration

test('an administrator saves the keys, the secret is stored encrypted and audited without its value', function () {
    $admin = turnstileAdmin();

    $this->put(route('admin.system.turnstile.update'), ['site_key' => '1x00000000000000000000AA', 'secret_key' => SYNTHETIC_TURNSTILE_SECRET])
        ->assertRedirect(route('admin.system.index'))
        ->assertSessionHasNoErrors();

    $setting = TurnstileSetting::query()->sole();
    expect($setting->site_key)->toBe('1x00000000000000000000AA')
        ->and($setting->secret_key)->toBe(SYNTHETIC_TURNSTILE_SECRET)
        ->and($setting->updated_by)->toBe($admin->id)
        ->and(DB::table('turnstile_settings')->value('secret_key'))->not->toContain(SYNTHETIC_TURNSTILE_SECRET);

    $audit = AuditLog::query()->sole();
    expect($audit->action)->toBe(AuditAction::TurnstileSettingsUpdated)
        ->and($audit->changes)->toEqual([
            'site_key' => ['old' => null, 'new' => '1x00000000000000000000AA'],
            'secret_key' => ['redacted' => true],
        ])
        ->and(json_encode($audit->changes))->not->toContain(SYNTHETIC_TURNSTILE_SECRET);

    expect(app(TurnstileVerifier::class)->siteKey())->toBe('1x00000000000000000000AA');
});

test('an empty secret keeps the stored one, and one is required while none is stored', function () {
    turnstileAdmin();

    $this->put(route('admin.system.turnstile.update'), ['site_key' => 'abc', 'secret_key' => ''])
        ->assertSessionHasErrors('secret_key');
    expect(TurnstileSetting::query()->exists())->toBeFalse();

    TurnstileSetting::factory()->create(['secret_key' => SYNTHETIC_TURNSTILE_SECRET]);

    $this->put(route('admin.system.turnstile.update'), ['site_key' => 'new-site-key', 'secret_key' => ''])
        ->assertSessionHasNoErrors();

    $setting = TurnstileSetting::query()->sole();
    expect($setting->site_key)->toBe('new-site-key')
        ->and($setting->secret_key)->toBe(SYNTHETIC_TURNSTILE_SECRET);
});

test('a site key with markup is rejected', function () {
    turnstileAdmin();

    $this->put(route('admin.system.turnstile.update'), ['site_key' => '<script>', 'secret_key' => SYNTHETIC_TURNSTILE_SECRET])
        ->assertSessionHasErrors('site_key');

    expect(TurnstileSetting::query()->exists())->toBeFalse();
});

test('removing the keys turns Turnstile off and is audited', function () {
    turnstileOn();
    turnstileAdmin();

    expect(app(TurnstileVerifier::class)->isEnabled())->toBeTrue();

    $this->delete(route('admin.system.turnstile.destroy'))->assertRedirect(route('admin.system.index'));

    $setting = TurnstileSetting::query()->sole();
    expect($setting->site_key)->toBeNull()
        ->and($setting->secret_key)->toBeNull()
        ->and(app(TurnstileVerifier::class)->isEnabled())->toBeFalse()
        ->and(AuditLog::query()->sole()->changes)->toEqual([
            'site_key' => ['old' => '1x00000000000000000000AA', 'new' => null],
            'secret_key' => ['redacted' => true],
        ]);
});

test('saving requires a recently confirmed password', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->put(route('admin.system.turnstile.update'), ['site_key' => 'abc', 'secret_key' => SYNTHETIC_TURNSTILE_SECRET]);

    expect(TurnstileSetting::query()->exists())->toBeFalse();
});

test('editors cannot save or remove the keys', function () {
    $editor = User::factory()->editor()->create();
    $this->actingAs($editor)->withSession(['auth.password_confirmed_at' => time()]);

    $this->put(route('admin.system.turnstile.update'), ['site_key' => 'abc', 'secret_key' => SYNTHETIC_TURNSTILE_SECRET])
        ->assertForbidden();
    $this->delete(route('admin.system.turnstile.destroy'))->assertForbidden();

    expect(TurnstileSetting::query()->exists())->toBeFalse();
});

test('the System page says whether Turnstile is on and never sends the secret', function () {
    turnstileOn();
    turnstileAdmin();

    $response = $this->get(route('admin.system.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('turnstile.siteKey', '1x00000000000000000000AA')
            ->where('turnstile.hasSecret', true)
            ->where('turnstile.enabled', true));

    expect($response->getContent())->not->toContain(SYNTHETIC_TURNSTILE_SECRET);
});

// Public forms

test('while Turnstile is off nothing changes: no shared key, no Cloudflare request, no extra origin', function () {
    // CI builds the SSR bundle, so Inertia would call the render gateway over Http.
    config(['inertia.ssr.enabled' => false]);
    Http::preventStrayRequests();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->missing('turnstile'))
        ->assertHeader('Content-Security-Policy-Report-Only');

    expect($this->get(route('home'))->headers->get('Content-Security-Policy-Report-Only'))
        ->not->toContain('challenges.cloudflare.com');

    $this->post(route('contact.store'), turnstileContactPayload())->assertSessionHasNoErrors();

    expect(ContactMessage::query()->count())->toBe(1);
});

test('the public site key reaches the pages and the CSP allows Cloudflare only then', function () {
    turnstileOn();

    $response = $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('turnstile.siteKey', '1x00000000000000000000AA'));

    $csp = $response->headers->get('Content-Security-Policy-Report-Only');

    expect($csp)->toMatch('/script-src [^;]*https:\/\/challenges\.cloudflare\.com/')
        ->toMatch('/frame-src \'self\'[^;]*https:\/\/challenges\.cloudflare\.com/')
        ->toMatch('/connect-src [^;]*https:\/\/challenges\.cloudflare\.com/')
        ->and($response->getContent())->not->toContain(SYNTHETIC_TURNSTILE_SECRET);
});

test('a contact message without a token is a visible error and nothing is stored', function () {
    turnstileOn();
    Http::preventStrayRequests();

    $this->post(route('contact.store'), turnstileContactPayload())
        ->assertSessionHasErrors('turnstile_token');

    expect(ContactMessage::query()->count())->toBe(0);
});

test('a token Cloudflare confirms lets the message through, sending the secret and the address', function () {
    turnstileOn();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

    $this->post(route('contact.store'), turnstileContactPayload(['turnstile_token' => 'good-token']))
        ->assertSessionHasNoErrors();

    expect(ContactMessage::query()->count())->toBe(1);

    Http::assertSent(fn (Request $request): bool => $request->url() === TurnstileVerifier::VERIFY_URL
        && $request['secret'] === SYNTHETIC_TURNSTILE_SECRET
        && $request['response'] === 'good-token'
        && $request['remoteip'] === '127.0.0.1');
});

test('a token Cloudflare rejects gets the success answer of spam and stores nothing', function () {
    turnstileOn();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);

    $this->post(route('contact.store'), turnstileContactPayload(['turnstile_token' => 'bad-token']))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'success');

    expect(ContactMessage::query()->count())->toBe(0);
});

test('Cloudflare being unreachable or failing does not block the form', function (Closure $response) {
    turnstileOn();
    Http::fake(['challenges.cloudflare.com/*' => $response]);

    $this->post(route('contact.store'), turnstileContactPayload(['turnstile_token' => 'any-token']))
        ->assertSessionHasNoErrors();

    expect(ContactMessage::query()->count())->toBe(1);
})->with([
    'timeout' => fn (Request $request) => throw new ConnectionException('timeout'),
    'server error' => fn (Request $request) => Http::response([], 503),
    'unexpected body' => fn (Request $request) => Http::response('<html>', 200),
    'our secret refused' => fn (Request $request) => Http::response(['success' => false, 'error-codes' => ['invalid-input-secret']]),
    'internal error' => fn (Request $request) => Http::response(['success' => false, 'error-codes' => ['internal-error']]),
]);

test('answers a visitor can provoke with a forged token never open the check', function (string $code) {
    turnstileOn();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => [$code]])]);

    $this->post(route('contact.store'), turnstileContactPayload(['turnstile_token' => 'forged-token']))
        ->assertSessionHasNoErrors();

    expect(ContactMessage::query()->count())->toBe(0);
})->with(['bad-request', 'missing-input-response', 'invalid-input-response', 'timeout-or-duplicate']);

test('the honeypot and the timing check still apply with a valid token', function () {
    turnstileOn();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

    $this->post(route('contact.store'), turnstileContactPayload(['turnstile_token' => 'good-token', 'website' => 'https://spam.test']));
    $this->post(route('contact.store'), turnstileContactPayload([
        'turnstile_token' => 'good-token',
        'form_token' => StoreContactMessageRequest::issueFormToken(now()),
    ]));

    expect(ContactMessage::query()->count())->toBe(0);
});

test('the newsletter sign-up asks for the token and stores nothing for a rejected one', function () {
    turnstileOn();
    Http::fake([
        'challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']]),
        'connect.mailerlite.com/*' => Http::response(['data' => ['status' => 'unconfirmed']], 201),
    ]);
    $payload = ['newsletter_email' => 'reader@example.com', 'newsletter_consent' => true, 'website' => ''];

    $this->post(route('newsletter.store'), $payload)->assertSessionHasErrors('turnstile_token');

    $this->post(route('newsletter.store'), [...$payload, 'turnstile_token' => 'bad-token'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('public.newsletter.success')]);

    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'mailerlite'));
});

test('a confirmed token lets the newsletter sign-up reach the provider', function () {
    turnstileOn();
    Http::fake([
        'challenges.cloudflare.com/*' => Http::response(['success' => true]),
        'connect.mailerlite.com/*' => Http::response(['data' => ['status' => 'unconfirmed']], 201),
    ]);

    $this->post(route('newsletter.store'), [
        'newsletter_email' => 'reader@example.com',
        'newsletter_consent' => true,
        'website' => '',
        'turnstile_token' => 'good-token',
    ])->assertSessionHasNoErrors();

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'mailerlite'));
});

test('a comment needs a confirmed token and a rejected one is dropped like spam', function () {
    turnstileOn();
    $article = Article::factory()->create();
    ArticleTranslation::factory()->published()->for($article)->create(['locale' => 'en', 'slug' => 'hello']);
    $reader = User::factory()->create();
    Http::fake(['challenges.cloudflare.com/*' => Http::sequence()
        ->push(['success' => false, 'error-codes' => ['invalid-input-response']])
        ->push(['success' => true])]);

    $this->actingAs($reader)->post(route('comments.store', 'hello'), ['body' => 'A fine article.'])
        ->assertSessionHasErrors('turnstile_token');

    $this->actingAs($reader)->post(route('comments.store', 'hello'), ['body' => 'A fine article.', 'turnstile_token' => 'bad-token'])
        ->assertSessionHasNoErrors();
    expect(Comment::query()->count())->toBe(0);

    $this->actingAs($reader)->post(route('comments.store', 'hello'), ['body' => 'A fine article.', 'turnstile_token' => 'good-token'])
        ->assertSessionHasNoErrors();
    expect(Comment::query()->count())->toBe(1);
});
