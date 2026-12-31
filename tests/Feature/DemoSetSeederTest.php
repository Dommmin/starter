<?php

use App\Enums\ContactFieldType;
use App\Models\ContactForm;
use App\Models\Faq;
use App\Models\Service;
use App\Services\Localization\LocalizationConfig;
use Database\Seeders\Demo\DemoSetSeeder;
use Database\Seeders\Demo\RichText;

/**
 * Exposes the protected methods of the base so a test can call them like a
 * set does from run().
 */
function demoSetSeeder(): DemoSetSeeder
{
    return new class extends DemoSetSeeder
    {
        protected function locales(): array
        {
            return ['en', 'pl'];
        }

        public function run(): void {}

        /** @param  list<array<string, mixed>>  $fields */
        public function form(string $key, array $title, array $fields): void
        {
            $this->contactForm($key, $title, $fields);
        }

        /** @param  list<array{0: string, 1: string}>  $items */
        public function questions(string $locale, array $items): void
        {
            $this->faqs($locale, $items);
        }

        /** @param  array<string, array<string, mixed>>  $versions */
        public function addService(int $position, array $versions): Service
        {
            return $this->service($position, $versions);
        }

        public function offer(string $set): ?string
        {
            return $this->offerUrl($set);
        }
    };
}

/** @return list<array<string, mixed>> */
function visitFields(): array
{
    return [
        [
            'key' => 'patient',
            'type' => ContactFieldType::Select,
            'required' => true,
            'label' => ['en' => 'Patient', 'pl' => 'Pacjent'],
            'options' => [
                ['value' => 'adult', 'label' => ['en' => 'Adult', 'pl' => 'Dorosły']],
                ['value' => 'child', 'label' => ['en' => 'Child', 'pl' => 'Dziecko']],
            ],
        ],
        [
            'key' => 'time',
            'type' => ContactFieldType::Text,
            'required' => false,
            'label' => ['en' => 'When suits you', 'pl' => 'Kiedy ci pasuje'],
            'options' => null,
        ],
    ];
}

test('a set form gets its fields in the given order and a second run keeps the administrator edits', function () {
    $seeder = demoSetSeeder();

    $seeder->form('visit', ['en' => 'Book a visit', 'pl' => 'Umów wizytę'], visitFields());

    $form = ContactForm::query()->where('key', 'visit')->firstOrFail();
    expect($form->enabled)->toBeTrue()
        ->and($form->title)->toBe(['en' => 'Book a visit', 'pl' => 'Umów wizytę'])
        ->and($form->fields()->orderBy('position')->pluck('key')->all())->toBe(['patient', 'time']);

    $form->update(['title' => ['en' => 'Changed in the panel', 'pl' => 'Zmieniono w panelu']]);
    $seeder->form('visit', ['en' => 'Book a visit', 'pl' => 'Umów wizytę'], [...visitFields(), [
        'key' => 'extra',
        'type' => ContactFieldType::Text,
        'required' => false,
        'label' => ['en' => 'Extra', 'pl' => 'Dodatkowe'],
        'options' => null,
    ]]);

    expect(ContactForm::query()->where('key', 'visit')->count())->toBe(1)
        ->and($form->fresh()->title['en'])->toBe('Changed in the panel')
        ->and($form->fields()->count())->toBe(2);
});

test('set questions are published, numbered from one, and a second run keeps the edited answer', function () {
    $seeder = demoSetSeeder();
    $items = [['Does it hurt?', 'Not if we can help it.'], ['How long is a visit?', 'About forty minutes.']];

    $seeder->questions('en', $items);

    $faqs = Faq::query()->where('locale', 'en')->orderBy('position')->get();
    expect($faqs->pluck('question')->all())->toBe(['Does it hurt?', 'How long is a visit?'])
        ->and($faqs->pluck('position')->all())->toBe([1, 2])
        ->and($faqs->every(fn (Faq $faq): bool => $faq->published))->toBeTrue();

    $faqs->first()->update(['answer' => 'Edited in the panel.']);
    $seeder->questions('en', $items);

    expect(Faq::query()->where('locale', 'en')->count())->toBe(2)
        ->and(Faq::query()->where('question', 'Does it hurt?')->value('answer'))->toBe('Edited in the panel.');
});

test('a service keeps its rich text body in the record and in the translation', function (string $default, string $recordSlug, string $translationSlug) {
    config(['localization.public_default' => $default]);
    app()->forgetInstance(LocalizationConfig::class);

    $en = RichText::doc(RichText::heading('Prices'), RichText::parameters(['Check-up' => '180 PLN']));
    $pl = RichText::doc(RichText::heading('Ceny'), RichText::parameters(['Przegląd' => '180 zł']));

    $service = demoSetSeeder()->addService(1, [
        'en' => ['slug' => 'check-up', 'name' => 'Check-up', 'description' => 'A short check.', 'body' => $en],
        'pl' => ['slug' => 'przeglad', 'name' => 'Przegląd', 'description' => 'Krótki przegląd.', 'body' => $pl],
    ]);

    $stored = Service::query()->with('translations')->findOrFail($service->id);
    $record = $default === 'en' ? $en : $pl;
    $translation = $default === 'en' ? $pl : $en;

    // MySQL reorders the keys of a JSON column, so compare without their order.
    expect($stored->slug)->toBe($recordSlug)
        ->and($stored->body)->toEqual($record)
        ->and($stored->translations)->toHaveCount(1)
        ->and($stored->translations->first()->slug)->toBe($translationSlug)
        ->and($stored->translations->first()->body)->toEqual($translation);
})->with([
    'default English' => ['en', 'check-up', 'przeglad'],
    'default Polish' => ['pl', 'przeglad', 'check-up'],
]);

test('the offer link names the set it was opened from and is absent without an address', function (?string $address, ?string $expected) {
    config(['demo.offer_url' => $address]);

    expect(demoSetSeeder()->offer('lexora'))->toBe($expected);
})->with([
    'plain address' => ['https://example.com/contact', 'https://example.com/contact?utm_source=demo&utm_campaign=lexora'],
    'address with a query' => ['https://example.com/contact?lang=pl', 'https://example.com/contact?lang=pl&utm_source=demo&utm_campaign=lexora'],
    'not set' => [null, null],
    'left empty in .env' => ['', null],
]);
