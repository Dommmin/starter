<?php

use App\Models\AuditLog;
use App\Models\Faq;
use App\Models\MediaAsset;
use App\Models\Project;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\SiteSetting;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->package = sys_get_temp_dir().'/client-'.bin2hex(random_bytes(8));
    mkdir($this->package);
    $this->manifest = [
        'version' => 1, 'project' => 'forma', 'business' => ['name' => 'Forma Studio'],
        'faqs' => [['key' => 'process-pl', 'question' => 'Jak pracujemy?', 'answer' => 'Od pomiaru.', 'locale' => 'pl', 'published' => false]],
    ];
});

afterEach(function () {
    File::deleteDirectory($this->package);
});

/** @param array<string,mixed> $data */
function importPackage(string $directory, array $data, bool $dry = false): int
{
    file_put_contents($directory.'/client.yaml', json_encode($data, JSON_THROW_ON_ERROR));

    return Artisan::call('app:init-project', ['--manifest' => $directory.'/client.yaml', '--dry-run' => $dry]);
}

it('plans without writes and skips the second application', function () {
    Queue::fake();
    expect(importPackage($this->package, $this->manifest, true))->toBe(0);
    expect(json_decode(Artisan::output(), true)['status'])->toBe('planned');
    expect(DB::table('client_import_items')->count())->toBe(0)
        ->and(Faq::count())->toBe(0)->and(SiteSetting::count())->toBe(0);
    Queue::assertNothingPushed();
    expect(importPackage($this->package, $this->manifest))->toBe(0);
    $audits = AuditLog::count();
    expect(importPackage($this->package, $this->manifest))->toBe(0)
        ->and(array_column(json_decode(Artisan::output(), true)['items'], 'action'))->toBe(['skip', 'skip'])
        ->and(Faq::count())->toBe(1)->and(AuditLog::count())->toBe($audits);
});

it('preserves a manual edit and rolls back earlier items on conflict', function () {
    expect(importPackage($this->package, $this->manifest))->toBe(0);
    Faq::firstOrFail()->update(['answer' => 'Manual']);
    $this->manifest['business']['name'] = 'Forma II';
    expect(importPackage($this->package, $this->manifest))->toBe(2)
        ->and(Faq::firstOrFail()->answer)->toBe('Manual')
        ->and(SiteSetting::firstOrFail()->site_name)->toBe('Forma Studio');
});

it('resumes when the matching local DAM image is ready', function () {
    file_put_contents($this->package.'/logo.png', 'synthetic image content');
    $this->manifest['business']['logo'] = 'logo.png';
    $asset = MediaAsset::factory()->create(['checksum' => hash_file('sha256', $this->package.'/logo.png'), 'variants' => null]);
    expect(importPackage($this->package, $this->manifest))->toBe(2)
        ->and(SiteSetting::count())->toBe(0)->and(DB::table('client_import_items')->count())->toBe(0);
    $asset->forceFill(['status' => 'clean', 'mime' => 'image/png', 'variants' => [['format' => 'webp', 'width' => 1, 'height' => 1, 'path' => 'demo.webp', 'size' => 10]]])->save();
    expect(importPackage($this->package, $this->manifest))->toBe(0)
        ->and(SiteSetting::firstOrFail()->logo_media_id)->toBe($asset->id);
    expect(importPackage($this->package, $this->manifest))->toBe(0)->and(MediaAsset::count())->toBe(1);
});

it('rejects unknown keys, duplicate identifiers and references outside the package', function () {
    $bad = $this->manifest;
    $bad['admin'] = true;
    expect(importPackage($this->package, $bad))->toBe(2);
    $bad = $this->manifest;
    $bad['faqs'][] = $bad['faqs'][0];
    expect(importPackage($this->package, $bad))->toBe(2);
    symlink(__FILE__, $this->package.'/outside');
    $this->manifest['business']['logo'] = 'outside';
    expect(importPackage($this->package, $this->manifest))->toBe(2)
        ->and(DB::table('client_import_items')->count())->toBe(0);
});

/**
 * A manifest with two services and one project that uses both.
 *
 * @param  array<string, mixed>  $manifest
 * @return array<string, mixed>
 */
