<?php

use App\Enums\LeadStatus;
use App\Models\ContactMessage;
use App\Models\ContentBlock;
use App\Models\ContentRevision;
use App\Models\NotFoundLog;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\PageTranslation;
use App\Models\User;
use Database\Seeders\ContactMessageSeeder;
use Database\Seeders\DemoContent;
use Database\Seeders\FeatureShowcaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/** @return array<string, int> */
function featureShowcaseCounts(): array
{
    return [
        'pages' => Page::query()->count(),
        'sections' => PageSection::query()->count(),
        'blocks' => ContentBlock::query()->count(),
        'revisions' => ContentRevision::query()->count(),
        'not found' => NotFoundLog::query()->count(),
    ];
}

test('the showcase pages render their sections and share one block per language', function () {
    $this->seed(FeatureShowcaseSeeder::class);

    $locale = config('app.fallback_locale');
    $slug = DemoContent::PAGES['feature-tour'][$locale];

    $this->get(route('pages.show', ['slug' => $slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pages/show')
            ->where('layoutMode', 'sections')
            ->has('sections', 3));

    ContentBlock::query()->get()->each(fn (ContentBlock $block) => expect($block->sections()->distinct()->count('page_id'))->toBe(2));
    expect(ContentBlock::query()->pluck('locale')->sort()->values()->all())->toBe(['en', 'pl']);
});

test('the client preview page stays a draft and the tour has a history to restore', function () {
    $this->seed(FeatureShowcaseSeeder::class);

    $locale = config('app.fallback_locale');
    $this->get(route('pages.show', ['slug' => DemoContent::PAGES['feature-draft'][$locale]]))->assertNotFound();

    $tour = PageTranslation::query()->where('slug', DemoContent::PAGES['feature-tour'][$locale])->sole();
    $revision = ContentRevision::query()->where('subject_type', (new Page)->getMorphClass())->where('subject_id', $tour->page_id)->sole();

    expect($revision->snapshot['translations'][$locale]['title'])->not->toBe($tour->title);
});

test('a second run adds nothing', function () {
    config(['demo.enabled' => true]);
    $this->seed(FeatureShowcaseSeeder::class);
    $first = featureShowcaseCounts();

    $this->seed(FeatureShowcaseSeeder::class);

    expect(featureShowcaseCounts())->toBe($first);
});

test('panel-only sample data is never added to a server without sample data', function () {
    config(['demo.enabled' => false]);
    $email = array_key_first(ContactMessageSeeder::MESSAGES);
    $message = ContactMessage::factory()->create(['email' => $email]);

    $this->seed(FeatureShowcaseSeeder::class);

    expect(NotFoundLog::query()->count())->toBe(0)
        ->and($message->refresh()->lead_status)->toBe(LeadStatus::New)
        ->and($message->internal_notes)->toBeNull();
});

test('demo data shows the lead workflow without marking the messages as edited', function () {
    config(['demo.enabled' => true]);
    $this->seed(ContactMessageSeeder::class);
    $before = ContactMessage::query()->orderBy('email')->pluck('updated_at', 'email')->map->toDateTimeString();

    $this->travel(1)->day();
    $this->seed(FeatureShowcaseSeeder::class);

    expect(ContactMessage::query()->where('lead_status', '!=', LeadStatus::New->value)->count())->toBeGreaterThan(2)
        ->and(ContactMessage::query()->whereNotNull('internal_notes')->count())->toBeGreaterThan(0)
        ->and(NotFoundLog::query()->count())->toBeGreaterThan(2)
        ->and(ContactMessage::query()->orderBy('email')->pluck('updated_at', 'email')->map->toDateTimeString()->all())->toBe($before->all());
});

test('removing the demo content also removes the showcase blocks and sample 404 entries', function () {
    config(['demo.enabled' => true]);
    $this->seed(FeatureShowcaseSeeder::class);
    User::factory()->admin()->create(['email' => 'owner@client.test']);

    foreach (DemoContent::PROVIDERS as $providerClass) {
        $provider = app($providerClass);

        if (! in_array($provider->label(), ['pages', 'content blocks', '404 entries'], true)) {
            continue;
        }

        foreach ($provider->records() as $record) {
            expect($provider->isModifiedSinceSeed($record))->toBeFalse();
            $provider->delete($record, User::query()->sole());
        }
    }

    expect(featureShowcaseCounts())->toBe(['pages' => 0, 'sections' => 0, 'blocks' => 0, 'revisions' => 0, 'not found' => 0]);
});
