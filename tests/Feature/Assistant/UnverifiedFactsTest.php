<?php

use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\SaveArticleDraftTool;
use App\Ai\Tools\Chat\SaveFaqDraftTool;
use App\Ai\Tools\Chat\SavePageDraftTool;
use App\Ai\Tools\Chat\SaveServiceDraftTool;
use App\Enums\PublicationStatus;
use App\Models\ChangeSet;
use App\Models\Faq;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use App\Support\Assistant\UnverifiedFacts;
use Laravel\Ai\Tools\Request;

test('reports a postal code that no setting holds', function () {
    expect(UnverifiedFacts::scan('Biuro: ul. Długa 1, 90-000 Łódź', new SiteSetting, []))->toBe(['90-000']);
});

test('does not report values held by the live settings, compared loosely', function () {
    $live = SiteSetting::factory()->create([
        'contact_email' => 'Biuro@Firma.pl',
        'contact_phone' => '+48 600 123 456',
        'postal_code' => '00-950',
        'address_line' => 'ul. Długa 1',
    ]);

    $text = 'Pisz na biuro@firma.PL lub zadzwoń: 600-123-456, 00-950 Warszawa.';

    expect(UnverifiedFacts::scan($text, $live, []))->toBe([]);
});

test('does not report values held by the proposal of the current set', function () {
    $proposal = ['postal_code' => '90-000', 'contact_phone' => '(22) 123-45-67', 'contact_email' => 'x@y.pl'];

    expect(UnverifiedFacts::scan('90-000 oraz 22 123 45 67 oraz x@y.pl', new SiteSetting, $proposal))->toBe([]);
});

test('reports an unknown e-mail and phone number once each', function () {
    $found = UnverifiedFacts::scan('Napisz: jan@nowa.pl, jan@nowa.pl, tel. +48 501 222 333', new SiteSetting, []);

    expect($found)->toBe(['jan@nowa.pl', '+48 501 222 333']);
});

test('ignores years, prices, dates, ids, urls and short numbers', function (string $text) {
    expect(UnverifiedFacts::scan($text, new SiteSetting, []))->toBe([]);
})->with([
    'year range' => 'Działamy w latach 2015-2026.',
    'iso date' => 'Wydarzenie 2026-12-21 10:30 w sali.',
    'dotted date' => 'Termin: 21.12.2026 oraz 01/02/2027.',
    'price' => 'Cena: 10 000 000 zł, rata 1 200 zł.',
    'plain long id' => 'Zamówienie numer 123456789012.',
    'url with digits' => 'Zobacz https://example.com/a/123-456-789/x?id=600123456 i www.example.com/22-123-45-67.',
    'short phone' => 'Dzwoń 123-456.',
    'isbn' => 'ISBN 978-83-123-4567-8 w księgarni.',
    'nip' => 'NIP 123-456-78-90 firmy.',
    'year list' => 'Edycje 2023 2024 2025 za nami.',
    'inline code' => 'Użyj `600 123 456` jako przykładu.',
    'fenced code' => "Przykład:\n```\n+48 501 222 333 jan@x.pl 90-000\n```\nkoniec",
    'html attribute' => '<img src="/storage/2026/12/123-456-789.jpg" alt="x">',
]);

test('a live phone without separators is known and the same number in the text is not reported', function () {
    $live = SiteSetting::factory()->create(['contact_phone' => '600123456']);

    expect(UnverifiedFacts::scan('Zadzwoń: 600 123 456 lub +48 600 123 456', $live, []))->toBe([]);
});

test('still detects real phone shapes', function (string $text, string $expected) {
    expect(UnverifiedFacts::scan($text, new SiteSetting, []))->toBe([$expected]);
})->with([
    'international' => ['Tel. +48 600 000 000', '+48 600 000 000'],
    'mobile' => ['Dzwoń 600 000 000.', '600 000 000'],
    'landline' => ['Biuro: 42 123 45 67', '42 123 45 67'],
    'tel prefix' => ['tel:+48600123456', '+48600123456'],
]);

test('reads mailto and tel links of an html body', function () {
    expect(UnverifiedFacts::scan('<a href="mailto:a@b.pl">x</a> <a href="tel:+48 501 222 333">y</a>', new SiteSetting, []))
        ->toBe(['a@b.pl', '+48 501 222 333']);
});

test('reads the text of an html body', function () {
    expect(UnverifiedFacts::scan('<p>Kod: <strong>90-000</strong></p>', new SiteSetting, []))->toBe(['90-000']);
});

/**
 * @return array{0: ChatToolContext, 1: string}
 */
function warningContext(): array
{
    $user = User::factory()->admin()->create();

    return [new ChatToolContext($user, ChangeSet::factory()->create(['user_id' => $user->id]), 'en'), 'Uwaga: w treści są dane, których nie ma jeszcze w ustawieniach: 90-000. Jeśli podała je osoba, najpierw zapisz je w save_site_settings; w przeciwnym razie zamień je na [DO UZUPEŁNIENIA].'];
}

/**
 * @param  array<string, mixed>  $arguments
 * @return array<string, mixed>
 */
function warnedSave(object $tool, array $arguments): array
{
    return json_decode((string) $tool->handle(new Request($arguments)), true, flags: JSON_THROW_ON_ERROR);
}

