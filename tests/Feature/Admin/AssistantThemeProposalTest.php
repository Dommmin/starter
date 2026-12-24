<?php

use App\Ai\Agents\ThemeProposalAgent;
use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\CustomTheme;
use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\User;
use App\Themes\ThemeResolver;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StructuredTextResponse;

const DESCRIPTION = ['description' => 'ciepły, dla piekarni'];

/** What the session held before the request. */
const EARLIER_DRAFT = ['theme_id' => null, 'source' => 'ocean', 'name' => 'Earlier', 'settings' => [], 'version' => null];

beforeEach(function () {
    config([
        'fortify.require_two_factor_for_admin' => false,
        'inertia.ssr.enabled' => false,
        'assistant.enabled' => true,
        'assistant.features.theme' => true,
        'assistant.monthly_token_budget' => 10_000,
        'ai.default' => 'anthropic',
        'ai.providers.anthropic.key' => 'synthetic-test-key',
    ]);
});

/** @param  array<string, mixed>  $overrides */
function fakeThemeProposal(array $overrides = []): void
{
    $structured = [
        'name' => 'Ciepła piekarnia', 'base' => 'studio',
        'primary' => '#b4521e', 'background' => '#fffaf3', 'text' => '#2a1c12',
        'headingFont' => 'fraunces', 'bodyFont' => 'base', 'radius' => 'medium', 'effect' => 'none',
        ...$overrides,
    ];

    ThemeProposalAgent::fake([new StructuredTextResponse(
        $structured,
        json_encode($structured, JSON_THROW_ON_ERROR),
        new TextUsage(900, 100),
        new Meta('anthropic', 'claude-haiku-5-5'),
    )])->preventStrayPrompts();
}

test('the proposal opens in the editor and changes nothing on the site', function () {
    fakeThemeProposal();
    SiteSetting::query()->delete();
    SiteSetting::factory()->create(['theme' => 'ocean']);
    $editor = route('admin.themes.create', ['source' => 'studio']);

    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('admin.assistant.theme'), DESCRIPTION)
        ->assertOk()
        ->assertExactJson(['url' => $editor]);

    ThemeProposalAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->contains('ciepły, dla piekarni'));
    $this->get($editor)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('draft.name', 'Ciepła piekarnia')
        ->where('draft.settings.primary', '#b4521e')
        ->where('draft.settings.bodyFont', null)
        ->where('theme', null));

    expect(CustomTheme::query()->count())->toBe(0)
        ->and(SiteSetting::query()->sole()->theme)->toBe('ocean');

    // Only this session sees the draft.
    $this->flushSession();
    auth()->logout();
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('theme.slug', 'ocean')->where('theme.preview', false));
});

test('a proposal replaces the preview of another theme', function () {
    fakeThemeProposal();

    $this->actingAs(User::factory()->admin()->create())
        ->withSession([ThemeResolver::PREVIEW_KEY => 'ocean'])
        ->postJson(route('admin.assistant.theme'), DESCRIPTION)
        ->assertOk()
        ->assertSessionMissing(ThemeResolver::PREVIEW_KEY)
        ->assertSessionHas(ThemeResolver::DRAFT_KEY.'.source', 'studio');
});

test('a failed proposal keeps the previous draft', function () {
    fakeThemeProposal(['primary' => 'orange']);

    $this->actingAs(User::factory()->admin()->create())
        ->withSession([ThemeResolver::DRAFT_KEY => EARLIER_DRAFT])
        ->postJson(route('admin.assistant.theme'), DESCRIPTION)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['description' => __('admin.themes.proposal.unusable')])
        ->assertSessionHas(ThemeResolver::DRAFT_KEY, EARLIER_DRAFT);
});

test('a provider failure keeps the previous draft', function () {
    ThemeProposalAgent::fake(fn () => throw new ProviderOverloadedException('synthetic'));

    $this->actingAs(User::factory()->admin()->create())
        ->withSession([ThemeResolver::DRAFT_KEY => EARLIER_DRAFT])
        ->postJson(route('admin.assistant.theme'), DESCRIPTION)
        ->assertServiceUnavailable()
        ->assertSessionHas(ThemeResolver::DRAFT_KEY, EARLIER_DRAFT);
});

test('a used up budget asks no provider', function () {
    config(['assistant.monthly_token_budget' => 0]);
    ThemeProposalAgent::fake();

    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('admin.assistant.theme'), DESCRIPTION)
        ->assertTooManyRequests()
        ->assertJsonPath('reason', 'budget');

    ThemeProposalAgent::assertNeverPrompted();
});

test('the endpoint does not exist while the feature is unavailable', function (array $config) {
    config($config);
    ThemeProposalAgent::fake();

    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('admin.assistant.theme'), DESCRIPTION)
        ->assertNotFound();

    ThemeProposalAgent::assertNeverPrompted();
})->with([
    'assistant disabled' => [['assistant.enabled' => false]],
    'feature disabled' => [['assistant.features.theme' => false]],
    'no API key' => [['ai.providers.anthropic.key' => null]],
]);

test('without the right to change site settings it is refused', function () {
    ThemeProposalAgent::fake();

    $this->actingAs(User::factory()->editor()->create())
        ->postJson(route('admin.assistant.theme'), DESCRIPTION)
        ->assertForbidden()
        ->assertSessionMissing(ThemeResolver::DRAFT_KEY);

    ThemeProposalAgent::assertNeverPrompted();
    expect(AuditLog::query()->count())->toBe(0);
});

test('the description is required and limited', function (string $description) {
    ThemeProposalAgent::fake();

    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('admin.assistant.theme'), ['description' => $description])
        ->assertJsonValidationErrors('description');

    ThemeProposalAgent::assertNeverPrompted();
})->with(['empty' => '', 'blank' => '   ', 'too long' => str_repeat('a', 501)]);

test('a proposal keeps the page cache', function () {
    fakeThemeProposal();
    config(['responsecache.enabled' => true, 'cache.stores.responses' => ['driver' => 'array', 'serialize' => false]]);
    $this->actingAs(User::factory()->admin()->create());
    Cache::store('responses')->put('stored-page', 'html');

    $this->postJson(route('admin.assistant.theme'), DESCRIPTION)->assertOk();

    expect(Cache::store('responses')->has('stored-page'))->toBeTrue();
});

test('the list offers a proposal only to those who may use it', function (bool $mayUpdate, bool $isEnabled, bool $expected) {
    config(['assistant.features.theme' => $isEnabled]);
    $role = Role::create(['name' => 'Look']);
    $role->syncPermissions([
        Permission::PanelAccess->value,
        Permission::SiteSettingsView->value,
        ...($mayUpdate ? [Permission::SiteSettingsUpdate->value] : []),
    ]);

    $this->actingAs(User::factory()->create()->assignRole($role))
        ->get(route('admin.themes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.suggest', $expected));
})->with([
    'may change themes' => [true, true, true],
    'only reads' => [false, true, false],
    'feature disabled' => [true, false, false],
]);
