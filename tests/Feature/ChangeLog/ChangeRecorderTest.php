<?php

use App\Actions\Content\CreatePage;
use App\Actions\Services\CreateService;
use App\Actions\Services\UpdateService;
use App\Data\Content\PageTranslationInputData;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Enums\PublicationStatus;
use App\Exceptions\ChangeSetClosed;
use App\Exceptions\ChangeSetFull;
use App\Models\ChangeEntry;
use App\Models\Page;
use App\Models\Service;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use Illuminate\Validation\ValidationException;

/**
 * A service the recorder can update.
 */
function recorderService(string $name = 'Stara nazwa', string $slug = 'stara-nazwa'): Service
{
    return Service::factory()->create([
        'name' => $name,
        'description' => 'Opis uslugi',
        'slug' => $slug,
        'published' => true,
    ]);
}

/**
 * The service with one field changed through the real action.
 */
function recorderUpdateService(Service $service, array $attributes, User $actor, ?string $expectedUpdatedAt = null): Service
{
    return app(UpdateService::class)->handle(
        $service,
        $attributes,
        $expectedUpdatedAt ?? $service->updated_at?->toIso8601String(),
        null,
        $actor,
    );
}

test('records a created page with its after snapshot', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = User::factory()->editor()->create();
    $set = $recorder->open($actor, ChangeSetSource::Assistant, 'Nowa strona');

    $page = $recorder->create($set, fn (): Page => app(CreatePage::class)->handle($actor, [
        'pl' => new PageTranslationInputData(
            title: 'Nowa strona',
            slug: 'nowa-strona',
            metaDescription: null,
            body: null,
            bodyMarkdown: 'Tresc strony',
            status: PublicationStatus::Draft,
        ),
    ]));

    $entry = ChangeEntry::query()->sole();

    expect($entry->change_set_id)->toBe($set->id)
        ->and($entry->position)->toBe(0)
        ->and($entry->operation)->toBe(ChangeOperation::Create)
        ->and($entry->subject_type)->toBe($page->getMorphClass())
        ->and($entry->subject_id)->toBe($page->id)
        ->and($entry->before)->toBeNull()
        ->and($entry->after)->toEqual($recorder->snapshot($page->fresh()))
        ->and($entry->after['translations']['pl']['title'])->toBe('Nowa strona')
        ->and($entry->after['_visibility'])->toBe('live');
});

test('records an update of a service with before and after', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = User::factory()->editor()->create();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = recorderService();
    $before = $recorder->snapshot($service->fresh());

    $updated = $recorder->update(
        $set,
        $service,
        fn (): Service => recorderUpdateService($service, ['name' => 'Nowa nazwa'], $actor),
    );

    $entry = ChangeEntry::query()->sole();

    expect($entry->operation)->toBe(ChangeOperation::Update)
        ->and($entry->subject_type)->toBe($service->getMorphClass())
        ->and($entry->subject_id)->toBe($service->id)
        ->and($entry->before)->toEqual($before)
        ->and($entry->after)->toEqual($recorder->snapshot($updated->fresh()))
        ->and($entry->before['name'])->toBe('Stara nazwa')
        ->and($entry->after['name'])->toBe('Nowa nazwa')
        ->and($entry->before['_visibility'])->toBe('visible')
        ->and($entry->after['_visibility'])->toBe('visible');
});

test('skips an update that changed nothing', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = User::factory()->editor()->create();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = recorderService();

    $recorder->update(
        $set,
        $service,
        fn (): Service => recorderUpdateService($service, ['name' => $service->name], $actor),
    );

    expect(ChangeEntry::query()->count())->toBe(0);
});

test('an exception inside the step leaves no entry and no change', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = User::factory()->editor()->create();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = recorderService();
    $before = $recorder->snapshot($service->fresh());

    // The version the step was loaded with is no longer the stored one.
    expect(fn (): Service => $recorder->update(
        $set,
        $service,
        fn (): Service => recorderUpdateService(
            $service,
            ['name' => 'Nowa nazwa'],
            $actor,
            $service->updated_at?->subMinute()->toIso8601String(),
        ),
    ))->toThrow(ValidationException::class);

    expect(ChangeEntry::query()->count())->toBe(0)
        ->and($recorder->snapshot($service->fresh()))->toEqual($before);
});

