<?php

use App\Actions\ChangeLog\UndoChangeEntry;
use App\Actions\ChangeLog\UndoChangeSet;
use App\Actions\Services\UpdateService;
use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Enums\UserRole;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\Service;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function (): void {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * The author of the recorded changes.
 */
function routesAuthor(): User
{
    return User::factory()->editor()->create();
}

/**
 * A published service the recorder can update.
 */
function routesService(string $name = 'Stara nazwa'): Service
{
    return Service::factory()->create([
        'name' => $name,
        'description' => 'Opis uslugi',
        'slug' => 'usluga-'.str()->random(8),
        'published' => true,
    ]);
}

/**
 * A set of one recorded update of a service.
 *
 * @return array{0: ChangeSet, 1: Service, 2: ChangeEntry}
 */
function routesSet(User $author, string $newName = 'Nowa nazwa'): array
{
    $recorder = app(ChangeRecorder::class);
    $set = $recorder->open($author, ChangeSetSource::Assistant, 'Podsumowanie');
    $service = routesService();

    $recorder->update($set, $service, fn (): Service => app(UpdateService::class)->handle(
        $service,
        ['name' => $newName],
        $service->updated_at?->toIso8601String() ?? '',
        null,
        $author,
    ));

    // A whole set is undone only once the person published it.
    $set->forceFill(['status' => ChangeSetStatus::Published])->save();

    return [$set, $service, $set->entries()->sole()];
}

test('the author sees the set without the stored snapshots', function () {
    $author = routesAuthor();
    [$set, $service, $entry] = routesSet($author);

    $data = $this->actingAs($author)
        ->getJson(route('admin.change-sets.show', $set))
        ->assertOk()
        ->json();

    expect($data)->toHaveKeys(['id', 'source', 'status', 'summary', 'createdAt', 'undoneAt', 'entries'])
        ->and($data['id'])->toBe($set->id)
        ->and($data['source'])->toBe('assistant')
        ->and($data['status'])->toBe('published')
        ->and($data['summary'])->toBe('Podsumowanie')
        ->and($data['undoneAt'])->toBeNull()
        ->and($data['entries'])->toHaveCount(1)
        ->and($data['entries'][0])->toHaveKeys([
            'id', 'position', 'subjectType', 'subjectId', 'operation',
            'title', 'changedFields', 'undoneAt', 'pruned', 'editUrl',
        ])
        ->and($data['entries'][0]['id'])->toBe($entry->id)
        ->and($data['entries'][0]['subjectType'])->toBe('service')
        ->and($data['entries'][0]['subjectId'])->toBe($service->id)
        ->and($data['entries'][0]['operation'])->toBe('update')
        ->and($data['entries'][0]['title'])->toBe('Nowa nazwa')
        ->and($data['entries'][0]['changedFields'])->toBe(['name'])
        ->and($data['entries'][0]['undoneAt'])->toBeNull()
        ->and($data['entries'][0]['pruned'])->toBeFalse()
        ->and($data['entries'][0]['editUrl'])->toBe(route('admin.services.edit', $service))
        ->and(json_encode($data))->not->toContain('"before"')
        ->and(json_encode($data))->not->toContain('"after"');
});

test('a pruned entry shows only what its metadata holds', function () {
    $author = routesAuthor();
    [$set, $service] = routesSet($author);
    $entry = $set->entries()->sole();

    $entry->forceFill(['before' => null, 'after' => null, 'pruned_at' => now()])->save();

    $data = $this->actingAs($author)
        ->getJson(route('admin.change-sets.show', $set))
        ->assertOk()
        ->json();

    expect($data['entries'][0]['pruned'])->toBeTrue()
        ->and($data['entries'][0]['changedFields'])->toBe([])
        ->and($data['entries'][0]['title'])->toBe("service #{$service->id}");
});

test('another user cannot see or undo the set', function () {
    $author = routesAuthor();
    [$set, $service, $entry] = routesSet($author);
    $other = routesAuthor();

    $this->actingAs($other)->getJson(route('admin.change-sets.show', $set))->assertForbidden();
    $this->actingAs($other)->post(route('admin.change-sets.undo', $set))->assertForbidden();
    $this->actingAs($other)->post(route('admin.change-entries.undo', $entry))->assertForbidden();

    expect($service->fresh()->name)->toBe('Nowa nazwa')
        ->and($entry->fresh()->undone_at)->toBeNull()
        ->and($set->fresh()->undone_at)->toBeNull()
        ->and(ChangeSet::query()->count())->toBe(1);
});

test('an author who lost the update permission gets a refused entry and no change', function () {
    $author = routesAuthor();
    [$set, $service, $entry] = routesSet($author);

    $author->syncRoles([UserRole::Viewer->value]);

    $this->actingAs($author->fresh())
        ->post(route('admin.change-sets.undo', $set))
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('undoOutcome');

    expect($service->fresh()->name)->toBe('Nowa nazwa')
        ->and($entry->fresh()->undone_at)->toBeNull()
        ->and($set->fresh()->undone_at)->toBeNull()
        ->and(ChangeEntry::query()->count())->toBe(1);
});

test('the actions refuse another user on their own', function () {
    $author = routesAuthor();
    [$set, , $entry] = routesSet($author);
    $other = routesAuthor();

    expect(fn () => app(UndoChangeSet::class)->handle($set, $other))->toThrow(AuthorizationException::class)
        ->and(fn () => app(UndoChangeEntry::class)->handle($entry, $other))->toThrow(AuthorizationException::class)
        ->and($entry->fresh()->undone_at)->toBeNull()
        ->and(ChangeSet::query()->count())->toBe(1);
});

test('forcing an entry of another set is rejected', function () {
    $author = routesAuthor();
    [$set] = routesSet($author);
    [, , $foreign] = routesSet($author, 'Obca nazwa');

    $this->actingAs($author)
        ->postJson(route('admin.change-sets.undo', $set), ['force' => [$foreign->id]])
        ->assertStatus(422)
        ->assertJsonValidationErrors('force.0');
});

test('another user gets a 403 before the force ids are validated', function () {
    $author = routesAuthor();
    [$set, , $entry] = routesSet($author);
    [, , $foreign] = routesSet($author, 'Obca nazwa');
    $other = routesAuthor();

    $this->actingAs($other)
        ->postJson(route('admin.change-sets.undo', $set), ['force' => [$foreign->id]])
        ->assertForbidden();

    $this->actingAs($other)
        ->postJson(route('admin.change-entries.undo', $entry), ['force' => true])
        ->assertForbidden();

    expect($entry->fresh()->undone_at)->toBeNull()
        ->and($set->fresh()->undone_at)->toBeNull();
});

test('undoing a set with a conflict reports the conflicting fields', function () {
    $author = routesAuthor();
    [$set, $service, $entry] = routesSet($author);

    // The person edits the same field in the form afterwards.
    app(UpdateService::class)->handle(
        $service->fresh(),
        ['name' => 'Nazwa czlowieka'],
        $service->fresh()->updated_at?->toIso8601String() ?? '',
        null,
        $author,
    );

    $this->actingAs($author)
        ->post(route('admin.change-sets.undo', $set))
        ->assertRedirect()
        ->assertSessionHasErrors('conflicts');

    expect(session('errors')->get('conflicts')[0])->toContain((string) $entry->id)
        ->and(session('errors')->get('conflicts')[0])->toContain('name')
        ->and($service->fresh()->name)->toBe('Nazwa czlowieka')
        ->and($entry->fresh()->undone_at)->toBeNull();
});

test('undoing an entry and a set records the undo', function () {
    $author = routesAuthor();
    [$set, $service, $entry] = routesSet($author);

    $this->actingAs($author)
        ->post(route('admin.change-entries.undo', $entry))
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('undoOutcome');

    expect($service->fresh()->name)->toBe('Stara nazwa')
        ->and($entry->fresh()->undone_at)->not->toBeNull();

    [$secondSet, $second, $secondEntry] = routesSet($author, 'Druga nazwa');

    $this->actingAs($author)
        ->post(route('admin.change-sets.undo', $secondSet))
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('undoOutcome');

    expect($second->fresh()->name)->toBe('Stara nazwa')
        ->and($secondEntry->fresh()->undone_at)->not->toBeNull()
        ->and($secondSet->fresh()->undone_at)->not->toBeNull();
});
