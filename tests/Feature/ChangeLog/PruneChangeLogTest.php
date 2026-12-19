<?php

use App\Actions\ChangeLog\UndoChangeEntry;
use App\Actions\Services\UpdateService;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\Service;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

/**
 * An entry of a recorded step, with the snapshots of the fields before and
 * after it.
 */
function pruneEntry(array $attributes = []): ChangeEntry
{
    return ChangeEntry::factory()->create([
        'before' => ['title' => 'Old title'],
        'after' => ['title' => 'New title'],
        ...$attributes,
    ]);
}

test('prunes snapshots older than 90 days and keeps metadata', function () {
    config(['audit.change_log_retention_days' => 90]);
    $this->freezeSecond();

    $old = pruneEntry(['created_at' => now()->subDays(90)->subSecond()]);

    $this->artisan('change-log:prune')
        ->expectsOutputToContain('Pruned 1 change log entries')
        ->assertSuccessful();

    $pruned = $old->fresh();

    expect($pruned->before)->toBeNull()
        ->and($pruned->after)->toBeNull()
        ->and($pruned->pruned_at)->not->toBeNull()
        ->and($pruned->change_set_id)->toBe($old->change_set_id)
        ->and($pruned->position)->toBe($old->position)
        ->and($pruned->subject_type)->toBe($old->subject_type)
        ->and($pruned->subject_id)->toBe($old->subject_id)
        ->and($pruned->operation)->toBe(ChangeOperation::Update)
        ->and($pruned->undone_at)->toBeNull();
});

test('keeps newer entries', function () {
    config(['audit.change_log_retention_days' => 90]);
    $this->freezeSecond();

    $boundary = pruneEntry(['created_at' => now()->subDays(90)]);
    $recent = pruneEntry(['created_at' => now()->subDay()]);
    $prunedBefore = pruneEntry([
        'created_at' => now()->subDays(200),
        'before' => null,
        'after' => null,
        'pruned_at' => now()->subDays(100),
    ]);

    $this->artisan('change-log:prune')
        ->expectsOutputToContain('Pruned 0 change log entries')
        ->assertSuccessful();

    expect($boundary->fresh()->pruned_at)->toBeNull()
        ->and($boundary->fresh()->after)->toBe(['title' => 'New title'])
        ->and($recent->fresh()->pruned_at)->toBeNull()
        ->and($prunedBefore->fresh()->pruned_at)->toEqual(now()->subDays(100));
});

test('is idempotent', function () {
    config(['audit.change_log_retention_days' => 90]);
    $this->freezeSecond();

    $old = pruneEntry(['created_at' => now()->subDays(91)]);

    $this->artisan('change-log:prune')->assertSuccessful();
    $prunedAt = $old->fresh()->pruned_at;

    $this->artisan('change-log:prune')
        ->expectsOutputToContain('Pruned 0 change log entries')
        ->assertSuccessful();

    expect($old->fresh()->pruned_at)->toEqual($prunedAt)
        ->and($old->fresh()->before)->toBeNull()
        ->and(ChangeEntry::query()->count())->toBe(1);
});

test('refuses a retention period below one day', function () {
    config(['audit.change_log_retention_days' => 0]);
    $old = pruneEntry(['created_at' => now()->subYears(2)]);

    $this->artisan('change-log:prune')->assertFailed();

    expect($old->fresh()->pruned_at)->toBeNull()
        ->and($old->fresh()->after)->toBe(['title' => 'New title']);
});

test('undoing a pruned entry is refused and changes nothing', function () {
    config(['audit.change_log_retention_days' => 90]);
    $recorder = app(ChangeRecorder::class);
    $actor = User::factory()->editor()->create();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = Service::factory()->create([
        'name' => 'Stara nazwa',
        'description' => 'Opis uslugi',
        'slug' => 'stara-nazwa',
        'published' => true,
    ]);

    $recorder->update($set, $service, fn (): Service => app(UpdateService::class)->handle(
        $service,
        ['name' => 'Nowa nazwa'],
        $service->updated_at?->toIso8601String() ?? '',
        null,
        $actor,
    ));

    $entry = $set->entries()->sole();
    $entry->forceFill(['created_at' => now()->subDays(91)])->save();

    $this->artisan('change-log:prune')->assertSuccessful();

    $outcome = app(UndoChangeEntry::class)->handle($entry->fresh(), $actor);

    expect($outcome->refused)->toBe([['entryId' => $entry->id, 'reason' => 'pruned']])
        ->and($outcome->undone)->toBe([])
        ->and($outcome->conflicts)->toBe([])
        ->and($outcome->undoSetId)->toBeNull()
        ->and($service->fresh()->name)->toBe('Nowa nazwa')
        ->and($entry->fresh()->undone_at)->toBeNull()
        ->and(ChangeSet::query()->count())->toBe(1);
});

test('the command is scheduled daily on one server without overlapping', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'change-log:prune'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 0 * * *')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});
