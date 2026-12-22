<?php

use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\SaveSiteSettingsDraftTool;
use App\Enums\ChangeOperation;
use App\Enums\SocialNetwork;
use App\Models\ChangeSet;
use App\Models\SiteSetting;
use App\Models\SiteSettingTranslation;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use App\Support\Assistant\SiteSettingsProposal;
use Laravel\Ai\Tools\Request;

/**
 * @return array{0: SaveSiteSettingsDraftTool, 1: ChatToolContext}
 */
function settingsTool(?User $user = null, string $locale = 'en'): array
{
    $user ??= User::factory()->admin()->create();
    $context = new ChatToolContext($user, ChangeSet::factory()->create(['user_id' => $user->id]), $locale);

    return [new SaveSiteSettingsDraftTool($context), $context];
}

/**
 * @param  array<string, mixed>  $arguments
 * @return array<string, mixed>
 */
function proposeSettings(SaveSiteSettingsDraftTool $tool, array $arguments): array
{
    return json_decode((string) $tool->handle(new Request($arguments)), true, flags: JSON_THROW_ON_ERROR);
}

test('stores a proposal without changing the live settings', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa', 'city' => 'Gdańsk']);
    [$tool, $context] = settingsTool();

    $output = proposeSettings($tool, ['site_name' => 'Nowa nazwa', 'city' => 'Sopot']);

    $entry = $context->set->entries()->sole();

    expect($output['status'])->toBe('saved')
        ->and($output['editUrl'])->toContain('/admin/site-settings')
        ->and(SiteSetting::query()->firstOrFail()->site_name)->toBe('Stara nazwa')
        ->and(SiteSetting::query()->firstOrFail()->city)->toBe('Gdańsk')
        ->and($entry->operation)->toBe(ChangeOperation::Update)
        ->and($entry->subject_id)->toBe(SiteSetting::SINGLETON_ID)
        ->and($entry->before)->toEqual(['site_name' => 'Stara nazwa', 'city' => 'Gdańsk'])
        ->and($entry->after)->toEqual(['site_name' => 'Nowa nazwa', 'city' => 'Sopot']);
});

test('merges two proposals of one message into one entry', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa', 'city' => 'Gdańsk']);
    [$tool, $context] = settingsTool();

    proposeSettings($tool, ['site_name' => 'Nowa nazwa']);
    proposeSettings($tool, ['city' => 'Sopot', 'site_name' => 'Jeszcze nowsza']);

    $entry = $context->set->entries()->sole();

    expect($entry->before)->toEqual(['site_name' => 'Stara nazwa', 'city' => 'Gdańsk'])
        ->and($entry->after)->toEqual(['site_name' => 'Jeszcze nowsza', 'city' => 'Sopot']);
});

test('refuses keys outside the allowed list', function (string $key, mixed $value) {
    SiteSetting::factory()->create(['maintenance' => false, 'noindex' => false]);
    [$tool, $context] = settingsTool();

    $output = proposeSettings($tool, ['site_name' => 'Nowa nazwa', $key => $value]);

    expect($output['status'])->toBe('refused')
        ->and($context->set->entries()->count())->toBe(0)
        ->and(SiteSetting::query()->firstOrFail()->maintenance)->toBeFalse();
})->with([
    'maintenance' => ['maintenance', true],
    'noindex' => ['noindex', true],
    'chat widget' => ['chat_widget_id', 'abc'],
    'unknown network' => ['social_links', ['myspace' => 'https://myspace.example/x']],
]);

test('refuses an invalid email, a phone with letters and a javascript link', function (array $arguments) {
    SiteSetting::factory()->create();
    [$tool, $context] = settingsTool();

    $output = proposeSettings($tool, $arguments);

    expect($output['status'])->toBe('refused')
        ->and($output['message'])->not->toBe('')
        ->and($context->set->entries()->count())->toBe(0);
})->with([
    'email' => [['contact_email' => 'not-an-email']],
    'phone' => [['contact_phone' => '12ab34']],
    'javascript link' => [['social_links' => ['facebook' => 'javascript:alert(1)']]],
    'one bad value among good ones' => [['city' => 'Sopot', 'contact_email' => 'zly']],
]);

