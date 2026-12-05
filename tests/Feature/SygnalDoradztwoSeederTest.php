<?php

use App\Enums\HomeSectionType;
use App\Http\Requests\Contact\StoreContactMessageRequest;
use App\Jobs\SendContactMessage;
use App\Models\ContactForm;
use App\Models\ContactMessage;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\Service;
use App\Models\SiteSetting;
use Database\Seeders\FormaStudioSeeder;
use Database\Seeders\PionInstalacjeSeeder;
use Database\Seeders\SygnalDoradztwoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

test('the Sygnał demo comes from the package: three services, four case studies and FAQ in both languages, no images', function () {
    $this->seed(SygnalDoradztwoSeeder::class);

    expect(Service::query()->where('published', true)->count())->toBe(3)
        ->and(Project::query()->where('published', true)->count())->toBe(4)
        ->and(Faq::query()->where('locale', 'pl')->count())->toBe(5)
        ->and(Faq::query()->where('locale', 'en')->count())->toBe(5)
        ->and(SiteSetting::query()->find(SiteSetting::SINGLETON_ID)->site_name)->toBe('Sygnał Doradztwo')
        ->and(Service::query()->whereNotNull('cover_media_id')->count())->toBe(0)
        ->and(Project::query()->whereNotNull('cover_media_id')->count())->toBe(0)
        ->and(SiteSetting::query()->find(SiteSetting::SINGLETON_ID)->logo_media_id)->toBeNull();

    foreach (Project::query()->with(['translations', 'services'])->get() as $project) {
        expect($project->translations->where('locale', 'en')->first()->slug)->not->toBe($project->slug)
            ->and($project->services)->not->toBeEmpty();
    }
});

test('FAQ entries outside the package are unpublished and the package entries stay published', function () {
    $generic = Faq::factory()->create(['locale' => null, 'published' => true]);

    $this->seed(SygnalDoradztwoSeeder::class);

    expect($generic->refresh()->published)->toBeFalse()
        ->and(Faq::query()->where('published', true)->count())->toBe(10);
});

test('seeding the Sygnał demo twice adds nothing', function () {
    $this->seed(SygnalDoradztwoSeeder::class);
    $counts = fn (): array => [Service::query()->count(), Project::query()->count(), Faq::query()->count(), HomeSection::query()->count(), MenuItem::query()->count(), ContactForm::query()->count()];
    $before = $counts();

    $this->seed(SygnalDoradztwoSeeder::class);

    expect($counts())->toBe($before);
});

test('a record edited by hand is kept on a repeat run and the rest of the demo is still seeded', function () {
    $this->seed(SygnalDoradztwoSeeder::class);
    $service = Service::query()->where('slug', 'audyt-procesow')->firstOrFail();
    $service->update(['description' => 'Edited by hand']);
    HomeSection::query()->where('locale', 'pl')->where('type', HomeSectionType::Cta)->delete();

    $this->seed(SygnalDoradztwoSeeder::class);

    expect($service->refresh()->description)->toBe('Edited by hand')
        ->and(HomeSection::query()->where('locale', 'pl')->where('type', HomeSectionType::Cta)->exists())->toBeTrue();
});

