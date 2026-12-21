<?php

use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\SaveArticleDraftTool;
use App\Ai\Tools\Chat\SaveFaqDraftTool;
use App\Ai\Tools\Chat\SavePageDraftTool;
use App\Ai\Tools\Chat\SaveServiceDraftTool;
use App\Models\ChangeSet;
use App\Models\Faq;
use App\Models\Page;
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
    'html attribute' => '<img src="/storage/2026/12/123-456-789.jpg" alt="x">',
]);

test('reads the text of an html body', function () {
    expect(UnverifiedFacts::scan('<p>Kod: <strong>90-000</strong></p>', new SiteSetting, []))->toBe(['90-000']);
});

/**
 * @return array{0: ChatToolContext, 1: string}
 */
function warningContext(): array
{
    $user = User::factory()->admin()->create();

    return [new ChatToolContext($user, ChangeSet::factory()->create(['user_id' => $user->id]), 'en'), 'Uwaga: w treści są dane, których nie ma w ustawieniach: 90-000. Zamień je na [DO UZUPEŁNIENIA] albo zapytaj osobę.'];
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
        ->and($output['message'])->toEndWith('albo zapytaj osobę.')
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
