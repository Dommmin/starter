<?php

use App\Actions\ChangeLog\DiscardChangeSet;
use App\Actions\ChangeLog\PublishChangeSet;
use App\Actions\ChangeLog\UndoChangeEntry;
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
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\SiteSetting;
use App\Models\SiteSettingTranslation;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use App\Support\Assistant\SiteSettingsProposal;
use Illuminate\Support\Facades\DB;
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
    [$set, $user] = settingsSet(['site_name' => 'Nowa nazwa']);
    app()->setLocale('pl');

    $data = ChangeEntryData::fromEntry($set->entries()->sole(), $user);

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

test('a settings proposal undone in the open set is not published', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa', 'contact_email' => 'stary@example.com']);
    [$set, $user] = settingsSet(['site_name' => 'Nowa nazwa', 'contact_email' => 'zly@example.com']);
    $entry = $set->entries()->sole();

    app(UndoChangeEntry::class)->handle($entry, $user);

    $outcome = app(PublishChangeSet::class)->handle($set->fresh(), $user);

    $settings = SiteSetting::query()->firstOrFail();

    expect($outcome->published)->toBe([])
        ->and($outcome->conflicts)->toBe([])
        ->and($outcome->refused)->toBe([])
        ->and($settings->site_name)->toBe('Stara nazwa')
        ->and($settings->contact_email)->toBe('stary@example.com')
        ->and($entry->fresh()->after)->not->toHaveKey('_published_by_set');
});

test('a pruned entry of the set is not published', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa']);
    [$set, $user] = settingsSet(['site_name' => 'Nowa nazwa']);
    $set->entries()->update(['pruned_at' => now()]);

    $outcome = app(PublishChangeSet::class)->handle($set->fresh(), $user);

    expect($outcome->published)->toBe([])
        ->and(SiteSetting::query()->firstOrFail()->site_name)->toBe('Stara nazwa');
});

test('undoing a published proposal never overwrites a manual change made after the check', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa']);
    [$set, $user] = settingsSet(['site_name' => 'Nowa nazwa']);
    app(PublishChangeSet::class)->handle($set, $user);
    $entry = $set->entries()->sole()->fresh();

    // The manual save lands exactly between the conflict check and the write.
    $injected = false;
    ChangeEntry::creating(function () use (&$injected): void {
        if ($injected) {
            return;
        }

        $injected = true;
        DB::table('site_settings')->update(['site_name' => 'Ręczna nazwa']);
    });

    $outcome = app(UndoChangeEntry::class)->handle($entry, $user);

    expect($outcome->undone)->toBe([])
        ->and($outcome->conflicts)->toHaveCount(1)
        // The injected save lives in the rolled back transaction of the undo
        // (the test cannot commit it separately), so the value that matters
        // is that the earlier text was never written back and nothing of the
        // failed undo stayed behind.
        ->and(SiteSetting::query()->firstOrFail()->site_name)->not->toBe('Stara nazwa')
        ->and($entry->fresh()->undone_at)->toBeNull()
        ->and(ChangeSet::query()->where('source', ChangeSetSource::Undo->value)->exists())->toBeFalse();
});

test('a settings entry carries before and after values of the allowlisted keys only', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa', 'social_links' => ['x' => 'https://x.com/old']]);
    [$set, $user] = settingsSet(['site_name' => 'Nowa nazwa', 'tagline' => 'Hasło']);
    $entry = $set->entries()->sole();
    // A tampered state: a key outside the list must never be shown.
    $entry->forceFill(['after' => [...$entry->after, 'maintenance' => '1', 'translations.en.secret' => 'x'], 'before' => [...$entry->before, 'maintenance' => '0']])->save();

    $data = ChangeEntryData::fromEntry($entry->fresh(), $user);

    expect($data->settingsChanges)->toBe([
        ['field' => 'site_name', 'before' => 'Stara nazwa', 'after' => 'Nowa nazwa'],
        ['field' => 'translations.en.tagline', 'before' => null, 'after' => 'Hasło'],
    ]);
});

test('an entry of a record carries no stored values', function () {
    [$set, $user] = [app(ChangeRecorder::class)->open($u = User::factory()->admin()->create(), ChangeSetSource::Assistant), $u];
    (new SavePageDraftTool(new ChatToolContext($user, $set, 'en')))->handle(new Request(['title' => 'Nowa strona', 'body_markdown' => 'Treść']));

    expect(ChangeEntryData::fromEntry($set->entries()->sole(), $user)->settingsChanges)->toBe([]);
});

test('every key the chat may propose has a label in each admin language', function (string $locale) {
    app()->setLocale($locale);

    foreach (SiteSettingsProposal::keys('en') as $key) {
        $field = (string) preg_replace('/^translations\./', '', $key);
        $field = str_starts_with($field, 'en.') ? substr($field, 3) : $field;

        expect(__('admin.revisions.diff.fields.'.$field))->not->toBe('admin.revisions.diff.fields.'.$field);
    }
})->with(['pl', 'en', 'de']);