function withCatalog(array $manifest): array
{
    $manifest['services'] = [
        ['key' => 'kitchens', 'name' => 'Kuchnie', 'description' => 'Kuchnie na wymiar.', 'published' => true],
        ['key' => 'wardrobes', 'name' => 'Szafy', 'description' => 'Szafy do wnęk.', 'slug' => 'szafy-wnekowe', 'published' => false],
    ];
    $manifest['projects'] = [
        ['key' => 'loft', 'name' => 'Loft', 'problem' => 'Mało miejsca.', 'solution' => 'Zabudowa.', 'outcome' => 'Porządek.', 'published' => true, 'services' => ['kitchens', 'wardrobes']],
    ];

    return $manifest;
}

/** @return list<string> Fields the last import reported as invalid. */
function importedErrors(): array
{
    return array_keys(json_decode(Artisan::output(), true)['errors'] ?? []);
}

/** @return list<string> */
function importedActions(): array
{
    return array_column(json_decode(Artisan::output(), true)['items'], 'action');
}

it('imports services and projects with their relations and skips the repeat', function () {
    $manifest = withCatalog($this->manifest);

    expect(importPackage($this->package, $manifest, true))->toBe(0)
        ->and(Service::count())->toBe(0)->and(Project::count())->toBe(0)
        ->and(DB::table('client_import_items')->count())->toBe(0);

    expect(importPackage($this->package, $manifest))->toBe(0)
        ->and(Service::count())->toBe(2)->and(Project::count())->toBe(1);

    $kitchens = Service::where('slug', 'kitchens')->firstOrFail();
    $wardrobes = Service::where('slug', 'szafy-wnekowe')->firstOrFail();
    $project = Project::where('slug', 'loft')->firstOrFail();
    expect($kitchens->published)->toBeTrue()->and($wardrobes->published)->toBeFalse()
        ->and($project->services()->pluck('services.id')->sort()->values()->all())->toBe([$kitchens->id, $wardrobes->id]);

    $audits = AuditLog::count();
    expect(importPackage($this->package, $manifest))->toBe(0)
        ->and(importedActions())->toBe(['skip', 'skip', 'skip', 'skip', 'skip'])
        ->and(Service::count())->toBe(2)->and(Project::count())->toBe(1)->and(AuditLog::count())->toBe($audits);
});

it('updates a managed service and the project relations when the manifest changes', function () {
    $manifest = withCatalog($this->manifest);
    expect(importPackage($this->package, $manifest))->toBe(0);

    $manifest['services'][0]['description'] = 'Nowy opis.';
    $manifest['projects'][0]['services'] = ['kitchens'];
    expect(importPackage($this->package, $manifest))->toBe(0)
        ->and(importedActions())->toBe(['skip', 'skip', 'update', 'skip', 'update'])
        ->and(Service::where('slug', 'kitchens')->firstOrFail()->description)->toBe('Nowy opis.')
        ->and(Project::firstOrFail()->services()->pluck('slug')->all())->toBe(['kitchens']);
});

it('keeps a manually edited service and rolls the whole run back', function () {
    $manifest = withCatalog($this->manifest);
    expect(importPackage($this->package, $manifest))->toBe(0);

    Service::where('slug', 'kitchens')->firstOrFail()->update(['description' => 'Ręczna zmiana.']);
    $manifest['business']['name'] = 'Forma II';
    $manifest['projects'][0]['name'] = 'Loft II';

    expect(importPackage($this->package, $manifest))->toBe(2)
        ->and(importedErrors())->toBe(['service.kitchens'])
        ->and(Service::where('slug', 'kitchens')->firstOrFail()->description)->toBe('Ręczna zmiana.')
        ->and(Project::firstOrFail()->name)->toBe('Loft')
        ->and(SiteSetting::firstOrFail()->site_name)->toBe('Forma Studio');
});

it('keeps a project whose services were changed by hand', function () {
    $manifest = withCatalog($this->manifest);
    expect(importPackage($this->package, $manifest))->toBe(0);

    Project::firstOrFail()->services()->detach(Service::where('slug', 'kitchens')->value('id'));
    $manifest['projects'][0]['outcome'] = 'Inny wynik.';

    expect(importPackage($this->package, $manifest))->toBe(2)
        ->and(importedErrors())->toBe(['project.loft'])
        ->and(Project::firstOrFail()->outcome)->toBe('Porządek.')
        ->and(Project::firstOrFail()->services()->count())->toBe(1);
});

