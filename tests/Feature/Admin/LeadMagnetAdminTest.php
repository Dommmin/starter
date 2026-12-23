<?php

use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\LeadMagnet;
use App\Models\LeadMagnetRequest;
use App\Models\MediaAsset;
use App\Models\NewsletterSubscriber;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config([
        'modules.newsletter' => true,
        'modules.lead_magnets' => true,
        'fortify.require_two_factor_for_admin' => false,
    ]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function magnetPayload(array $overrides = []): array
{
    return [
        'slug' => 'checklist',
        'content' => [
            'en' => ['title' => 'Launch checklist', 'description' => 'Everything to check before launch.', 'cta_label' => 'Download'],
            'pl' => ['title' => '', 'description' => '', 'cta_label' => ''],
        ],
        'media_asset_id' => MediaAsset::factory()->pdf()->clean()->create()->id,
        'cover_media_id' => null,
        'enabled' => true,
        ...$overrides,
    ];
}

test('an administrator creates, updates and deletes a material with an audit trail', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $this->post(route('admin.lead-magnets.store'), magnetPayload())->assertSessionHasNoErrors()->assertRedirect();

    $magnet = LeadMagnet::query()->sole();
    expect($magnet->slug)->toBe('checklist')
        ->and(array_keys($magnet->content))->toBe(['en'])
        ->and($magnet->updated_by)->toBe($admin->id)
        ->and(AuditLog::query()->where('action', 'lead_magnet.created')->count())->toBe(1);

    $this->put(route('admin.lead-magnets.update', $magnet), magnetPayload([
        'updated_at' => $magnet->updated_at->toIso8601String(),
        'slug' => 'launch-checklist',
        'enabled' => false,
    ]))->assertSessionHasNoErrors();

    expect($magnet->fresh()->slug)->toBe('launch-checklist')
        ->and($magnet->fresh()->enabled)->toBeFalse()
        ->and(AuditLog::query()->where('action', 'lead_magnet.updated')->count())->toBe(1);

    $this->delete(route('admin.lead-magnets.destroy', $magnet))->assertRedirect(route('admin.lead-magnets.index'));

    expect(LeadMagnet::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'lead_magnet.deleted')->exists())->toBeTrue();
});

test('an editor and a viewer reach nothing and change nothing', function (string $role) {
    $magnet = LeadMagnet::factory()->create();
    $this->actingAs(User::factory()->{$role}()->create());

    $this->get(route('admin.lead-magnets.index'))->assertForbidden();
    $this->get(route('admin.lead-magnets.create'))->assertForbidden();
    $this->post(route('admin.lead-magnets.store'), magnetPayload())->assertForbidden();
    $this->get(route('admin.lead-magnets.edit', $magnet))->assertForbidden();
    $this->put(route('admin.lead-magnets.update', $magnet), magnetPayload(['slug' => 'changed']))->assertForbidden();
    $this->delete(route('admin.lead-magnets.destroy', $magnet))->assertForbidden();

    expect(LeadMagnet::query()->count())->toBe(1)
        ->and($magnet->fresh()->slug)->not->toBe('changed')
        ->and(AuditLog::query()->count())->toBe(0);
})->with(['editor', 'viewer']);

test('deleting a material needs the right to delete in the newsletter', function () {
    $magnet = LeadMagnet::factory()->create();
    $role = Role::create(['name' => 'materials editor']);
    $role->syncPermissions([Permission::PanelAccess->value, Permission::NewsletterViewAny->value, Permission::NewsletterUpdate->value]);
    $user = User::factory()->create()->assignRole($role);

    $this->actingAs($user)->get(route('admin.lead-magnets.edit', $magnet))
        ->assertInertia(fn (Assert $page) => $page->where('canDelete', false));
    $this->delete(route('admin.lead-magnets.destroy', $magnet))->assertForbidden();

    expect(LeadMagnet::query()->whereKey($magnet->id)->exists())->toBeTrue()
        ->and(MediaAsset::query()->whereKey($magnet->media_asset_id)->exists())->toBeTrue()
        ->and(AuditLog::query()->count())->toBe(0);

    $role->givePermissionTo(Permission::NewsletterDelete->value);
    $this->actingAs($user->fresh())->get(route('admin.lead-magnets.edit', $magnet))
        ->assertInertia(fn (Assert $page) => $page->where('canDelete', true));
    $this->delete(route('admin.lead-magnets.destroy', $magnet))->assertRedirect(route('admin.lead-magnets.index'));

    expect(LeadMagnet::query()->count())->toBe(0);
});

test('a switched off module hides the panel', function () {
    config(['modules.lead_magnets' => false]);
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('admin.lead-magnets.index'))->assertNotFound();
    $this->post(route('admin.lead-magnets.store'), magnetPayload())->assertNotFound();

    expect(LeadMagnet::query()->count())->toBe(0);
});

