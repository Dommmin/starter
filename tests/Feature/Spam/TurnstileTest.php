<?php

use App\Http\Requests\Contact\StoreContactMessageRequest;
use App\Models\ContactMessage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function turnstileContactPayload(array $overrides = []): array
{
    return [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.test',
        'message' => 'Hello there, I would like to know more.',
        'website' => '',
        'form_token' => StoreContactMessageRequest::issueFormToken(now()->subSeconds(10)),
        ...$overrides,
    ];
}

function enableTurnstile(): void
{
    config(['services.turnstile.site_key' => '1x00000000000000000000AA', 'services.turnstile.secret_key' => 'secret-key']);
}

test('without keys the forms need no token and Cloudflare is never called', function () {
    Http::fake();
    $this->post(route('contact.store'), turnstileContactPayload())->assertSessionHasNoErrors();

    expect(ContactMessage::query()->count())->toBe(1);
    Http::assertNothingSent();

    $this->get('/')->assertInertia(fn (Assert $page) => $page->missing('turnstileSiteKey'));
});

test('a form without a token is refused and nothing is stored', function () {
    enableTurnstile();

    $this->post(route('contact.store'), turnstileContactPayload())
        ->assertSessionHasErrors(['turnstile_token' => __('public.spam.required')]);

    expect(ContactMessage::query()->count())->toBe(0);
    Http::assertNothingSent();
});

test('a token Cloudflare confirms lets the message through, checked with the secret and the address', function () {
    enableTurnstile();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

    $this->post(route('contact.store'), turnstileContactPayload(['turnstile_token' => 'good-token']))
        ->assertSessionHasNoErrors();

    expect(ContactMessage::query()->count())->toBe(1);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
        && $request['secret'] === 'secret-key'
        && $request['response'] === 'good-token');
});

test('a rejected token refuses the message', function () {
    enableTurnstile();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);

    $this->post(route('contact.store'), turnstileContactPayload(['turnstile_token' => 'bad-token']))
        ->assertSessionHasErrors(['turnstile_token' => __('public.spam.failed')]);

    expect(ContactMessage::query()->count())->toBe(0);
});

test('an unreachable or failing Cloudflare refuses the message with its own error', function (Closure $response) {
    enableTurnstile();
    Http::fake(['challenges.cloudflare.com/*' => $response]);

    $this->post(route('contact.store'), turnstileContactPayload(['turnstile_token' => 'any-token']))
        ->assertSessionHasErrors(['turnstile_token' => __('public.spam.unavailable')]);

    expect(ContactMessage::query()->count())->toBe(0);
})->with([
    'timeout' => [fn () => throw new ConnectionException('timeout')],
    'server error' => [fn () => Http::response('', 503)],
]);

test('the newsletter form asks for the token too', function () {
    Http::fake();
    enableTurnstile();
    config(['newsletter.mailerlite.api_key' => 'k', 'newsletter.mailerlite.group_id' => '1']);

    $this->post(route('newsletter.store'), ['newsletter_email' => 'reader@example.com', 'newsletter_consent' => true, 'website' => ''])
        ->assertSessionHasErrors('turnstile_token');
});

test('the public pages get the site key and the policy opens the challenge host only while it is on', function () {
    $off = $this->get('/');
    expect($off->headers->get('Content-Security-Policy') ?? $off->headers->get('Content-Security-Policy-Report-Only'))
        ->not->toContain('challenges.cloudflare.com');

    enableTurnstile();

    $on = $this->get('/');
    $on->assertInertia(fn (Assert $page) => $page->where('turnstileSiteKey', '1x00000000000000000000AA'));
    expect($on->headers->get('Content-Security-Policy') ?? $on->headers->get('Content-Security-Policy-Report-Only'))
        ->toContain('script-src')->toContain('challenges.cloudflare.com')
        ->and($on->getContent())->not->toContain('secret-key');
});
