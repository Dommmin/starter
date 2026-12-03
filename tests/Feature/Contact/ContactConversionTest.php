<?php

use App\Http\Requests\Contact\StoreContactMessageRequest;
use App\Models\ContactForm;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Support\SessionKey;

beforeEach(function () {
    Queue::fake();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function conversionPayload(array $overrides = []): array
{
    return [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.test',
        'message' => 'I would like a quote.',
        'website' => '',
        'form_token' => StoreContactMessageRequest::issueFormToken(now()->subSeconds(10)),
        ...$overrides,
    ];
}

test('a stored submission flashes one conversion with only technical fields', function () {
    $this->from(route('home'))
        ->post(route('contact.store'), conversionPayload())
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('conversion.event', 'contact_form_submitted')
        ->assertInertiaFlash('conversion.form', ContactForm::DEFAULT_KEY)
        ->assertInertiaFlash('conversion.locale', 'en');

    $conversion = session(SessionKey::FLASH_DATA)['conversion'];

    expect($conversion)->toBeArray()
        ->and(array_keys($conversion))->toEqualCanonicalizing(['event', 'id', 'form', 'locale'])
        ->and(Str::isUuid($conversion['id']))->toBeTrue()
        ->and(json_encode($conversion))->not->toContain('ada@example.test')
        ->and(json_encode($conversion))->not->toContain('Ada Lovelace');
});

test('every stored submission gets its own conversion id', function () {
    $this->post(route('contact.store'), conversionPayload());
    $first = session(SessionKey::FLASH_DATA)['conversion']['id'];
    $this->post(route('contact.store'), conversionPayload(['email' => 'bob@example.test']));
    $second = session(SessionKey::FLASH_DATA)['conversion']['id'];

    expect($first)->not->toBe($second);
});

test('a submission from a prefixed locale reports that locale', function () {
    $this->post(route('localized.contact.store', ['locale' => 'de']), conversionPayload())
        ->assertInertiaFlash('conversion.locale', 'de');
});

test('a rejected submission flashes no conversion', function () {
    $this->post(route('contact.store'), conversionPayload(['email' => 'not-an-email']))
        ->assertSessionHasErrors('email')
        ->assertInertiaFlashMissing('conversion');
});

test('a submission discarded as spam flashes no conversion', function () {
    $this->post(route('contact.store'), conversionPayload(['website' => 'https://spam.example']))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlashMissing('conversion');
});