test('a page save warns about an unverified postal code and still saves', function () {
    [$context, $sentence] = warningContext();

    $output = warnedSave(new SavePageDraftTool($context), ['title' => 'Kontakt', 'body_markdown' => 'Adres: 90-000 Łódź']);

    expect($output['status'])->toBe('saved')
        ->and($output['message'])->toContain($sentence)
        ->and($output['message'])->toEndWith('na [DO UZUPEŁNIENIA].')
        ->and(Page::query()->findOrFail($output['id']))->not->toBeNull();
});

test('an article save warns about an unverified e-mail and still saves', function () {
    [$context] = warningContext();

    $output = warnedSave(new SaveArticleDraftTool($context), ['title' => 'Wpis', 'body_markdown' => 'Pisz: ktos@nieznany.pl']);

    expect($output['status'])->toBe('saved')
        ->and($output['message'])->toContain('ktos@nieznany.pl')
        ->and($context->set->entries()->count())->toBe(1);
});

test('a service save warns about an unverified phone number and still saves', function () {
    [$context] = warningContext();

    $output = warnedSave(new SaveServiceDraftTool($context), ['name' => 'Usługa', 'description' => 'Zadzwoń: +48 501 222 333']);

    expect($output['status'])->toBe('saved')
        ->and($output['message'])->toContain('+48 501 222 333')
        ->and($context->set->entries()->count())->toBe(1);
});

test('a faq save warns about an unverified postal code and still saves', function () {
    [$context, $sentence] = warningContext();

    $output = warnedSave(new SaveFaqDraftTool($context), ['question' => 'Gdzie jesteście?', 'answer' => 'W Łodzi, 90-000.']);

    expect($output['status'])->toBe('saved')
        ->and($output['message'])->toContain($sentence)
        ->and(Faq::query()->findOrFail($output['id'])->published)->toBeFalse();
});

test('no warning when the settings proposal of the same set holds the value', function () {
    [$context] = warningContext();
    $settings = SiteSetting::factory()->create();
    app(ChangeRecorder::class)->propose($context->set, $settings, ['postal_code' => '90-000']);

    $output = warnedSave(new SaveFaqDraftTool($context), ['question' => 'Gdzie?', 'answer' => 'Kod 90-000.']);

    expect($output['status'])->toBe('saved')
        ->and($output['message'])->not->toContain('Uwaga');
});

test('no warning when the text holds nothing to verify', function () {
    [$context] = warningContext();

    $output = warnedSave(new SaveFaqDraftTool($context), ['question' => 'Czy działacie od 2015?', 'answer' => 'Tak, od 2015-2026.']);

    expect($output['message'])->not->toContain('Uwaga');
});

test('a page change and a working copy warn too', function () {
    [$context] = warningContext();
    $draft = Page::factory()->create();
    PageTranslation::factory()->for($draft)->draft()->create(['locale' => 'en', 'title' => 'Szkic', 'body_markdown' => 'x']);
    $live = Page::factory()->create();
    PageTranslation::factory()->for($live)->create(['locale' => 'en', 'title' => 'Opublikowana', 'body_markdown' => 'x', 'status' => PublicationStatus::Published, 'published_at' => now()->subDay()]);

    $change = warnedSave(new SavePageDraftTool($context), ['id' => $draft->id, 'title' => 'Szkic', 'body_markdown' => 'Kod 90-000']);
    $copy = warnedSave(new SavePageDraftTool($context), ['id' => $live->id, 'title' => 'Opublikowana', 'body_markdown' => 'Kod 91-111']);

    expect($change['status'])->toBe('saved')
        ->and($change['message'])->toContain('90-000')
        ->and($copy['status'])->toBe('saved')
        ->and($copy['message'])->toContain('91-111');
});

test('a live value that the proposal changes or clears is no longer verified', function () {
    $live = SiteSetting::factory()->create(['postal_code' => '90-123', 'contact_phone' => '+48 600 111 222', 'contact_email' => 'stary@starter.pl']);

    expect(UnverifiedFacts::scan('Kod 90-123, tel. 600 111 222, stary@starter.pl', $live, ['postal_code' => null, 'contact_phone' => '+48 700 000 000', 'contact_email' => 'nowy@klient.pl']))
        ->toBe(['stary@starter.pl', '600 111 222', '90-123']);
});

test('values of the stored text being edited are not reported', function () {
    expect(UnverifiedFacts::scan('Tel. 600 123 456, kod 90-000, nowy 501 222 333', new SiteSetting, [], 'Stary: 600 123 456 i 90-000'))
        ->toBe(['501 222 333']);
});

test('a working copy keeping an existing phone does not warn, a new unknown phone does', function () {
    [$context] = warningContext();
    $live = Page::factory()->create();
    PageTranslation::factory()->for($live)->create(['locale' => 'en', 'title' => 'Kontakt', 'body_markdown' => 'Tel. 600 123 456', 'status' => PublicationStatus::Published, 'published_at' => now()->subDay()]);

    $same = warnedSave(new SavePageDraftTool($context), ['id' => $live->id, 'title' => 'Kontakt', 'body_markdown' => 'Zadzwoń: 600 123 456']);
    $new = warnedSave(new SavePageDraftTool($context), ['id' => $live->id, 'title' => 'Kontakt', 'body_markdown' => 'Zadzwoń: 600 123 456 lub 501 222 333']);

    expect($same['status'])->toBe('saved')
        ->and($same['message'])->not->toContain('Uwaga')
        ->and($new['message'])->toContain('501 222 333')
        ->and($new['message'])->not->toContain('600 123 456');
});