it('lets two projects use the same service and ignores a service repeated in one project', function () {
    $manifest = withCatalog($this->manifest);
    $manifest['projects'][] = ['key' => 'attic', 'name' => 'Poddasze', 'problem' => 'Skosy.', 'solution' => 'Zabudowa.', 'outcome' => 'Miejsce.', 'published' => true, 'services' => ['kitchens', 'kitchens']];

    expect(importPackage($this->package, $manifest))->toBe(0);
    $kitchens = Service::where('slug', 'kitchens')->firstOrFail();
    expect(Project::where('slug', 'attic')->firstOrFail()->services()->pluck('services.id')->all())->toBe([$kitchens->id])
        ->and(Project::query()->whereHas('services', fn ($query) => $query->whereKey($kitchens->id))->count())->toBe(2);
});

it('rejects a project that uses a service missing from the package', function () {
    $manifest = withCatalog($this->manifest);
    $manifest['projects'][0]['services'] = ['kitchens', 'unknown'];

    expect(importPackage($this->package, $manifest))->toBe(2)
        ->and(importedErrors())->toBe(['manifest.projects.0.services.1'])
        ->and(Service::count())->toBe(0)->and(Project::count())->toBe(0)
        ->and(DB::table('client_import_items')->count())->toBe(0);
});

it('rejects duplicate keys, duplicate slugs and unknown fields in the catalog', function () {
    $manifest = withCatalog($this->manifest);
    $manifest['services'][1]['key'] = 'kitchens';
    expect(importPackage($this->package, $manifest))->toBe(2)
        ->and(importedErrors())->toContain('manifest.services.0.key', 'manifest.services.1.key');

    $manifest = withCatalog($this->manifest);
    $manifest['services'][1]['slug'] = 'kitchens';
    expect(importPackage($this->package, $manifest))->toBe(2)
        ->and(importedErrors())->toBe(['manifest.services']);

    $manifest = withCatalog($this->manifest);
    $manifest['projects'][0]['is_admin'] = true;
    expect(importPackage($this->package, $manifest))->toBe(2)
        ->and(importedErrors())->toBe(['manifest.projects.0'])
        ->and(Service::count())->toBe(0)->and(Project::count())->toBe(0);
});

it('does not take over a service that someone created by hand', function () {
    Service::factory()->create(['slug' => 'kitchens']);

    expect(importPackage($this->package, withCatalog($this->manifest)))->toBe(2)
        ->and(importedErrors())->toBe(['service.kitchens'])
        ->and(Service::count())->toBe(1)->and(Project::count())->toBe(0)
        ->and(DB::table('client_import_items')->count())->toBe(0);
});

it('sets a cover from the matching DAM image and waits for the image otherwise', function () {
    file_put_contents($this->package.'/kitchens.png', 'synthetic kitchen image');
    $manifest = withCatalog($this->manifest);
    $manifest['services'][0]['cover'] = 'kitchens.png';
    $manifest['projects'][0]['cover'] = 'kitchens.png';

    expect(importPackage($this->package, $manifest))->toBe(2)
        ->and(importedErrors())->toBe(['services.kitchens.cover'])
        ->and(Service::count())->toBe(0)->and(Project::count())->toBe(0);

    $asset = MediaAsset::factory()->create(['checksum' => hash_file('sha256', $this->package.'/kitchens.png'), 'variants' => null]);
    $asset->forceFill(['status' => 'clean', 'mime' => 'image/png', 'variants' => [['format' => 'webp', 'width' => 1, 'height' => 1, 'path' => 'demo.webp', 'size' => 10]]])->save();

    expect(importPackage($this->package, $manifest))->toBe(0)
        ->and(Service::where('slug', 'kitchens')->firstOrFail()->cover_media_id)->toBe($asset->id)
        ->and(Project::firstOrFail()->cover_media_id)->toBe($asset->id)
        ->and(importPackage($this->package, $manifest))->toBe(0)
        ->and(importedActions())->toBe(['skip', 'skip', 'skip', 'skip', 'skip']);
});

it('rejects a cover outside the package', function () {
    symlink(__FILE__, $this->package.'/outside');
    $manifest = withCatalog($this->manifest);
    $manifest['services'][0]['cover'] = 'outside';

    expect(importPackage($this->package, $manifest))->toBe(2)
        ->and(importedErrors())->toBe(['services.kitchens.cover'])
        ->and(Service::count())->toBe(0)->and(DB::table('client_import_items')->count())->toBe(0);
});