test('accepts social links as an https url', function () {
    SiteSetting::factory()->create(['social_links' => null]);
    [$tool, $context] = settingsTool();

    $output = proposeSettings($tool, ['social_links' => ['facebook' => 'https://facebook.com/firma']]);

    $entry = $context->set->entries()->sole();

    expect($output['status'])->toBe('saved')
        ->and($entry->before)->toEqual(['social_links.facebook' => null])
        ->and($entry->after)->toEqual(['social_links.facebook' => 'https://facebook.com/firma']);
});

test('writes tagline and footer text only for the language of the message', function () {
    $settings = SiteSetting::factory()->create();
    SiteSettingTranslation::factory()->for($settings, 'siteSetting')->create(['locale' => 'en', 'tagline' => 'Old tagline', 'footer_text' => null]);
    [$tool, $context] = settingsTool(locale: 'en');

    $output = proposeSettings($tool, ['tagline' => 'New tagline', 'footer_text' => 'New footer']);

    $entry = $context->set->entries()->sole();

    expect($output['status'])->toBe('saved')
        ->and($entry->before)->toEqual(['translations.en.tagline' => 'Old tagline', 'translations.en.footer_text' => null])
        ->and($entry->after)->toEqual(['translations.en.tagline' => 'New tagline', 'translations.en.footer_text' => 'New footer'])
        ->and(SiteSettingTranslation::query()->where('locale', 'en')->firstOrFail()->tagline)->toBe('Old tagline');
});

test('refuses a user without the permission', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa']);
    [$tool, $context] = settingsTool(User::factory()->editor()->create());

    $output = proposeSettings($tool, ['site_name' => 'Nowa nazwa']);

    expect($output['status'])->toBe('refused')
        ->and($output['message'])->toBe(ChatToolContext::DENIED)
        ->and($context->set->entries()->count())->toBe(0);
});

test('refuses a call that changes nothing', function () {
    SiteSetting::factory()->create(['site_name' => 'Ta sama']);
    [$tool, $context] = settingsTool();

    expect(proposeSettings($tool, [])['status'])->toBe('refused')
        ->and(proposeSettings($tool, ['site_name' => 'Ta sama'])['status'])->toBe('refused')
        ->and($context->set->entries()->count())->toBe(0);
});

test('counts as one entry toward the limit of 50', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa']);
    [$tool, $context] = settingsTool();

    for ($i = 0; $i < ChangeRecorder::MAX_ENTRIES - 1; $i++) {
        $context->set->entries()->create([
            'position' => $i,
            'subject_type' => 'faq',
            'subject_id' => $i + 1,
            'operation' => ChangeOperation::Create,
            'before' => null,
            'after' => ['question' => 'q'],
        ]);
    }

    expect(proposeSettings($tool, ['site_name' => 'Pierwsza'])['status'])->toBe('saved')
        ->and(proposeSettings($tool, ['city' => 'Sopot', 'site_name' => 'Druga'])['status'])->toBe('saved')
        ->and($context->set->entries()->count())->toBe(ChangeRecorder::MAX_ENTRIES);

});

test('refuses a proposal when the set is already full', function () {
    SiteSetting::factory()->create(['site_name' => 'Stara nazwa']);
    [$tool, $context] = settingsTool();

    for ($i = 0; $i < ChangeRecorder::MAX_ENTRIES; $i++) {
        $context->set->entries()->create([
            'position' => $i,
            'subject_type' => 'faq',
            'subject_id' => $i + 1,
            'operation' => ChangeOperation::Create,
            'before' => null,
            'after' => ['question' => 'q'],
        ]);
    }

    $output = proposeSettings($tool, ['site_name' => 'Nowa nazwa']);

    expect($output['status'])->toBe('refused')
        ->and($output['message'])->toBe(SaveSiteSettingsDraftTool::FULL);
});

