<?php

use App\Models\MediaAsset;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * A valid store/update payload.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function servicePayload(array $overrides = []): array
{
    return [
        'name' => 'Example name',
        'description' => 'Example description',
        'cover_media_id' => MediaAsset::factory()->withVariants()->create()->id,
        'slug' => 'example-record',
        'published' => true,
        ...$overrides,
    ];
}

test('guests are redirected to the login page', function () {
    $this->get(route('admin.services.index'))->assertRedirect(route('login'));
});

test('the list exposes the typed list payload with defaults', function () {
    $editor = User::factory()->editor()->create();
    $service = Service::factory()->create();

    $this->actingAs($editor)->get(route('admin.services.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/services/index', false)
            ->has('items', 1)
            ->where('items.0.id', $service->id)
            ->where('pagination', ['page' => 1, 'totalPages' => 1, 'total' => 1, 'perPage' => 15])
            ->where('filters', [
                'search' => '',
                'sort' => 'created_at',
                'direction' => 'desc',
            ])
            ->where('can', ['create' => true, 'update' => true, 'delete' => false])
        );
});

test('sorting accepts only allowlisted columns', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.services.index', ['sort' => 'created_at', 'direction' => 'asc']))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/services/index', false)
            ->where('filters.sort', 'created_at')
            ->where('filters.direction', 'asc')
        );

    $this->actingAs($admin)
        ->from(route('admin.services.index'))
        ->get(route('admin.services.index', ['sort' => 'not_a_column', 'direction' => 'sideways']))
        ->assertRedirect(route('admin.services.index'))
        ->assertSessionHasErrors(['sort', 'direction']);
});

test('the create screen receives a blank form', function () {
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->get(route('admin.services.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/services/create', false)
            ->where('service.id', null)
            ->where('service.updatedAt', null)
            ->where('can.create', true)
        );
});

test('an editor creates a service', function () {
    $editor = User::factory()->editor()->create();

    $response = $this->actingAs($editor)->post(route('admin.services.store'), servicePayload());

    $service = Service::query()->sole();
    $response->assertRedirect(route('admin.services.edit', $service))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('admin.services.created')]);

    expect($service?->name)->toBe('Example name')
        ->and($service?->description)->toBe('Example description')
        ->and($service?->cover_media_id)->toBeInt()
        ->and($service?->slug)->toBe('example-record')
        ->and($service?->published)->toBeTrue();
});

test('blank optional number and date inputs are stored as null', function () {
    // The request normalises blank inputs itself, independent of the global middleware.
    $this->withoutMiddleware(ConvertEmptyStringsToNull::class);
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->post(route('admin.services.store'), servicePayload(['cover_media_id' => '']))
        ->assertSessionHasNoErrors();

    $service = Service::query()->sole();
    expect($service->cover_media_id)->toBeNull();
});

test('store validates required fields and creates nothing', function () {
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->post(route('admin.services.store'), [])
        ->assertSessionHasErrors(['name', 'description', 'slug', 'published']);

    $this->actingAs($editor)->post(route('admin.services.store'), servicePayload(['name' => str_repeat('a', 256)]))
        ->assertSessionHasErrors(['name']);

    expect(Service::query()->count())->toBe(0);
});

test('invalid references and documents are rejected without changing the record', function (string $field, Closure $value) {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create();
    $original = $service->fresh()?->toArray();

    $this->actingAs($admin)
        ->from(route('admin.services.edit', $service))
        ->put(route('admin.services.update', $service), servicePayload([
            $field => $value(),
            'updated_at' => $service->updated_at?->toIso8601String(),
        ]))
        ->assertSessionHasErrors([$field]);

    $this->actingAs($admin)->post(route('admin.services.store'), servicePayload([$field => $value()]))
        ->assertSessionHasErrors([$field]);

    expect($service->fresh()?->toArray())->toBe($original)
        ->and(Service::query()->count())->toBe(1);
})->with([
    'cover not a clean image' => ['cover_media_id', fn () => MediaAsset::factory()->create()->id],
]);

