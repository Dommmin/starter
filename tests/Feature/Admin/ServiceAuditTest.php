<?php

use App\Models\AuditLog;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\User;
use App\Services\Content\ContentSnapshots;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * A valid store payload.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function serviceAuditPayload(array $overrides = []): array
{
    return [
        'name' => 'Warsztaty',
        'description' => 'Opis uslugi',
        'slug' => 'warsztaty',
        'published' => true,
        ...$overrides,
    ];
}

/**
 * A minimal rich text document with one paragraph.
 *
 * @return array<string, mixed>
 */
function serviceAuditBody(string $text): array
{
    return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
}

test('service store writes service.created with name, slug, published values and redacted description', function () {
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->post(route('admin.services.store'), serviceAuditPayload())
        ->assertSessionHasNoErrors();

    $service = Service::query()->sole();

    $this->assertDatabaseHas('audit_logs', ['action' => 'service.created', 'subject_id' => $service->id]);

    $entry = AuditLog::query()->where('action', 'service.created')->sole();

    expect($entry->actor_id)->toBe($editor->id)
        ->and($entry->subject_type)->toBe($service->getMorphClass())
        ->and($entry->changes['name']['new'])->toBe('Warsztaty')
        ->and($entry->changes['slug']['new'])->toBe('warsztaty')
        ->and($entry->changes['published']['new'])->toBeTrue()
        ->and($entry->changes['description'])->toBe(['redacted' => true])
        ->and(json_encode($entry->changes))->not->toContain('Opis uslugi');
});

test('service update audits only changed fields', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create([
        'name' => 'Stara nazwa',
        'description' => 'Opis uslugi',
        'slug' => 'stara-nazwa',
        'published' => false,
    ]);

    $this->actingAs($admin)->put(route('admin.services.update', $service), [
        'name' => 'Warsztaty',
        'description' => 'Opis uslugi',
        'slug' => 'stara-nazwa',
        'published' => false,
        'updated_at' => $service->updated_at?->toIso8601String(),
    ])->assertSessionHasNoErrors();

    $entry = AuditLog::query()->where('action', 'service.updated')->sole();

    expect($entry->actor_id)->toBe($admin->id)
        ->and($entry->subject_id)->toBe($service->id)
        ->and(array_keys($entry->changes))->toBe(['name'])
        ->and($entry->changes['name'])->toEqual(['old' => 'Stara nazwa', 'new' => 'Warsztaty']);
});

test('a changed service body is audited as redacted without its content', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create([
        'name' => 'Warsztaty',
        'description' => 'Opis uslugi',
        'slug' => 'warsztaty',
        'published' => true,
        'body' => serviceAuditBody('Stara tresc'),
    ]);

    $this->actingAs($admin)->put(route('admin.services.update', $service), [
        'name' => 'Warsztaty',
        'description' => 'Opis uslugi',
        'slug' => 'warsztaty',
        'published' => true,
        'body' => serviceAuditBody('Secret new body'),
        'updated_at' => $service->updated_at?->toIso8601String(),
    ])->assertSessionHasNoErrors();

    $entry = AuditLog::query()->where('action', 'service.updated')->sole();

    expect(array_keys($entry->changes))->toBe(['body'])
        ->and($entry->changes['body'])->toBe(['redacted' => true])
        ->and(json_encode($entry->changes))->not->toContain('Secret new body');
});

test('a changed translation is audited as locale.field', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create([
        'name' => 'Warsztaty',
        'description' => 'Opis uslugi',
        'slug' => 'warsztaty',
        'published' => true,
    ]);
    ServiceTranslation::factory()->for($service)->create([
        'locale' => 'pl',
        'name' => 'Stara nazwa',
        'description' => 'Opis uslugi',
        'slug' => 'stara-nazwa',
    ]);

    $this->actingAs($admin)->put(route('admin.services.update', $service), [
        'name' => 'Warsztaty',
        'description' => 'Opis uslugi',
        'slug' => 'warsztaty',
        'published' => true,
        'translations' => ['pl' => ['name' => 'Nowa nazwa', 'description' => 'Opis uslugi', 'slug' => 'stara-nazwa']],
        'updated_at' => $service->updated_at?->toIso8601String(),
    ])->assertSessionHasNoErrors();

    $entry = AuditLog::query()->where('action', 'service.updated')->sole();

    expect(array_keys($entry->changes))->toBe(['pl.name'])
        ->and($entry->changes['pl.name'])->toEqual(['old' => 'Stara nazwa', 'new' => 'Nowa nazwa']);
});

