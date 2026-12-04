<?php

use App\Enums\HomeSectionType;
use App\Http\Requests\Contact\StoreContactMessageRequest;
use App\Jobs\SendContactMessage;
use App\Models\ContactForm;
use App\Models\ContactMessage;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\Service;
use App\Models\SiteSetting;
use Database\Seeders\FormaStudioSeeder;
use Database\Seeders\PionInstalacjeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

test('the Pion demo has three services and three projects in two languages, each project linked to a service', function () {
    $this->seed(PionInstalacjeSeeder::class);

    expect(Service::query()->where('published', true)->count())->toBe(3)
        ->and(Project::query()->where('published', true)->count())->toBe(3)
        ->and(SiteSetting::query()->find(SiteSetting::SINGLETON_ID)->site_name)->toBe('Pion Instalacje');

    foreach (Service::query()->with('translations')->get() as $service) {
        expect($service->translations->where('locale', 'en')->first()->slug)->not->toBe($service->slug);
    }

    foreach (Project::query()->with(['translations', 'services'])->get() as $project) {
        expect($project->translations->where('locale', 'en')->first()->slug)->not->toBe($project->slug)
            ->and($project->services)->not->toBeEmpty();
    }
});

test('seeding the Pion demo twice adds nothing', function () {
    $this->seed(PionInstalacjeSeeder::class);
    $counts = fn (): array => [Service::query()->count(), Project::query()->count(), HomeSection::query()->count(), MenuItem::query()->count(), ContactForm::query()->count()];
    $before = $counts();

    $this->seed(PionInstalacjeSeeder::class);

    expect($counts())->toBe($before);
});

test('the Pion home shows the service area and a contact section that uses the quote form', function () {
    $this->seed(PionInstalacjeSeeder::class);

    foreach (['pl', 'en'] as $locale) {
        $enabled = HomeSection::query()->where('locale', $locale)->where('enabled', true)->orderBy('position')->pluck('type')->all();
        $contact = HomeSection::query()->where('locale', $locale)->where('type', HomeSectionType::Contact)->firstOrFail();
        $area = HomeSection::query()->where('locale', $locale)->where('type', HomeSectionType::Features)->firstOrFail();

        expect($enabled)->toBe([HomeSectionType::Hero, HomeSectionType::Features, HomeSectionType::Portfolio, HomeSectionType::Contact, HomeSectionType::Cta])
            ->and($contact->content->formKey)->toBe(ContactForm::QUOTE_KEY)
            ->and($area->content->items)->toHaveCount(3);
    }
});

test('the quote form of the Pion demo stores one message and one quote_requested conversion', function () {
    Queue::fake();
    $this->seed(PionInstalacjeSeeder::class);

    $this->post(route('contact.store'), [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.test',
        'message' => 'Pompa ciepła w domu 140 m².',
        'website' => '',
        'form_token' => StoreContactMessageRequest::issueFormToken(now()->subSeconds(10)),
        'form' => ContactForm::QUOTE_KEY,
        'fields' => ['budget' => 'over_15k', 'deadline' => 'wiosna'],
    ])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('conversion.event', 'quote_requested');

    expect(ContactMessage::query()->count())->toBe(1)
        ->and(ContactMessage::query()->sole()->fields)->toBe(['budget' => 'over_15k', 'deadline' => 'wiosna', 'phone_ok' => false]);
    Queue::assertPushed(SendContactMessage::class, 1);
});

test('the Pion menus link the lists with the prefix of the non-default language only', function () {
    $this->seed(PionInstalacjeSeeder::class);
    $base = rtrim((string) config('app.url'), '/');
    $urls = fn (string $locale): array => MenuItem::query()
        ->where('location', 'header')->where('locale', $locale)->whereNotNull('url')->orderBy('position')->pluck('url')->all();

    expect($urls('pl'))->toBe([$base.'/services', $base.'/projects'])
        ->and($urls('en'))->toBe([$base.'/en/services', $base.'/en/projects']);
});

test('the Pion seeder replaces the Forma Studio demo records and keeps unrelated ones', function () {
    $this->seed(FormaStudioSeeder::class);
    Service::factory()->create(['slug' => 'unrelated-service']);

    $this->seed(PionInstalacjeSeeder::class);

    expect(Service::query()->where('slug', FormaStudioSeeder::SERVICES[0]['slug'])->exists())->toBeFalse()
        ->and(Project::query()->where('slug', FormaStudioSeeder::PROJECTS[0]['slug'])->exists())->toBeFalse()
        ->and(Service::query()->where('slug', 'unrelated-service')->exists())->toBeTrue();
});

test('the Pion seeder refuses to run outside the local and testing environments', function () {
    app()['env'] = 'production';

    expect(fn () => app()->call([new PionInstalacjeSeeder, 'run']))->toThrow(RuntimeException::class)
        ->and(Service::query()->count())->toBe(0);
});
