<?php

use App\Actions\Assistant\ProposeTheme;
use App\Actions\Themes\SaveCustomTheme;
use App\Ai\Agents\ThemeProposalAgent;
use App\Enums\AuditAction;
use App\Enums\Permission;
use App\Enums\VisualDirection;
use App\Exceptions\UnreadableTheme;
use App\Models\AuditLog;
use App\Models\CustomTheme;
use App\Models\User;
use App\Themes\Stored\StoredTheme;
use App\Themes\Stored\ThemeDraft;
use App\Themes\Stored\ThemeDrafts;
use App\Themes\ThemeCatalogue;
use App\Themes\ThemeReadability;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StructuredTextResponse;

beforeEach(function () {
    config([
        'assistant.enabled' => true,
        'assistant.features.theme' => true,
        'ai.default' => 'anthropic',
        'ai.providers.anthropic.key' => 'synthetic-test-key',
    ]);
});

/** @param  array<string, mixed>  $overrides */
function themeOutput(array $overrides = []): StructuredTextResponse
{
    $structured = [
        'name' => 'Ciepła piekarnia',
        'base' => 'studio',
        'primary' => '#b4521e',
        'background' => '#fffaf3',
        'text' => '#2a1c12',
        'headingFont' => 'fraunces',
        'bodyFont' => 'base',
        'radius' => 'medium',
        'effect' => 'none',
        ...$overrides,
    ];

    return new StructuredTextResponse(
        $structured,
        json_encode($structured, JSON_THROW_ON_ERROR),
        new TextUsage(900, 100),
        new Meta('anthropic', 'claude-haiku-5-5'),
    );
}

/** @param  array<string, mixed>  $output */
function proposedDraft(array $output = [], ?User $actor = null): ThemeDraft
{
    ThemeProposalAgent::fake([themeOutput($output)])->preventStrayPrompts();

    return app(ProposeTheme::class)->handle($actor ?? User::factory()->admin()->create(), 'ciepły, dla piekarni', 'pl');
}

/** @return list<string> The pairs of the drafted theme nobody could read. */
function unreadablePairs(ThemeDraft $draft): array
{
    $theme = app(ThemeCatalogue::class)->make(app(ThemeDrafts::class)->record($draft));

    return array_map(fn ($failure): string => "{$failure->mode} {$failure->front}", app(ThemeReadability::class)->failures($theme));
}

test('a description becomes a draft of a new theme', function () {
    $draft = proposedDraft();

    expect($draft->toArray())->toEqual([
        'theme_id' => null,
        'source' => 'studio',
        'name' => 'Ciepła piekarnia',
        'version' => null,
        'settings' => [
            'primary' => '#b4521e',
            'background' => '#fffaf3',
            'text' => '#2a1c12',
            'headingFont' => 'fraunces',
            'radius' => 'medium',
            'effect' => 'none',
        ],
    ])
        ->and(unreadablePairs($draft))->toBe([])
        ->and(CustomTheme::query()->count())->toBe(0);
});

test('css, overrides and unknown fields never reach the draft', function () {
    $holder = User::factory()->admin()->create();
    $holder->givePermissionTo(Permission::ThemesAdvanced->value);

    $draft = proposedDraft([
        'custom_css' => 'body { display: none }',
        'overrides' => ['light' => ['--card' => '#000000']],
        '--card' => '#000000',
    ], $holder);

    expect($draft->advanced)->toBe([])
        ->and(array_diff(array_keys($draft->settings), StoredTheme::SETTINGS))->toBe([]);
});

test('an unusable proposal is refused', function (array $output) {
    expect(fn () => proposedDraft($output))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toHaveKeys(['description']));
})->with([
    'unknown base' => [['base' => 'missing']],
    'base that is no text' => [['base' => ['studio']]],
    'bad colour' => [['primary' => 'orange']],
    'missing colour' => [['background' => '']],
]);

test('a stored theme cannot be the base', function () {
    $stored = CustomTheme::factory()->create();

    expect(fn () => proposedDraft(['base' => $stored->slug]))->toThrow(ValidationException::class);
});

test('a bad optional value falls back to the base', function () {
    $draft = proposedDraft(['radius' => 'huge', 'headingFont' => 'comic-sans', 'effect' => ['snow']]);

    expect(array_keys($draft->settings))->toBe(['primary', 'background', 'text']);
});

test('a proposed layout is taken only from the known ones', function (mixed $layout, ?string $expected) {
    expect(proposedDraft(['layout' => $layout])->settings['layout'] ?? null)->toBe($expected);
})->with([
    'known' => ['editorial', 'editorial'],
    'as in the base' => ['base', null],
    'unknown' => ['magazine', null],
    'no text' => [['editorial'], null],
]);

test('the assistant is offered every layout and told what it looks like', function () {
    $agent = new ThemeProposalAgent('pl', ['studio' => ['name' => 'Studio', 'description' => 'Neutral.']]);
    $layouts = array_values(array_diff(array_column(VisualDirection::cases(), 'value'), ['default']));
    $schema = $agent->schema(new JsonSchemaTypeFactory);

    expect($schema['layout']->toArray()['enum'])->toBe(['base', ...$layouts]);

    foreach ($layouts as $layout) {
        expect((string) $agent->instructions())->toContain("{$layout} ");
    }
});

test('text too weak on its background is corrected', function () {
    $draft = proposedDraft(['background' => '#ffffff', 'text' => '#cccccc']);

    expect($draft->settings['text'])->not->toBe('#cccccc')
        ->and(unreadablePairs($draft))->toBe([]);
});

test('a dark background is proposed but cannot be saved by a client', function () {
    $client = User::factory()->admin()->create();
    $draft = proposedDraft(['background' => '#14100c', 'text' => '#f5efe6'], $client);

    expect(unreadablePairs($draft))->not->toBe([])
        ->and(fn () => app(SaveCustomTheme::class)->create($client, $draft->source, 'Dark', $draft->settings))
        ->toThrow(UnreadableTheme::class);
});

test('a useless name is cleaned or left empty', function (mixed $name, ?string $expected) {
    expect(proposedDraft(['name' => $name])->name)->toBe($expected);
})->with([
    'blank' => ['   ', null],
    'control character' => ["Pie\u{0007}karnia", 'Piekarnia'],
    'too long' => [str_repeat('a', 200), str_repeat('a', 80)],
    'no text' => [['Piekarnia'], null],
]);

test('the audit entry holds no description', function () {
    $actor = User::factory()->admin()->create();
    proposedDraft(actor: $actor);

    $entry = AuditLog::query()->sole();
    expect($entry->action)->toBe(AuditAction::AssistantSuggested)
        ->and($entry->actor_id)->toBe($actor->id)
        ->and($entry->subject_type)->toBe((new CustomTheme)->getMorphClass())
        ->and($entry->changes['feature'])->toEqual(['old' => null, 'new' => 'theme'])
        ->and($entry->changes['tokens'])->toEqual(['old' => null, 'new' => 1000])
        ->and(json_encode($entry->changes, JSON_UNESCAPED_UNICODE))->not->toContain('piekarni');
});