test('a changed translation body is audited as redacted without its content', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create([
        'name' => 'Warsztaty',
        'description' => 'Opis uslugi',
        'slug' => 'warsztaty',
        'published' => true,
    ]);
    ServiceTranslation::factory()->for($service)->create([
        'locale' => 'pl',
        'name' => 'Warsztaty',
        'description' => 'Opis uslugi',
        'slug' => 'warsztaty-pl',
    ]);

    $this->actingAs($admin)->put(route('admin.services.update', $service), [
        'name' => 'Warsztaty',
        'description' => 'Opis uslugi',
        'slug' => 'warsztaty',
        'published' => true,
        'translations' => ['pl' => [
            'name' => 'Warsztaty',
            'description' => 'Opis uslugi',
            'slug' => 'warsztaty-pl',
            'body' => serviceAuditBody('Secret translation body'),
        ]],
        'updated_at' => $service->updated_at?->toIso8601String(),
    ])->assertSessionHasNoErrors();

    $entry = AuditLog::query()->where('action', 'service.updated')->sole();

    expect(array_keys($entry->changes))->toBe(['pl.body'])
        ->and($entry->changes['pl.body'])->toBe(['redacted' => true])
        ->and(json_encode($entry->changes))->not->toContain('Secret translation body');
});

test('saving an unchanged body writes no audit entry and no revision', function () {
    $admin = User::factory()->admin()->create();
    $body = serviceAuditBody('Tresc');
    $service = Service::factory()->create([
        'name' => 'Warsztaty',
        'description' => 'Opis uslugi',
        'slug' => 'warsztaty',
        'published' => true,
        'body' => $body,
    ]);

    $this->actingAs($admin)->put(route('admin.services.update', $service), [
        'name' => 'Warsztaty',
        'description' => 'Opis uslugi',
        'slug' => 'warsztaty',
        'published' => true,
        'body' => $body,
        'updated_at' => $service->updated_at?->toIso8601String(),
    ])->assertSessionHasNoErrors();

    expect(AuditLog::query()->count())->toBe(0)
        ->and(app(ContentSnapshots::class)->query($service)->count())->toBe(0);
});

test('service destroy audits service.deleted', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create(['name' => 'Warsztaty', 'slug' => 'warsztaty']);

    $this->actingAs($admin)->delete(route('admin.services.destroy', $service))
        ->assertRedirect(route('admin.services.index'));

    $entry = AuditLog::query()->where('action', 'service.deleted')->sole();

    expect($entry->actor_id)->toBe($admin->id)
        ->and($entry->subject_id)->toBe($service->id)
        ->and($entry->changes['name'])->toEqual(['old' => 'Warsztaty', 'new' => null]);
});

test('service destroyMany audits service.deleted per record', function () {
    $admin = User::factory()->admin()->create();
    [$first, $second, $kept] = Service::factory()->count(3)->create();

    $this->actingAs($admin)
        ->from(route('admin.services.index'))
        ->delete(route('admin.services.destroy-many'), ['ids' => [$first->id, $second->id]])
        ->assertRedirect(route('admin.services.index'));

    expect(Service::query()->pluck('id')->all())->toBe([$kept->id]);

    $entries = AuditLog::query()->where('action', 'service.deleted')->orderBy('id')->get();

    expect($entries)->toHaveCount(2)
        ->and($entries->pluck('subject_id')->all())->toBe([$first->id, $second->id])
        ->and($entries->pluck('actor_id')->unique()->all())->toBe([$admin->id]);
});

test('failed optimistic lock writes no audit entry', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create(['name' => 'Stara nazwa', 'slug' => 'stara-nazwa']);

    $this->actingAs($admin)
        ->from(route('admin.services.edit', $service))
        ->put(route('admin.services.update', $service), serviceAuditPayload([
            'slug' => 'stara-nazwa',
            'updated_at' => $service->updated_at?->subMinute()->toIso8601String(),
        ]))
        ->assertSessionHasErrors('conflict');

    expect(AuditLog::query()->count())->toBe(0);
});