test('publishing writes the seo texts to the translation, undo restores them and a manual change is a conflict', function () {
    $settings = SiteSetting::factory()->create();
    SiteSettingTranslation::factory()->for($settings, 'siteSetting')->create(['locale' => 'en', 'seo_title' => 'Old title', 'seo_description' => 'Old description']);
    [$set, $user] = settingsSet(['seo_title' => 'New title', 'seo_description' => 'New description']);

    app(PublishChangeSet::class)->handle($set, $user);

    $translation = SiteSettingTranslation::query()->where('locale', 'en')->firstOrFail();
    expect($translation->seo_title)->toBe('New title')
        ->and($translation->seo_description)->toBe('New description');

    app(UndoChangeSet::class)->handle($set->fresh(), $user);

    $translation = SiteSettingTranslation::query()->where('locale', 'en')->firstOrFail();
    expect($translation->seo_title)->toBe('Old title')
        ->and($translation->seo_description)->toBe('Old description');

    // Published again, then edited by hand: undoing must not overwrite it.
    [$second] = settingsSet(['seo_title' => 'Second title'], $user);
    app(PublishChangeSet::class)->handle($second, $user);
    app(UpdateSiteSettings::class)->updateFields(['translations.en.seo_title' => 'Manual title'], $user);

    $outcome = app(UndoChangeSet::class)->handle($second->fresh(), $user);

    expect($outcome->conflicts)->toHaveCount(1)
        ->and($outcome->conflicts[0]['fields'])->toBe(['translations.en.seo_title'])
        ->and(SiteSettingTranslation::query()->where('locale', 'en')->firstOrFail()->seo_title)->toBe('Manual title');
});

test('publishing a cleared social link empties it, undo restores it and a manual change is a conflict', function () {
    SiteSetting::factory()->create(['social_links' => ['github' => 'https://github.com/starter', 'x' => 'https://x.com/starter']]);
    [$set, $user] = settingsSet(['social_links' => ['github' => '']]);

    app(PublishChangeSet::class)->handle($set, $user);

    expect(SiteSetting::query()->firstOrFail()->social_links)->toEqual(['x' => 'https://x.com/starter']);

    app(UndoChangeSet::class)->handle($set->fresh(), $user);

    expect(SiteSetting::query()->firstOrFail()->social_links)->toEqual(['x' => 'https://x.com/starter', 'github' => 'https://github.com/starter']);

    // Cleared again, then set by hand: undoing the clearing is a conflict.
    [$second] = settingsSet(['social_links' => ['github' => '']], $user);
    app(PublishChangeSet::class)->handle($second, $user);
    app(UpdateSiteSettings::class)->updateFields(['social_links.github' => 'https://github.com/manual'], $user);

    $outcome = app(UndoChangeSet::class)->handle($second->fresh(), $user);

    expect($outcome->conflicts)->toHaveCount(1)
        ->and($outcome->conflicts[0]['fields'])->toBe(['social_links.github'])
        ->and(SiteSetting::query()->firstOrFail()->social_links)->toHaveKey('github', 'https://github.com/manual');
});

test('a manual change of a social link blocks publishing its clearing', function () {
    SiteSetting::factory()->create(['social_links' => ['github' => 'https://github.com/starter']]);
    [$set, $user] = settingsSet(['social_links' => ['github' => '']]);

    app(UpdateSiteSettings::class)->updateFields(['social_links.github' => 'https://github.com/manual'], $user);

    $outcome = app(PublishChangeSet::class)->handle($set, $user);

    expect($outcome->published)->toBe([])
        ->and($outcome->conflicts[0]['fields'])->toBe(['social_links.github'])
        ->and(SiteSetting::query()->firstOrFail()->social_links)->toEqual(['github' => 'https://github.com/manual']);
});

test('publishing a cleared address empties it, undo restores it and a manual change blocks it', function () {
    SiteSetting::factory()->create(['address_line' => 'Piotrkowska 104/7', 'postal_code' => '90-001', 'city' => 'Łódź']);
    [$set, $user] = settingsSet(['address_line' => '', 'postal_code' => '', 'city' => '']);

    app(PublishChangeSet::class)->handle($set, $user);

    $settings = SiteSetting::query()->firstOrFail();
    expect([$settings->address_line, $settings->postal_code, $settings->city])->toBe([null, null, null]);

    app(UndoChangeSet::class)->handle($set->fresh(), $user);

    $settings = SiteSetting::query()->firstOrFail();
    expect([$settings->address_line, $settings->postal_code, $settings->city])->toBe(['Piotrkowska 104/7', '90-001', 'Łódź']);

    [$second] = settingsSet(['city' => ''], $user);
    app(UpdateSiteSettings::class)->updateFields(['city' => 'Kraków'], $user);

    $outcome = app(PublishChangeSet::class)->handle($second, $user);

    expect($outcome->published)->toBe([])
        ->and($outcome->conflicts[0]['fields'])->toBe(['city'])
        ->and(SiteSetting::query()->firstOrFail()->city)->toBe('Kraków');
});