test('the allowed list covers every social network', function () {
    $networks = array_map(fn (string $key): string => 'social_links.'.$key, SocialNetwork::values());

    expect(array_values(array_intersect(SiteSettingsProposal::FIELDS, $networks)))->toBe($networks);
});

test('proposes the seo title and description for the language of the message', function () {
    $settings = SiteSetting::factory()->create();
    SiteSettingTranslation::factory()->for($settings, 'siteSetting')->create(['locale' => 'pl', 'seo_title' => 'Stary tytuł', 'seo_description' => null]);
    [$tool, $context] = settingsTool(locale: 'pl');

    $output = proposeSettings($tool, ['seo_title' => 'Nowy tytuł', 'seo_description' => 'Nowy opis strony.']);

    $entry = $context->set->entries()->sole();

    expect($output['status'])->toBe('saved')
        ->and($entry->before)->toEqual(['translations.pl.seo_title' => 'Stary tytuł', 'translations.pl.seo_description' => null])
        ->and($entry->after)->toEqual(['translations.pl.seo_title' => 'Nowy tytuł', 'translations.pl.seo_description' => 'Nowy opis strony.'])
        ->and(SiteSettingTranslation::query()->where('locale', 'pl')->firstOrFail()->seo_title)->toBe('Stary tytuł');
});

test('keeps the length limits of the settings form for the seo texts', function (string $field, int $length) {
    SiteSetting::factory()->create();
    [$tool, $context] = settingsTool(locale: 'pl');

    $output = proposeSettings($tool, [$field => str_repeat('a', $length)]);

    expect($output['status'])->toBe('refused')
        ->and($context->set->entries()->count())->toBe(0);
})->with([
    'title over 70' => ['seo_title', 71],
    'description over 320' => ['seo_description', 321],
]);

test('an empty social link is a proposal to clear it, other empty values are ignored', function () {
    SiteSetting::factory()->create(['site_name' => 'Firma', 'contact_email' => 'a@example.com', 'social_links' => ['github' => 'https://github.com/starter', 'x' => 'https://x.com/starter']]);
    [$tool, $context] = settingsTool();

    $output = proposeSettings($tool, ['social_links' => ['github' => ''], 'site_name' => '', 'contact_email' => '', 'contact_phone' => ' ']);

    $entry = $context->set->entries()->sole();

    expect($output['status'])->toBe('saved')
        ->and($entry->before)->toEqual(['social_links.github' => 'https://github.com/starter'])
        ->and($entry->after)->toEqual(['social_links.github' => null])
        ->and(SiteSetting::query()->firstOrFail()->social_links)->toHaveKey('github');
});

test('clearing a social link that is already empty changes nothing', function () {
    SiteSetting::factory()->create(['social_links' => ['x' => 'https://x.com/starter']]);
    [$tool] = settingsTool();

    expect(proposeSettings($tool, ['social_links' => ['github' => '']])['status'])->toBe('refused');
});

test('an empty address field is a proposal to clear it', function () {
    SiteSetting::factory()->create(['address_line' => 'Piotrkowska 104/7', 'postal_code' => '90-001', 'city' => 'Łódź']);
    [$tool, $context] = settingsTool();

    $output = proposeSettings($tool, ['address_line' => '', 'postal_code' => ' ', 'city' => '']);

    $entry = $context->set->entries()->sole();

    expect($output['status'])->toBe('saved')
        ->and($entry->before)->toEqual(['address_line' => 'Piotrkowska 104/7', 'postal_code' => '90-001', 'city' => 'Łódź'])
        ->and($entry->after)->toEqual(['address_line' => null, 'postal_code' => null, 'city' => null])
        ->and(SiteSetting::query()->firstOrFail()->city)->toBe('Łódź');
});

test('clearing an address field that is already empty changes nothing', function () {
    SiteSetting::factory()->create(['address_line' => null, 'postal_code' => null, 'city' => null]);
    [$tool] = settingsTool();

    expect(proposeSettings($tool, ['address_line' => '', 'city' => ''])['status'])->toBe('refused');
});
