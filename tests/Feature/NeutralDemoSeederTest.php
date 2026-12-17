<?php

use App\Enums\MenuItemType;
use App\Models\Article;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Service;
use App\Models\ServiceTranslation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Not Queue::fake(): it also swallows dispatchSync, so no variants would be made.
    config(['queue.default' => 'null']);
    Notification::fake();
    Storage::fake('media');
    Storage::fake((string) config('media.public_disk'));
    config(['demo.enabled' => true, 'demo.seeder' => 'neutral']);

    $this->seed(DatabaseSeeder::class);
});

test('the neutral set holds two services and three projects with a draft and a missing translation', function () {
    expect(Service::query()->count())->toBe(2)
        ->and(ServiceTranslation::query()->where('locale', 'pl')->count())->toBe(2)
        ->and(Project::query()->count())->toBe(3)
        ->and(Project::query()->where('published', false)->count())->toBe(1)
        ->and(ProjectTranslation::query()->where('locale', 'pl')->count())->toBe(2)
        ->and(MediaAsset::query()->whereNull('variants')->count())->toBe(0)
        ->and(Article::query()->count())->toBe(0);
});

test('seeding the neutral set again adds nothing', function () {
    $counts = fn (): array => [Service::query()->count(), Project::query()->count(), ProjectTranslation::query()->count(), MediaAsset::query()->count(), MenuItem::query()->count()];
    $before = $counts();

    $this->seed(DatabaseSeeder::class);

    expect($counts())->toBe($before);
});

test('the home page lists the published projects of the language with internal links', function () {
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('sections.0.type', 'hero')
        ->where('sections.1.type', 'portfolio')
        ->has('sections.1.content.items', 2)
        ->where('sections.1.content.items.0.title', 'Riverside office')
        ->where('sections.1.content.items.0.url', route('projects.show', ['slug' => 'riverside-office']))
        ->where('sections.1.content.items.0.external', false)
        ->where('sections.1.content.items.1.title', 'Workshop series'));

    // The draft is hidden everywhere; the project without a Polish version is hidden in Polish.
    $this->get('/pl')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('sections.1.content.items', 1)
        ->where('sections.1.content.items.0.title', 'Biuro nad rzeką')
        ->where('sections.1.content.items.0.url', url('/pl/projects/biuro-nad-rzeka')));
});

test('a project leads to its services and to the contact section in the page language', function () {
    $this->get('/projects/riverside-office')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary', null)
        ->where('bodyHtml', fn (?string $html) => str_contains((string) $html, '<img'))
        ->has('services', 2)
        ->where('services.0', ['title' => 'Consulting', 'url' => route('services.show', ['slug' => 'consulting'])])
        ->where('contactUrl', route('home').'#contact'));

    $this->get('/pl/projects/biuro-nad-rzeka')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('services.0', ['title' => 'Doradztwo', 'url' => url('/pl/services/doradztwo')])
        ->where('contactUrl', url('/pl').'#contact'));

    // The service page leads to the enquiry form of the set with the service preselected.
    $this->get('/services/consulting')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('contactUrl', url('/contact').'#service=consulting'));
    $this->get('/pl/services/doradztwo')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('contactUrl', url('/pl/kontakt').'#service=consulting'));
});

test('the price list carries every service into the enquiry form', function () {
    $this->get('/pricing')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('sections.0.type', 'pricing')
        ->where('sections.0.content.items.0.name', 'Consulting')
        ->where('sections.0.content.items.0.serviceUrl', url('/services/consulting'))
        ->where('sections.0.content.items.0.action.url', url('/contact').'#service=consulting')
        ->where('sections.0.content.items.1.action.url', url('/contact').'#service=implementation'));

    $this->get('/pl/cennik')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('sections.0.content.items.0.name', 'Doradztwo')
        ->where('sections.0.content.items.0.serviceUrl', url('/pl/services/doradztwo'))
        ->where('sections.0.content.items.0.action.url', url('/pl/kontakt').'#service=consulting'));

    $this->get('/contact')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('contactForm.form.key', 'enquiry')
        ->has('contactForm.form.fields', 1)
        ->where('contactForm.form.fields.0.key', 'service')
        ->where('contactForm.form.fields.0.options.0', ['value' => 'consulting', 'label' => 'Consulting'])
        ->where('contactForm.form.fields.0.options.1', ['value' => 'implementation', 'label' => 'Implementation']));
});

test('the draft and the missing translation are not public', function () {
    $this->get('/projects/autumn-launch')->assertNotFound();
    $this->get('/pl/projects/workshop-series')->assertNotFound();
    $this->get('/projects/workshop-series')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary', 'Teams lost a day a week to unclear hand-overs.'));
});

test('the header menu of both languages links the two catalog lists and the contact section', function () {
    foreach (['en', 'pl'] as $locale) {
        $types = MenuItem::query()->where('location', 'header')->where('locale', $locale)->orderBy('position')->pluck('type')
            ->map(fn ($type) => $type instanceof MenuItemType ? $type->value : $type)->all();

        expect($types)->toBe(['service_index', 'project_index', 'anchor']);
    }
});