test('the Sygnał home lists the process, case studies and FAQ with the URLs of their language and no images', function () {
    $this->seed(SygnalDoradztwoSeeder::class);
    $base = rtrim((string) config('app.url'), '/');

    foreach (['pl', 'en'] as $locale) {
        $enabled = HomeSection::query()->where('locale', $locale)->where('enabled', true)->orderBy('position')->pluck('type')->all();
        $contact = HomeSection::query()->where('locale', $locale)->where('type', HomeSectionType::Contact)->firstOrFail();
        $hero = HomeSection::query()->where('locale', $locale)->where('type', HomeSectionType::Hero)->firstOrFail();
        $portfolio = HomeSection::query()->where('locale', $locale)->where('type', HomeSectionType::Portfolio)->firstOrFail();

        expect($enabled)->toBe([HomeSectionType::Hero, HomeSectionType::Features, HomeSectionType::Portfolio, HomeSectionType::Faq, HomeSectionType::Contact, HomeSectionType::Cta])
            ->and($contact->content->formKey)->toBe('consultation')
            ->and($hero->content->imageId)->toBeNull()
            ->and(array_filter(array_map(fn ($item) => $item->imageId, $portfolio->content->items)))->toBe([]);
    }

    // The case study tiles show one service each: all three services appear.
    foreach (['pl', 'en'] as $locale) {
        $categories = array_map(
            fn ($item) => $item->category,
            HomeSection::query()->where('locale', $locale)->where('type', HomeSectionType::Portfolio)->firstOrFail()->content->items,
        );

        expect($categories)->toHaveCount(4)->and(array_unique($categories))->toHaveCount(3);
    }

    // Each tile states the outcome of the case study, not only its problem.
    $firstTile = fn (string $locale) => HomeSection::query()->where('locale', $locale)->where('type', HomeSectionType::Portfolio)->firstOrFail()->content->items[0];

    expect($firstTile('pl')->description)->toStartWith('Wynik: ')
        ->and($firstTile('en')->description)->toStartWith('Result: ');

    $urls = fn (string $locale): array => array_map(
        fn ($item) => $item->url,
        HomeSection::query()->where('locale', $locale)->where('type', HomeSectionType::Portfolio)->firstOrFail()->content->items,
    );

    expect($urls('pl')[0])->toBe($base.'/projects/przepustowosc-w-firmie-logistycznej')
        ->and($urls('en')[0])->toBe($base.'/en/projects/logistics-throughput');
});

test('the pages of a site without any media render', function () {
    $this->seed(SygnalDoradztwoSeeder::class);

    foreach (['/', '/services', '/projects', '/services/audyt-procesow', '/projects/przepustowosc-w-firmie-logistycznej'] as $path) {
        $this->get($path)->assertOk();
    }
});

test('the consultation form stores one message with its topic and flashes one contact conversion', function () {
    Queue::fake();
    $this->seed(SygnalDoradztwoSeeder::class);

    $this->post(route('contact.store'), [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.test',
        'message' => 'Chcemy uporządkować magazyn.',
        'website' => '',
        'form_token' => StoreContactMessageRequest::issueFormToken(now()->subSeconds(10)),
        'form' => 'consultation',
        'fields' => ['topic' => 'audit'],
    ])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('conversion.event', 'contact_form_submitted')
        ->assertInertiaFlash('conversion.form', 'consultation');

    expect(ContactMessage::query()->count())->toBe(1)
        ->and(ContactMessage::query()->sole()->fields)->toBe(['topic' => 'audit']);
    Queue::assertPushed(SendContactMessage::class, 1);
});

test('the Sygnał seeder replaces the other demos and keeps unrelated records', function () {
    $this->seed(FormaStudioSeeder::class);
    $this->seed(PionInstalacjeSeeder::class);
    Service::factory()->create(['slug' => 'unrelated-service']);

    $this->seed(SygnalDoradztwoSeeder::class);

    expect(Service::query()->where('slug', FormaStudioSeeder::SERVICES[0]['slug'])->exists())->toBeFalse()
        ->and(Service::query()->where('slug', PionInstalacjeSeeder::SERVICES[0]['slug'])->exists())->toBeFalse()
        ->and(Project::query()->where('slug', PionInstalacjeSeeder::PROJECTS[0]['slug'])->exists())->toBeFalse()
        ->and(Service::query()->where('slug', 'unrelated-service')->exists())->toBeTrue();
});

test('the Sygnał seeder refuses to run outside the local and testing environments', function () {
    app()['env'] = 'production';

    expect(fn () => app()->call([new SygnalDoradztwoSeeder, 'run']))->toThrow(RuntimeException::class)
        ->and(Service::query()->count())->toBe(0);
});
