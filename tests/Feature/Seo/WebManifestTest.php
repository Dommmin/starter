<?php

use App\Models\MediaAsset;
use App\Models\SiteSetting;

/**
 * A clean square icon with fallback variants at the factory widths.
 *
 * @param  list<int>  $widths
 */
function appIconAsset(array $widths = [320, 640]): MediaAsset
{
    return MediaAsset::factory()->clean()->create([
        'width' => 1024,
        'height' => 1024,
        'variants' => collect($widths)->flatMap(fn (int $width): array => [
            ['format' => 'webp', 'width' => $width, 'height' => $width, 'path' => "media/icon/{$width}.webp", 'size' => 1],
            ['format' => 'png', 'width' => $width, 'height' => $width, 'path' => "media/icon/{$width}.png", 'size' => 1],
        ])->all(),
        'mime' => 'image/png',
    ]);
}

test('the manifest makes the site installable without a service worker', function () {
    SiteSetting::factory()->create(['site_name' => 'Acme Studio International', 'app_icon_media_id' => appIconAsset()->id]);

    $response = $this->get('/manifest.webmanifest')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->assertHeaderMissing('Set-Cookie');

    $manifest = $response->json();

    expect($manifest)->toMatchArray([
        'name' => 'Acme Studio International',
        'short_name' => 'Acme Studio',
        'start_url' => '/',
        'scope' => '/',
        'display' => 'standalone',
    ])->and($manifest['icons'])->toHaveCount(2)
        ->and($manifest['icons'][0])->toMatchArray(['sizes' => '320x320', 'type' => 'image/png'])
        ->and($manifest['icons'][1])->toMatchArray(['sizes' => '640x640', 'type' => 'image/png'])
        ->and($manifest['icons'][1]['src'])->toEndWith('media/icon/640.png')
        ->and($response->getContent())->not->toContain('serviceworker');
});

test('one variant serves both icon sizes when it is the only one that fits', function () {
    SiteSetting::factory()->create(['app_icon_media_id' => appIconAsset([640])->id]);

    expect($this->get('/manifest.webmanifest')->json('icons'))->toHaveCount(1);
});

test('without an app icon the manifest lists the default touch icon', function () {
    SiteSetting::factory()->create(['app_icon_media_id' => null]);

    $icons = $this->get('/manifest.webmanifest')->assertOk()->json('icons');

    expect($icons)->toHaveCount(1)
        ->and($icons[0]['src'])->toEndWith('/apple-touch-icon.png');
});

test('an app icon that is not clean is not listed', function () {
    $icon = MediaAsset::factory()->create(['width' => 1024, 'height' => 1024, 'variants' => [
        ['format' => 'png', 'width' => 640, 'height' => 640, 'path' => 'media/icon/640.png', 'size' => 1],
    ]]);
    SiteSetting::factory()->create(['app_icon_media_id' => $icon->id]);

    expect($this->get('/manifest.webmanifest')->json('icons.0.src'))->toEndWith('/apple-touch-icon.png');
});

test('every page links the manifest and the app icon as the touch icon', function () {
    SiteSetting::factory()->create(['app_icon_media_id' => appIconAsset()->id]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('<link rel="manifest" href="/manifest.webmanifest">')
        ->toContain('<meta name="theme-color" content="')
        ->toMatch('/<link rel="apple-touch-icon" href="[^"]*media\/icon\/320\.png">/');
});

test('the manifest stays available while the site is in maintenance', function () {
    SiteSetting::factory()->create(['maintenance' => true]);

    $this->get('/manifest.webmanifest')->assertOk();
});
