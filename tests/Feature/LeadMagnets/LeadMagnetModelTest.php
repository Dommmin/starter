<?php

use App\Enums\Module;
use App\Models\LeadMagnet;
use App\Models\LeadMagnetRequest;
use App\Models\MediaAsset;
use App\Models\NewsletterSubscriber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

test('lead magnets are off by default and need the newsletter module', function () {
    expect(Module::LeadMagnets->isEnabled())->toBeFalse();

    config(['modules.lead_magnets' => true, 'modules.newsletter' => false]);
    expect(Module::LeadMagnets->isEnabled())->toBeFalse();

    config(['modules.newsletter' => true]);
    expect(Module::LeadMagnets->isEnabled())->toBeTrue();
});

test('deleting a subscriber removes their requests', function () {
    $subscriber = NewsletterSubscriber::factory()->create();
    $magnet = LeadMagnet::factory()->create();
    LeadMagnetRequest::factory()->create([
        'lead_magnet_id' => $magnet->id,
        'newsletter_subscriber_id' => $subscriber->id,
    ]);

    $subscriber->delete();

    expect(LeadMagnetRequest::query()->count())->toBe(0)
        ->and($subscriber->leadMagnetRequests()->count())->toBe(0)
        ->and(LeadMagnet::query()->count())->toBe(1);
});

test('deleting a media asset keeps the magnet without a file', function () {
    $file = MediaAsset::factory()->pdf()->clean()->create();
    $magnet = LeadMagnet::factory()->create(['media_asset_id' => $file->id]);

    $file->delete();

    expect($magnet->refresh()->file)->toBeNull()
        ->and($magnet->isDeliverable())->toBeFalse();
});

test('one request per subscriber and magnet', function () {
    $magnet = LeadMagnet::factory()->create();
    $subscriber = NewsletterSubscriber::factory()->create();
    $attributes = [
        'lead_magnet_id' => $magnet->id,
        'newsletter_subscriber_id' => $subscriber->id,
        'source' => 'article',
        'requested_at' => now(),
    ];

    LeadMagnetRequest::query()->create($attributes);

    // Inside its own savepoint: PostgreSQL aborts the whole test transaction
    // after a failed statement, so the count below could not run otherwise.
    expect(fn () => DB::transaction(fn () => LeadMagnetRequest::query()->create($attributes)))
        ->toThrow(UniqueConstraintViolationException::class);

    expect($magnet->requests()->count())->toBe(1);
});

test('isDeliverable needs enabled and a scanned file', function () {
    $magnet = LeadMagnet::factory()->create([
        'media_asset_id' => MediaAsset::factory()->pdf()->clean(),
    ]);

    expect($magnet->isDeliverable())->toBeTrue();

    $magnet->update(['enabled' => false]);
    expect($magnet->refresh()->isDeliverable())->toBeFalse();

    $magnet->update([
        'enabled' => true,
        'media_asset_id' => MediaAsset::factory()->pdf()->create()->id,
    ]);
    expect($magnet->refresh()->isDeliverable())->toBeFalse();

    $magnet->update(['media_asset_id' => null]);
    expect($magnet->refresh()->isDeliverable())->toBeFalse();
});
