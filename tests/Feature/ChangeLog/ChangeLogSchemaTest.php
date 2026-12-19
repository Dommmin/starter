<?php

use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\Page;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

test('change log tables store a set with ordered entries', function () {
    $set = ChangeSet::factory()->for(User::factory()->editor())->create();
    $page = Page::factory()->create();

    ChangeEntry::factory()->for($set)->create([
        'position' => 0,
        'subject_type' => $page->getMorphClass(),
        'subject_id' => $page->id,
        'operation' => ChangeOperation::Create,
        'before' => null,
        'after' => ['title' => 'New page'],
    ]);

    ChangeEntry::factory()->for($set)->create([
        'position' => 1,
        'subject_type' => $page->getMorphClass(),
        'subject_id' => $page->id,
        'operation' => ChangeOperation::Update,
        'before' => ['title' => 'Old title'],
        'after' => ['title' => 'New title'],
    ]);

    $set->load(['entries.subject', 'user']);
    $entries = $set->entries;

    expect($entries->pluck('position')->all())->toBe([0, 1])
        ->and($entries->first()->operation)->toBe(ChangeOperation::Create)
        ->and($entries->first()->before)->toBeNull()
        ->and($entries->first()->after)->toBe(['title' => 'New page'])
        ->and($entries->last()->before)->toBe(['title' => 'Old title'])
        ->and($entries->last()->after)->toBe(['title' => 'New title'])
        ->and($entries->last()->subject)->toBeInstanceOf(Page::class)
        ->and($entries->last()->subject->id)->toBe($page->id)
        ->and($set->source)->toBe(ChangeSetSource::Assistant)
        ->and($set->status)->toBe(ChangeSetStatus::Open)
        ->and($set->user->id)->toBe($set->user_id);
});

test('deleting a set deletes its entries', function () {
    $set = ChangeSet::factory()->create();

    ChangeEntry::factory()->for($set)->create(['position' => 0]);
    ChangeEntry::factory()->for($set)->create(['position' => 1]);

    expect(ChangeEntry::query()->count())->toBe(2);

    $set->delete();

    expect(ChangeEntry::query()->count())->toBe(0);
});

test('migration rolls back cleanly', function () {
    // chat_message_runs references change_sets, so it rolls back with them.
    $this->artisan('migrate:rollback', ['--path' => [
        'database/migrations/2026_12_18_200000_create_change_sets_table.php',
        'database/migrations/2026_12_18_200001_create_change_entries_table.php',
        'database/migrations/2026_12_19_100001_create_chat_message_runs_table.php',
    ]])->assertSuccessful();

    expect(Schema::hasTable('change_entries'))->toBeFalse()
        ->and(Schema::hasTable('change_sets'))->toBeFalse();

    $this->artisan('migrate')->assertSuccessful();

    expect(Schema::hasTable('change_sets'))->toBeTrue()
        ->and(Schema::hasTable('change_entries'))->toBeTrue();
});