/** @return array<string, mixed> */
function withTranslations(array $manifest): array
{
    $manifest = withCatalog($manifest);
    $manifest['services'][0]['translations'] = ['en' => ['name' => 'Kitchens', 'description' => 'Built to measure.']];
    $manifest['projects'][0]['translations'] = ['en' => ['name' => 'Loft', 'problem' => 'Little room.', 'solution' => 'Built-ins.', 'outcome' => 'Order.', 'slug' => 'loft-en']];

    return $manifest;
}

it('imports translations with a slug that defaults to the key and skips the repeat', function () {
    config(['localization.public_default' => 'pl', 'localization.public_fallback' => 'pl']);
    app()->forgetInstance(LocalizationConfig::class);
    $manifest = withTranslations($this->manifest);

    expect(importPackage($this->package, $manifest))->toBe(0);
    $service = Service::query()->where('slug', 'kitchens')->firstOrFail();
    $project = Project::query()->where('slug', 'loft')->firstOrFail();
    expect($service->translations->pluck('slug', 'locale')->all())->toBe(['en' => 'kitchens'])
        ->and($project->translations->pluck('slug', 'locale')->all())->toBe(['en' => 'loft-en']);

    expect(importPackage($this->package, $manifest))->toBe(0)
        ->and(importedActions())->toBe(['skip', 'skip', 'skip', 'skip', 'skip']);

    $manifest['services'][0]['translations']['en']['name'] = 'Kitchens II';
    expect(importPackage($this->package, $manifest))->toBe(0)
        ->and($service->translations()->value('name'))->toBe('Kitchens II');

    // A package without the field leaves the stored translations alone ...
    unset($manifest['services'][0]['translations']);
    expect(importPackage($this->package, $manifest))->toBe(0)
        ->and($service->translations()->count())->toBe(1)
        ->and(importedActions())->toBe(['skip', 'skip', 'skip', 'skip', 'skip']);

    // ... and only an explicit empty map removes them.
    $manifest['services'][0]['translations'] = [];
    expect(importPackage($this->package, $manifest))->toBe(0)
        ->and($service->translations()->count())->toBe(0);
});

it('refuses a hand-edited translation, a default-language entry and a taken translation slug', function () {
    config(['localization.public_default' => 'pl', 'localization.public_fallback' => 'pl']);
    app()->forgetInstance(LocalizationConfig::class);
    $manifest = withTranslations($this->manifest);
    expect(importPackage($this->package, $manifest))->toBe(0);

    ServiceTranslation::query()->firstOrFail()->update(['description' => 'Edited by hand']);
    $manifest['services'][0]['translations']['en']['name'] = 'Kitchens II';
    expect(importPackage($this->package, $manifest))->toBe(2)
        ->and(importedErrors())->toBe(['service.kitchens'])
        ->and(ServiceTranslation::query()->firstOrFail()->name)->toBe('Kitchens');

    $bad = withTranslations($this->manifest);
    $bad['services'][0]['translations'] = ['pl' => ['name' => 'Kuchnie', 'description' => 'Opis.']];
    expect(importPackage($this->package, $bad))->toBe(2)
        ->and(importedErrors())->toContain('manifest.services.0.translations');
});

it('does not take over a translation slug of a record the package does not manage', function () {
    config(['localization.public_default' => 'pl', 'localization.public_fallback' => 'pl']);
    app()->forgetInstance(LocalizationConfig::class);
    ServiceTranslation::factory()->create(['locale' => 'en', 'slug' => 'kitchens']);

    expect(importPackage($this->package, withTranslations($this->manifest)))->toBe(2)
        ->and(importedErrors())->toBe(['service.kitchens'])
        ->and(Service::query()->where('slug', 'kitchens')->count())->toBe(0);
});

it('still requires the three story fields of a project in a version 1 package', function () {
    $manifest = withCatalog($this->manifest);
    unset($manifest['projects'][0]['problem']);

    expect(importPackage($this->package, $manifest))->toBe(2)
        ->and(importedErrors())->toBe(['manifest.projects.0.problem'])
        ->and(Project::count())->toBe(0);
});
