<?php

use App\Actions\Audit\RecordAuditEvent;
use App\Data\Home\HeroContentData;
use App\Data\Home\PortfolioContentData;
use App\Data\Home\PortfolioItemData;
use App\Data\Home\TeamContentData;
use App\Data\Home\TeamMemberData;
use App\Enums\HomeSectionType;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\ContentBlock;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\NewsletterSetting;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\SiteSetting;
use App\Support\DemoContent\DemoMedia;
use Database\Seeders\DemoMediaSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    (new DemoMediaSeeder)->run(app(RecordAuditEvent::class), ['office'], true);
});

/** A rich text document with one image. */
function documentWithImage(int $id): array
{
    return ['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['mediaId' => $id, 'alt' => 'Sample']]]];
}

function sampleAsset(): MediaAsset
{
    return MediaAsset::query()->sole();
}

test('an unreferenced sample asset may be removed', function () {
    expect(app(DemoMedia::class)->isModifiedSinceSeed(sampleAsset()))->toBeFalse();
});

test('a referenced sample asset is kept', function (Closure $reference) {
    $asset = sampleAsset();
    $reference($asset->id);

    expect(app(DemoMedia::class)->isModifiedSinceSeed($asset))->toBeTrue();
})->with([
    'service cover' => [fn (int $id) => Service::factory()->create(['cover_media_id' => $id])],
    'service sharing image' => [fn (int $id) => Service::factory()->create(['og_image_media_id' => $id])],
    'service body' => [fn (int $id) => Service::factory()->create(['body' => documentWithImage($id)])],
    'service translation body' => [fn (int $id) => ServiceTranslation::factory()->create(['body' => documentWithImage($id)])],
    'project cover' => [fn (int $id) => Project::factory()->create(['cover_media_id' => $id])],
    'project sharing image' => [fn (int $id) => Project::factory()->create(['og_image_media_id' => $id])],
    'project body' => [fn (int $id) => Project::factory()->create(['body' => documentWithImage($id)])],
    'project translation body' => [fn (int $id) => ProjectTranslation::factory()->create(['body' => documentWithImage($id)])],
    'trashed article cover' => [fn (int $id) => Article::factory()->create(['cover_media_id' => $id])->delete()],
    'article sharing image' => [fn (int $id) => ArticleTranslation::factory()->create(['og_image_media_id' => $id])],
    'page sharing image' => [fn (int $id) => PageTranslation::factory()->create(['og_image_media_id' => $id])],
    'favicon' => [fn (int $id) => SiteSetting::factory()->create(['favicon_media_id' => $id])],
    'app icon' => [fn (int $id) => SiteSetting::factory()->create(['app_icon_media_id' => $id])],
    'newsletter file' => [fn (int $id) => NewsletterSetting::factory()->create(['lead_magnet_media_id' => $id])],
    'home hero image' => [fn (int $id) => HomeSection::factory()->create([
        'type' => HomeSectionType::Hero, 'content' => new HeroContentData(title: 'Own', imageId: $id),
    ])],
    'home portfolio thumbnail' => [fn (int $id) => HomeSection::factory()->create([
        'type' => HomeSectionType::Portfolio, 'content' => new PortfolioContentData(items: [new PortfolioItemData(title: 'Own', imageId: $id)]),
    ])],
    'page section photo' => [fn (int $id) => PageSection::query()->create([
        'page_id' => Page::factory()->create()->id, 'locale' => 'en', 'type' => HomeSectionType::Team, 'position' => 1,
        'enabled' => true, 'content' => new TeamContentData(items: [new TeamMemberData(name: 'A', role: 'B', photoId: $id)]),
    ])],
    'shared block image' => [fn (int $id) => ContentBlock::factory()->create([
        'type' => HomeSectionType::Hero, 'content' => new HeroContentData(title: 'Own', imageId: $id),
    ])],
]);
