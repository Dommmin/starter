<?php

use App\Actions\ChangeLog\UndoChangeEntry;
use App\Actions\ChangeLog\UndoChangeSet;
use App\Actions\Services\UpdateService;
use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Models\ChangeSet;
use App\Models\Service;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;

beforeEach(function (): void {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * A published service the recorder can update.
 */
function wholeUndoService(string $name): Service
{
    return Service::factory()->create([
        'name' => $name,
        'description' => 'Opis uslugi',
        'slug' => 'usluga-'.str()->random(8),
        'published' => true,
    ]);
}

/**
 * Rename a service as a recorded step of the set.
 */
function wholeUndoRename(ChangeSet $set, Service $service, string $name, User $author): void
{
    app(ChangeRecorder::class)->update($set, $service, fn (): Service => app(UpdateService::class)->handle(
        $service,
        ['name' => $name],
        $service->fresh()->updated_at?->toIso8601String() ?? '',
        null,
        $author,
    ));
}

/**
 * A published set of the author with the steps given as [service, new name].
 *
 * @param  list<array{0: Service, 1: string}>  $steps
 */
function wholeUndoPublishedSet(User $author, array $steps): ChangeSet
{
    $set = app(ChangeRecorder::class)->open($author, ChangeSetSource::Assistant, 'Zestaw');

    foreach ($steps as [$service, $name]) {
        wholeUndoRename($set, $service, $name, $author);
    }

    $set->forceFill(['status' => ChangeSetStatus::Published])->save();

    return $set;
}

test('undoing a published set undoes its steps last first and leaves one closed undo set', function () {
    $author = User::factory()->editor()->create();
    $service = wholeUndoService('Stara');
    $set = wholeUndoPublishedSet($author, [[$service, 'Pierwsza'], [$service, 'Druga']]);

    $this->actingAs($author)
        ->post(route('admin.change-sets.undo', $set))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $undoSets = ChangeSet::query()->where('source', ChangeSetSource::Undo->value)->get();

    expect($service->fresh()->name)->toBe('Stara')
        ->and($set->entries()->whereNull('undone_at')->count())->toBe(0)
        ->and($set->fresh()->undone_at)->not->toBeNull()
        ->and($undoSets)->toHaveCount(1)
        ->and($undoSets->first()->status)->toBe(ChangeSetStatus::Published)
        ->and($undoSets->first()->entries()->count())->toBe(2)
        ->and(ChangeSet::query()->where('source', ChangeSetSource::Undo->value)->where('status', ChangeSetStatus::Open->value)->count())->toBe(0);
});

test('a step changed by a person is reported as a conflict and the rest is undone', function () {
    $author = User::factory()->editor()->create();
    $first = wholeUndoService('Stara pierwsza');
    $second = wholeUndoService('Stara druga');
    $set = wholeUndoPublishedSet($author, [[$first, 'Nowa pierwsza'], [$second, 'Nowa druga']]);
    $conflicting = $set->entries()->where('subject_id', $first->id)->sole();

    app(UpdateService::class)->handle(
        $first->fresh(),
        ['name' => 'Nazwa czlowieka'],
        $first->fresh()->updated_at?->toIso8601String() ?? '',
        null,
        $author,
    );

    $this->actingAs($author)
        ->post(route('admin.change-sets.undo', $set))
        ->assertRedirect()
        ->assertSessionHasErrors('conflicts')
        ->assertInertiaFlash('undoOutcome.conflicts.0.entryId', $conflicting->id);

    expect($first->fresh()->name)->toBe('Nazwa czlowieka')
        ->and($second->fresh()->name)->toBe('Stara druga')
        ->and($conflicting->fresh()->undone_at)->toBeNull()
        ->and($set->fresh()->undone_at)->toBeNull()
        ->and(ChangeSet::query()->where('source', ChangeSetSource::Undo->value)->where('status', ChangeSetStatus::Open->value)->count())->toBe(0);
});

test('only the author undoes a set and only a published one', function () {
    $author = User::factory()->editor()->create();
    $service = wholeUndoService('Stara');
    $published = wholeUndoPublishedSet($author, [[$service, 'Nowa']]);
    $open = app(ChangeRecorder::class)->open($author, ChangeSetSource::Assistant);
    wholeUndoRename($open, wholeUndoService('Inna'), 'Zmieniona', $author);

    $this->actingAs(User::factory()->editor()->create())
        ->post(route('admin.change-sets.undo', $published))
        ->assertForbidden();

    $this->actingAs($author)
        ->post(route('admin.change-sets.undo', $open))
        ->assertSessionHasErrors('set');

    expect($service->fresh()->name)->toBe('Nowa')
        ->and($open->entries()->whereNull('undone_at')->count())->toBe(1)
        ->and(ChangeSet::query()->where('source', ChangeSetSource::Undo->value)->count())->toBe(0);
});

test('undoing a single step closes the undo set it opened', function () {
    $author = User::factory()->editor()->create();
    $service = wholeUndoService('Stara');
    $set = wholeUndoPublishedSet($author, [[$service, 'Nowa']]);

    $outcome = app(UndoChangeEntry::class)->handle($set->entries()->sole(), $author);

    expect(ChangeSet::query()->findOrFail($outcome->undoSetId)->status)->toBe(ChangeSetStatus::Published);
});

test('undoing a set after one step was undone skips nothing and marks the set undone', function () {
    $author = User::factory()->editor()->create();
    $service = wholeUndoService('Stara');
    $other = wholeUndoService('Inna');
    $set = wholeUndoPublishedSet($author, [[$service, 'Pierwsza'], [$other, 'Druga']]);

    app(UndoChangeEntry::class)->handle($set->entries()->orderBy('position')->first(), $author);

    $outcome = app(UndoChangeSet::class)->handle($set->fresh(), $author);

    expect($outcome->refused)->toBe([])
        ->and($outcome->conflicts)->toBe([])
        ->and($other->fresh()->name)->toBe('Inna')
        ->and($set->fresh()->undone_at)->not->toBeNull();
});

test('a set whose steps were all undone one by one is marked undone by undoing the set', function () {
    $author = User::factory()->editor()->create();
    $service = wholeUndoService('Stara');
    $set = wholeUndoPublishedSet($author, [[$service, 'Pierwsza']]);

    app(UndoChangeEntry::class)->handle($set->entries()->sole(), $author);
    $outcome = app(UndoChangeSet::class)->handle($set->fresh(), $author);

    expect($outcome->refused)->toBe([])
        ->and($set->fresh()->undone_at)->not->toBeNull();
});

test('a real conflict is still reported and keeps the set open', function () {
    $author = User::factory()->editor()->create();
    $service = wholeUndoService('Stara');
    $other = wholeUndoService('Inna');
    $set = wholeUndoPublishedSet($author, [[$service, 'Pierwsza'], [$other, 'Druga']]);

    app(UndoChangeEntry::class)->handle($set->entries()->orderBy('position')->first(), $author);
    $other->forceFill(['name' => 'Reczna'])->save();

    $outcome = app(UndoChangeSet::class)->handle($set->fresh(), $author);

    expect($outcome->conflicts)->toHaveCount(1)
        ->and($set->fresh()->undone_at)->toBeNull();
});