test('the edit screen exposes the stored values and the version for locking', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create();

    $this->actingAs($admin)->get(route('admin.services.edit', $service))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/services/edit', false)
            ->where('service.id', $service->id)
            ->where('service.updatedAt', $service->updated_at?->toIso8601String())
            ->where('can.delete', true)
        );
});

test('an update with the current version saves the values', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create();

    $this->travel(5)->minutes();

    $this->actingAs($admin)->put(route('admin.services.update', $service), servicePayload([
        'updated_at' => $service->updated_at?->toIso8601String(),
    ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.services.edit', $service))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('admin.services.updated')]);

    $original = $service;
    $service = $service->fresh();
    expect($service?->updated_at?->greaterThan($original->updated_at))->toBeTrue();

    expect($service?->name)->toBe('Example name')
        ->and($service?->description)->toBe('Example description')
        ->and($service?->cover_media_id)->toBeInt()
        ->and($service?->slug)->toBe('example-record')
        ->and($service?->published)->toBeTrue();
});

test('a stale version is rejected with a conflict error and nothing changes', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create();
    $original = $service->fresh()?->toArray();

    $this->actingAs($admin)
        ->from(route('admin.services.edit', $service))
        ->put(route('admin.services.update', $service), servicePayload([
            'updated_at' => $service->updated_at?->subMinute()->toIso8601String(),
        ]))
        ->assertRedirect(route('admin.services.edit', $service))
        ->assertSessionHasErrors(['conflict' => __('admin.services.conflict')]);

    expect($service->fresh()?->toArray())->toBe($original);
});

test('users without a panel role can neither open nor mutate services', function () {
    $user = User::factory()->create();
    $service = Service::factory()->create();
    $original = $service->fresh()?->toArray();

    $this->actingAs($user)->get(route('admin.services.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.services.create'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.services.edit', $service))->assertForbidden();
    $this->actingAs($user)->post(route('admin.services.store'), servicePayload())->assertForbidden();
    $this->actingAs($user)->put(route('admin.services.update', $service), servicePayload([
        'updated_at' => $service->updated_at?->toIso8601String(),
    ]))->assertForbidden();
    $this->actingAs($user)->delete(route('admin.services.destroy', $service))->assertForbidden();
    expect(Service::query()->count())->toBe(1)
        ->and($service->fresh()?->toArray())->toBe($original);
});

test('an editor cannot delete a service', function () {
    $editor = User::factory()->editor()->create();
    $service = Service::factory()->create();

    $this->actingAs($editor)->delete(route('admin.services.destroy', $service))->assertForbidden();

    expect(Service::query()->whereKey($service->id)->exists())->toBeTrue();
});

test('an admin deletes a service', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create();

    $this->actingAs($admin)->delete(route('admin.services.destroy', $service))
        ->assertRedirect(route('admin.services.index'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('admin.services.deleted')]);

    expect(Service::query()->count())->toBe(0);
});

test('an admin deletes the selected services and keeps the others', function () {
    $admin = User::factory()->admin()->create();
    [$first, $second, $kept] = Service::factory()->count(3)->create();

    $this->actingAs($admin)
        ->from(route('admin.services.index'))
        ->delete(route('admin.services.destroy-many'), ['ids' => [$first->id, $second->id, $second->id + 1000]])
        ->assertRedirect(route('admin.services.index'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('admin.services.deletedMany', ['count' => 2])]);

    expect(Service::query()->pluck('id')->all())->toBe([$kept->id]);
});

test('a bulk delete including a service the user may not delete removes nothing', function () {
    $editor = User::factory()->editor()->create();
    $serviceList = Service::factory()->count(2)->create();

    $this->actingAs($editor)
        ->delete(route('admin.services.destroy-many'), ['ids' => $serviceList->modelKeys()])
        ->assertForbidden();

    expect(Service::query()->count())->toBe(2);
});

test('a bulk delete needs a bounded list of distinct ids', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->delete(route('admin.services.destroy-many'), [])->assertSessionHasErrors(['ids']);
    $this->actingAs($admin)->delete(route('admin.services.destroy-many'), ['ids' => [1, 1]])->assertSessionHasErrors(['ids.0']);
    $this->actingAs($admin)->delete(route('admin.services.destroy-many'), ['ids' => range(1, 101)])->assertSessionHasErrors(['ids']);
});

test('a blank slug is derived from the name and a malformed or taken slug is rejected', function () {
    $editor = User::factory()->editor()->create();
    Service::factory()->create(['slug' => 'taken-slug']);

    $this->actingAs($editor)->post(route('admin.services.store'), servicePayload(['name' => 'Spring Sale 2026', 'slug' => '']))
        ->assertSessionHasNoErrors();
    expect(Service::query()->where('slug', 'spring-sale-2026')->exists())->toBeTrue();

    $this->actingAs($editor)->post(route('admin.services.store'), servicePayload(['slug' => 'Not A Slug']))
        ->assertSessionHasErrors(['slug']);
    $this->actingAs($editor)->post(route('admin.services.store'), servicePayload(['slug' => 'taken-slug']))
        ->assertSessionHasErrors(['slug']);
});

/**
 * A minimal rich text document with one paragraph.
 *
 * @return array<string, mixed>
 */
function serviceBody(string $text): array
{
    return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
}

test('an editor stores a body per language and gets it back on the edit screen', function () {
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->post(route('admin.services.store'), servicePayload([
        'body' => serviceBody('English'),
        'translations' => ['pl' => ['name' => 'Nazwa', 'description' => 'Opis', 'slug' => '', 'body' => serviceBody('Polski')]],
    ]))->assertSessionHasNoErrors();

    $this->actingAs($editor)->get(route('admin.services.edit', Service::query()->sole()))->assertInertia(fn (Assert $page) => $page
        ->where('service.body.content.0.content.0.text', 'English')
        ->where('service.translations.0.body.content.0.content.0.text', 'Polski'));
});

test('a service body outside the closed schema is rejected and nothing is stored', function () {
    $editor = User::factory()->editor()->create();
    $script = ['type' => 'doc', 'content' => [['type' => 'script']]];

    $this->actingAs($editor)->post(route('admin.services.store'), servicePayload([
        'body' => $script,
        'translations' => ['pl' => ['name' => 'Nazwa', 'description' => 'Opis', 'slug' => '', 'body' => $script]],
    ]))->assertSessionHasErrors(['body', 'translations.pl.body']);

    expect(Service::query()->count())->toBe(0);
});

test('an update keeps a body it does not send and clears one sent as null', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create(['body' => serviceBody('Keep me')]);
    ServiceTranslation::factory()->for($service)->create(['locale' => 'pl', 'slug' => 'usluga', 'body' => serviceBody('Zostaw')]);
    $update = fn (array $overrides) => $this->actingAs($admin)->put(route('admin.services.update', $service), servicePayload([
        'updated_at' => $service->fresh()?->updated_at?->toIso8601String(),
        ...$overrides,
    ]))->assertSessionHasNoErrors();
    $translation = ['name' => 'Nazwa', 'description' => 'Opis', 'slug' => 'usluga'];

    $update(['translations' => ['pl' => $translation]]);
    expect($service->fresh()?->body)->toEqual(serviceBody('Keep me'))
        ->and($service->translations()->sole()->body)->toEqual(serviceBody('Zostaw'));

    $update(['body' => null, 'translations' => ['pl' => [...$translation, 'body' => null]]]);
    expect($service->fresh()?->body)->toBeNull()
        ->and($service->translations()->sole()->body)->toBeNull();
});
