<?php

use App\Models\AuditLog;
use App\Models\Faq;
use App\Models\MediaAsset;
use App\Models\SiteSetting;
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
