<?php

use App\Actions\ChangeLog\DiscardChangeSet;
use App\Actions\ChangeLog\PublishChangeSet;
use App\Actions\ChangeLog\UndoChangeSet;
use App\Actions\Settings\UpdateSiteSettings;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\SavePageDraftTool;
use App\Ai\Tools\Chat\SaveSiteSettingsDraftTool;
use App\Data\ChangeLog\ChangeEntryData;
use App\Enums\AuditAction;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Models\AuditLog;
use App\Models\ChangeSet;
use App\Models\SiteSetting;
use App\Models\SiteSettingTranslation;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use Laravel\Ai\Tools\Request;

beforeEach(function (): void {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * A settings proposal of one chat message, ready to publish.
 *
 * @param  array<string, mixed>  $arguments
 * @return array{0: ChangeSet, 1: User}
 */
function settingsSet(array $arguments, ?User $user = null): array
{
    $user ??= User::factory()->admin()->create();
    $set = app(ChangeRecorder::class)->open($user, ChangeSetSource::Assistant, 'Podsumowanie');
    $tool = new SaveSiteSettingsDraftTool(new ChatToolContext($user, $set, 'en'));
    $output = json_decode((string) $tool->handle(new Request($arguments)), true, flags: JSON_THROW_ON_ERROR);

    expect($output['status'])->toBe('saved');

    return [$set, $user];
}

test('publishing applies the proposal and audits the changed keys', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa', 'city' => 'Gdańsk']);
    [$set, $user] = settingsSet(['site_name' => 'Nowa nazwa', 'tagline' => 'Nowe hasło']);

    $outcome = app(PublishChangeSet::class)->handle($set, $user);

    $log = AuditLog::query()->where('action', AuditAction::SiteSettingsUpdated->value)->latest('id')->firstOrFail();

    expect($outcome->published)->toHaveCount(1)
        ->and($outcome->conflicts)->toBe([])
        ->and(SiteSetting::query()->firstOrFail()->site_name)->toBe('Nowa nazwa')
        ->and(SiteSetting::query()->firstOrFail()->city)->toBe('Gdańsk')
        ->and(SiteSettingTranslation::query()->where('locale', 'en')->firstOrFail()->tagline)->toBe('Nowe hasło')
        ->and($set->fresh()->status)->toBe(ChangeSetStatus::Published)
        ->and(array_keys($log->changes ?? []))->toContain('site_name', 'en.tagline');
});

test('a manual change of the same field after the proposal is reported as a conflict and not overwritten', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa', 'city' => 'Gdańsk']);
    [$set, $user] = settingsSet(['site_name' => 'Nowa nazwa', 'city' => 'Sopot']);

    app(UpdateSiteSettings::class)->updateFields(['site_name' => 'Ręczna nazwa'], $user);

    $outcome = app(PublishChangeSet::class)->handle($set, $user);

    expect($outcome->published)->toBe([])
        ->and($outcome->conflicts)->toHaveCount(1)
        ->and($outcome->conflicts[0]['fields'])->toBe(['site_name'])
        ->and(SiteSetting::query()->firstOrFail()->site_name)->toBe('Ręczna nazwa')
        ->and(SiteSetting::query()->firstOrFail()->city)->toBe('Gdańsk')
        ->and($set->fresh()->status)->toBe(ChangeSetStatus::Open);
});

test('discarding the set leaves the live settings as they were', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa']);
    [$set, $user] = settingsSet(['site_name' => 'Nowa nazwa']);

    $outcome = app(DiscardChangeSet::class)->handle($set, $user);

    expect($outcome->undone)->toHaveCount(1)
        ->and($outcome->conflicts)->toBe([])
        ->and(SiteSetting::query()->firstOrFail()->site_name)->toBe('Stara nazwa')
        ->and($set->fresh()->status)->toBe(ChangeSetStatus::Discarded)
        ->and($set->entries()->sole()->undone_at)->not->toBeNull();
});

test('undoing a published set restores the earlier values', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa', 'social_links' => ['x' => 'https://x.com/old']]);
    [$set, $user] = settingsSet(['site_name' => 'Nowa nazwa', 'tagline' => 'Hasło', 'social_links' => ['facebook' => 'https://facebook.com/firma']]);
    app(PublishChangeSet::class)->handle($set, $user);

    $outcome = app(UndoChangeSet::class)->handle($set->fresh(), $user);

    $settings = SiteSetting::query()->firstOrFail();

    expect($outcome->undone)->toHaveCount(1)
        ->and($outcome->conflicts)->toBe([])
        ->and($settings->site_name)->toBe('Stara nazwa')
        ->and($settings->social_links)->toBe(['x' => 'https://x.com/old'])
        ->and(SiteSettingTranslation::query()->where('locale', 'en')->firstOrFail()->tagline)->toBeNull()
        ->and($outcome->undoSetId)->not->toBeNull();
});

test('undoing after a later manual change reports a conflict', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa', 'city' => 'Gdańsk']);
    [$set, $user] = settingsSet(['site_name' => 'Nowa nazwa', 'city' => 'Sopot']);
    app(PublishChangeSet::class)->handle($set, $user);

    app(UpdateSiteSettings::class)->updateFields(['site_name' => 'Ręczna nazwa'], $user);

    $outcome = app(UndoChangeSet::class)->handle($set->fresh(), $user);

    expect($outcome->undone)->toBe([])
        ->and($outcome->conflicts)->toHaveCount(1)
        ->and($outcome->conflicts[0]['fields'])->toBe(['site_name'])
        ->and(SiteSetting::query()->firstOrFail()->site_name)->toBe('Ręczna nazwa')
        ->and(SiteSetting::query()->firstOrFail()->city)->toBe('Sopot');
});