test('the address must be lowercase, free and not taken by a page', function () {
    LeadMagnet::factory()->create(['slug' => 'taken']);
    PageTranslation::factory()->create(['page_id' => Page::factory()->create()->id, 'slug' => 'materials']);
    $this->actingAs(User::factory()->admin()->create());

    $this->post(route('admin.lead-magnets.store'), magnetPayload(['slug' => 'Zły Slug']))->assertSessionHasErrors('slug');
    $this->post(route('admin.lead-magnets.store'), magnetPayload(['slug' => 'taken']))->assertSessionHasErrors('slug');
    $this->post(route('admin.lead-magnets.store'), magnetPayload(['slug' => 'materials']))->assertSessionHasErrors('slug');

    expect(LeadMagnet::query()->count())->toBe(1);
});

test('the file is a non-image from the library and the cover an image', function () {
    $image = MediaAsset::factory()->withVariants()->create();
    $this->actingAs(User::factory()->admin()->create());

    $this->post(route('admin.lead-magnets.store'), magnetPayload(['media_asset_id' => $image->id]))
        ->assertSessionHasErrors('media_asset_id');
    $this->post(route('admin.lead-magnets.store'), magnetPayload(['cover_media_id' => MediaAsset::factory()->pdf()->clean()->create()->id]))
        ->assertSessionHasErrors('cover_media_id');
    $this->post(route('admin.lead-magnets.store'), magnetPayload(['media_asset_id' => null]))
        ->assertSessionHasErrors('media_asset_id');
    $this->post(route('admin.lead-magnets.store'), magnetPayload(['media_asset_id' => 9999]))
        ->assertSessionHasErrors('media_asset_id');

    $this->post(route('admin.lead-magnets.store'), magnetPayload(['cover_media_id' => $image->id]))
        ->assertSessionHasNoErrors();

    expect(LeadMagnet::query()->sole()->cover_media_id)->toBe($image->id);
});

test('the default language is required and another is all or nothing', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->post(route('admin.lead-magnets.store'), magnetPayload([
        'content' => ['en' => ['title' => 'Only a title']],
    ]))->assertSessionHasErrors(['content.en.description', 'content.en.cta_label']);

    $this->post(route('admin.lead-magnets.store'), magnetPayload([
        'content' => [
            'en' => ['title' => 'T', 'description' => 'D', 'cta_label' => 'C'],
            'pl' => ['title' => 'Tylko tytuł'],
        ],
    ]))->assertSessionHasErrors(['content.pl.description', 'content.pl.cta_label']);

    expect(LeadMagnet::query()->count())->toBe(0);
});

test('the list counts requests, confirmations and downloads', function () {
    $magnet = LeadMagnet::factory()->create(['slug' => 'checklist']);
    $subscriber = NewsletterSubscriber::factory()->active()->create();

    LeadMagnetRequest::factory()->create([
        'lead_magnet_id' => $magnet->id,
        'newsletter_subscriber_id' => $subscriber->id,
        'delivered_at' => now(),
        'first_downloaded_at' => now(),
    ]);
    foreach (range(1, 2) as $index) {
        LeadMagnetRequest::factory()->create([
            'lead_magnet_id' => $magnet->id,
            'newsletter_subscriber_id' => NewsletterSubscriber::factory()->active()->create()->id,
            'delivered_at' => $index === 1 ? now() : null,
        ]);
    }

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.lead-magnets.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/lead-magnets/index')
            ->where('items.0.slug', 'checklist')
            ->where('items.0.requests', 3)
            ->where('items.0.confirmed', 2)
            ->where('items.0.downloads', 1)
            ->where('canCreate', true));
});

test('a save of an outdated form is refused and nothing changes', function () {
    $magnet = LeadMagnet::factory()->create(['slug' => 'checklist']);
    $this->actingAs(User::factory()->admin()->create());

    $this->put(route('admin.lead-magnets.update', $magnet), magnetPayload([
        'updated_at' => now()->subMinute()->toIso8601String(),
        'slug' => 'changed',
    ]))->assertSessionHasErrors('conflict');

    expect($magnet->fresh()->slug)->toBe('checklist')
        ->and(AuditLog::query()->count())->toBe(0);
});

test('the editor offers the files and covers of the library', function () {
    $file = MediaAsset::factory()->pdf()->clean()->create(['original_name' => 'checklist.pdf']);
    $cover = MediaAsset::factory()->withVariants()->create(['original_name' => 'cover.jpg']);
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('admin.lead-magnets.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/lead-magnets/create')
            ->where('fileOptions.0.id', $file->id)
            ->where('fileOptions.0.label', 'checklist.pdf')
            ->where('coverOptions.0.id', $cover->id)
            ->where('magnet.slug', ''));
});
