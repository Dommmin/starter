<?php

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Page;
use App\Models\Service;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

test('filters the audit log by record type and id and links to the record', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create();
    $other = Service::factory()->create();

    $mine = AuditLog::factory()->for($admin, 'actor')->create([
        'action' => AuditAction::ServiceUpdated,
        'subject_type' => $service->getMorphClass(),
        'subject_id' => $service->id,
    ]);
    AuditLog::factory()->for($admin, 'actor')->create([
        'action' => AuditAction::ServiceUpdated,
        'subject_type' => $other->getMorphClass(),
        'subject_id' => $other->id,
    ]);
    AuditLog::factory()->for($admin, 'actor')->create([
        'action' => AuditAction::PageUpdated,
        'subject_type' => (new Page)->getMorphClass(),
        'subject_id' => $service->id,
    ]);

    $this->actingAs($admin)->get(route('admin.audit.index', [
        'subject_type' => 'service',
        'subject_id' => $service->id,
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->has('items', 1)
            ->where('items.0.id', $mine->id)
            ->where('items.0.subjectType', 'service')
            ->where('items.0.subjectId', $service->id)
            ->where('items.0.subjectUrl', route('admin.services.edit', $service))
            ->where('filters.subject_type', 'service')
            ->where('filters.subject_id', (string) $service->id)
        );
});

test('filters the audit log by actor', function () {
    $admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
    $editor = User::factory()->editor()->create(['name' => 'Ed Editor']);

    $byAdmin = AuditLog::factory()->for($admin, 'actor')->create();
    AuditLog::factory()->for($editor, 'actor')->create();
    AuditLog::factory()->system()->create();

    $this->actingAs($admin)->get(route('admin.audit.index', ['actor' => $editor->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->has('items', 1)
            ->where('items.0.actorName', 'Ed Editor')
            ->where('filters.actor', (string) $editor->id)
        );

    $this->actingAs($admin)->get(route('admin.audit.index', ['actor' => $admin->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->has('items', 1)
            ->where('items.0.id', $byAdmin->id)
        );
});

test('filters the audit log by an inclusive date range', function () {
    $admin = User::factory()->admin()->create();

    $before = AuditLog::factory()->for($admin, 'actor')->create(['created_at' => '2026-03-01 23:59:59']);
    $firstDay = AuditLog::factory()->for($admin, 'actor')->create(['created_at' => '2026-03-02 00:00:00']);
    $lastDay = AuditLog::factory()->for($admin, 'actor')->create(['created_at' => '2026-03-03 23:59:59']);
    $after = AuditLog::factory()->for($admin, 'actor')->create(['created_at' => '2026-03-04 00:00:00']);

    $this->actingAs($admin)->get(route('admin.audit.index', ['from' => '2026-03-02', 'to' => '2026-03-03']))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->has('items', 2)
            ->where('items.0.id', $lastDay->id)
            ->where('items.1.id', $firstDay->id)
            ->where('filters.from', '2026-03-02')
            ->where('filters.to', '2026-03-03')
        );

    $this->actingAs($admin)->get(route('admin.audit.index', ['from' => '2026-03-03']))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->has('items', 2)
            ->where('items.0.id', $after->id)
            ->where('items.1.id', $lastDay->id)
        );
});

test('a record id without its type is rejected', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create();

    $this->actingAs($admin)->get(route('admin.audit.index', ['subject_id' => $service->id]))
        ->assertSessionHasErrors('subject_type');

    $this->actingAs($admin)->get(route('admin.audit.index', ['subject_type' => 'all', 'subject_id' => $service->id]))
        ->assertSessionHasErrors('subject_type');
});

test('rejects an unknown record type and a malformed date', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.audit.index', ['subject_type' => 'user']))
        ->assertSessionHasErrors('subject_type');

    $this->actingAs($admin)->get(route('admin.audit.index', ['from' => '02-03-2026']))
        ->assertSessionHasErrors('from');

    $this->actingAs($admin)->get(route('admin.audit.index', ['subject_id' => 'abc']))
        ->assertSessionHasErrors('subject_id');
});

test('an entry of a deleted record has no link and the page still renders', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create();

    $entry = AuditLog::factory()->for($admin, 'actor')->create([
        'action' => AuditAction::ServiceDeleted,
        'subject_type' => $service->getMorphClass(),
        'subject_id' => $service->id,
    ]);
    $service->delete();

    $this->actingAs($admin)->get(route('admin.audit.index', ['subject_type' => 'service']))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->has('items', 1)
            ->where('items.0.id', $entry->id)
            ->where('items.0.subjectType', 'service')
            ->where('items.0.subjectId', $service->id)
            ->where('items.0.subjectUrl', null)
        );
});

test('an entry of an unknown record type has no link', function () {
    $admin = User::factory()->admin()->create();

    AuditLog::factory()->for($admin, 'actor')->create([
        'action' => AuditAction::UserRoleChanged,
        'subject_type' => (new User)->getMorphClass(),
        'subject_id' => $admin->id,
    ]);

    $this->actingAs($admin)->get(route('admin.audit.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->has('items', 1)
            ->where('items.0.subjectUrl', null)
        );
});