test('refuses the 51st entry without running the step', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = User::factory()->editor()->create();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = recorderService();

    foreach (range(0, 49) as $position) {
        ChangeEntry::factory()->for($set)->create([
            'position' => $position,
            'subject_type' => $service->getMorphClass(),
            'subject_id' => $service->id,
        ]);
    }

    $ran = false;

    expect(function () use ($recorder, $set, $service, $actor, &$ran): Service {
        return $recorder->update($set, $service, function () use ($service, $actor, &$ran): Service {
            $ran = true;

            return recorderUpdateService($service, ['name' => 'Nowa nazwa'], $actor);
        });
    })->toThrow(ChangeSetFull::class);

    expect($ran)->toBeFalse()
        ->and(ChangeEntry::query()->count())->toBe(50)
        ->and($service->fresh()->name)->toBe('Stara nazwa');
});

test('positions follow the call order', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = User::factory()->editor()->create();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);

    $first = $recorder->create($set, fn (): Service => app(CreateService::class)->handle([
        'name' => 'Pierwsza',
        'description' => 'Opis pierwszej',
        'slug' => 'pierwsza',
        'published' => true,
    ], null, $actor));

    $second = $recorder->create($set, fn (): Service => app(CreateService::class)->handle([
        'name' => 'Druga',
        'description' => 'Opis drugiej',
        'slug' => 'druga',
        'published' => false,
    ], null, $actor));

    $recorder->update(
        $set,
        $first,
        fn (): Service => recorderUpdateService($first, ['name' => 'Pierwsza po zmianie'], $actor),
    );

    $entries = $set->entries()->get();

    expect($entries->pluck('position')->all())->toBe([0, 1, 2])
        ->and($entries->pluck('subject_id')->all())->toBe([$first->id, $second->id, $first->id])
        ->and($entries->pluck('operation')->all())->toBe([
            ChangeOperation::Create,
            ChangeOperation::Create,
            ChangeOperation::Update,
        ])
        ->and($entries[1]->after['_visibility'])->toBe('hidden');
});

test('refuses a step that returns another record', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = User::factory()->editor()->create();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $first = recorderService('Pierwsza', 'pierwsza');
    $second = recorderService('Druga', 'druga');

    expect(fn (): Service => $recorder->update(
        $set,
        $first,
        fn (): Service => recorderUpdateService($second, ['name' => 'Druga nowa'], $actor),
    ))->toThrow(LogicException::class);

    expect(ChangeEntry::query()->count())->toBe(0)
        ->and($second->fresh()->name)->toBe('Druga');
});

test('refuses a record type the change log does not keep', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = User::factory()->editor()->create();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);

    expect(fn (): User => $recorder->create($set, fn (): User => $actor))
        ->toThrow(InvalidArgumentException::class);

    expect(ChangeEntry::query()->count())->toBe(0);
});

test('refuses to record into a set that is no longer open', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = User::factory()->editor()->create();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = recorderService();

    $set->forceFill(['status' => ChangeSetStatus::Published])->save();

    expect(fn (): Service => $recorder->update(
        $set,
        $service,
        fn (): Service => recorderUpdateService($service, ['name' => 'Nowa nazwa'], $actor),
    ))->toThrow(ChangeSetClosed::class);

    expect(fn (): Service => $recorder->create($set, fn (): Service => app(CreateService::class)->handle([
        'name' => 'Druga',
        'description' => 'Opis drugiej',
        'slug' => 'druga',
        'published' => true,
    ], null, $actor)))->toThrow(ChangeSetClosed::class);

    expect(ChangeEntry::query()->count())->toBe(0)
        ->and($service->fresh()->name)->toBe('Stara nazwa');
});

test('the limit can be bypassed for the bookkeeping of a publish', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = User::factory()->editor()->create();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = recorderService();

    foreach (range(0, 49) as $position) {
        ChangeEntry::factory()->for($set)->create([
            'position' => $position,
            'subject_type' => $service->getMorphClass(),
            'subject_id' => $service->id,
        ]);
    }

    $recorder->update(
        $set,
        $service,
        fn (): Service => recorderUpdateService($service, ['name' => 'Nowa nazwa'], $actor),
        bypassLimit: true,
    );

    expect(ChangeEntry::query()->count())->toBe(51)
        ->and($service->fresh()->name)->toBe('Nowa nazwa');
});