test('the entry shows the title "Ustawienia strony" and links to the settings page', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa']);
    [$set] = settingsSet(['site_name' => 'Nowa nazwa']);
    app()->setLocale('pl');

    $data = ChangeEntryData::fromEntry($set->entries()->sole());

    expect($data->subjectType)->toBe('site-settings')
        ->and($data->title)->toBe('Ustawienia strony')
        ->and($data->editUrl)->toBe(route('admin.site-settings.edit'))
        ->and($data->changedFields)->toBe(['site_name']);
});

test('updateFields refuses keys outside the allowed list', function () {
    SiteSetting::factory()->create(['maintenance' => false]);

    expect(fn () => app(UpdateSiteSettings::class)->updateFields(['maintenance' => true], User::factory()->admin()->create()))
        ->toThrow(InvalidArgumentException::class);

    expect(SiteSetting::query()->firstOrFail()->maintenance)->toBeFalse();
});

/**
 * A settings entry written straight into the set, as a stored proposal.
 *
 * @param  array<string, mixed>  $before
 * @param  array<string, mixed>  $after
 */
function storedSettingsEntry(User $owner, array $before, array $after): ChangeSet
{
    $set = app(ChangeRecorder::class)->open($owner, ChangeSetSource::Assistant);
    $set->entries()->create([
        'position' => 0,
        'subject_type' => (new SiteSetting)->getMorphClass(),
        'subject_id' => SiteSetting::SINGLETON_ID,
        'operation' => ChangeOperation::Update,
        'before' => $before,
        'after' => $after,
    ]);

    return $set;
}

test('undoing a mixed set with force never overwrites the manual edit that caused the publish conflict', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa']);
    $user = User::factory()->admin()->create();
    $set = app(ChangeRecorder::class)->open($user, ChangeSetSource::Assistant, 'Podsumowanie');
    $context = new ChatToolContext($user, $set, 'en');
    (new SavePageDraftTool($context))->handle(new Request(['title' => 'Nowa strona', 'body_markdown' => 'Treść']));
    (new SaveSiteSettingsDraftTool($context))->handle(new Request(['site_name' => 'Nowa nazwa']));

    app(UpdateSiteSettings::class)->updateFields(['site_name' => 'Ręczna nazwa'], $user);

    $publish = app(PublishChangeSet::class)->handle($set, $user);
    $settingsEntry = $set->entries()->where('subject_type', (new SiteSetting)->getMorphClass())->sole();

    expect($publish->published)->toHaveCount(1)
        ->and($publish->conflicts)->toHaveCount(1)
        ->and($set->fresh()->status)->toBe(ChangeSetStatus::Published);

    $outcome = app(UndoChangeSet::class)->handle($set->fresh(), $user, [$settingsEntry->id]);

    expect(SiteSetting::query()->firstOrFail()->site_name)->toBe('Ręczna nazwa')
        ->and($outcome->conflicts)->toBe([]);
});

test('a user without the settings permission cannot publish a proposal', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa']);
    $editor = User::factory()->editor()->create();
    $set = storedSettingsEntry($editor, ['site_name' => 'Stara nazwa'], ['site_name' => 'Nowa nazwa']);

    $outcome = app(PublishChangeSet::class)->handle($set, $editor);

    expect($outcome->published)->toBe([])
        ->and($outcome->refused)->toHaveCount(1)
        ->and($outcome->refused[0]['reason'])->toBe('forbidden')
        ->and(SiteSetting::query()->firstOrFail()->site_name)->toBe('Stara nazwa');
});

test('a user without the settings permission cannot undo a published proposal', function () {
    SiteSetting::factory()->create(['site_name' => 'Nowa nazwa']);
    $editor = User::factory()->editor()->create();
    $set = storedSettingsEntry($editor, ['site_name' => 'Stara nazwa'], ['site_name' => 'Nowa nazwa', '_published_by_set' => true]);
    $set->forceFill(['status' => ChangeSetStatus::Published])->save();

    $outcome = app(UndoChangeSet::class)->handle($set, $editor);

    expect($outcome->undone)->toBe([])
        ->and($outcome->refused)->toHaveCount(1)
        ->and($outcome->refused[0]['reason'])->toBe('forbidden')
        ->and(SiteSetting::query()->firstOrFail()->site_name)->toBe('Nowa nazwa');
});

test('a tampered key or value in a stored proposal is refused at publish and changes nothing', function (array $after) {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa', 'maintenance' => false]);
    $admin = User::factory()->admin()->create();
    $set = storedSettingsEntry($admin, array_map(fn () => null, $after), $after);

    $outcome = app(PublishChangeSet::class)->handle($set, $admin);

    $settings = SiteSetting::query()->firstOrFail();

    expect($outcome->published)->toBe([])
        ->and($outcome->refused)->toHaveCount(1)
        ->and($settings->site_name)->toBe('Stara nazwa')
        ->and($settings->maintenance)->toBeFalse()
        ->and($settings->social_links)->toBeNull()
        ->and($set->fresh()->status)->toBe(ChangeSetStatus::Open);
})->with([
    'unknown network' => [['social_links.javascript' => 'https://x.example']],
    'unlisted translation field' => [['translations.en.maintenance' => 'yes']],
    'unlisted setting' => [['maintenance' => '1']],
    'array value' => [['site_name' => ['a', 'b']]],
]);
