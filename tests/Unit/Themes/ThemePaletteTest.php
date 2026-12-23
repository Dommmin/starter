<?php

use App\Themes\Color;
use App\Themes\Theme;
use App\Themes\ThemeContrast;
use App\Themes\ThemePalette;
use App\Themes\ThemeStylesheet;
use App\Themes\ThemeValidator;
use Tests\TestCase;

uses(TestCase::class);

function paletteTheme(string $primary, string $background = '#ffffff', string $text = '#1a1a1a'): Theme
{
    $tokens = (new ThemePalette)->derive(Color::parse($primary), Color::parse($background), Color::parse($text));

    return new class($tokens) extends Theme
    {
        /** @param array{light: array<string, string>, dark: array<string, string>} $palette */
        public function __construct(private array $palette) {}

        public function slug(): string
        {
            return 'derived';
        }

        public function tokens(): array
        {
            return $this->palette;
        }
    };
}

/**
 * The palette over app.css and the derived tokens, as the browser sees it.
 *
 * @param  'light'|'dark'  $mode
 * @return array<string, string>
 */
function paletteVariables(Theme $theme, string $mode): array
{
    return app(ThemeStylesheet::class)->resolved($theme, $mode);
}

function expectAccessible(Theme $theme): void
{
    foreach (['light', 'dark'] as $mode) {
        expect((new ThemeContrast)->failures(paletteVariables($theme, $mode)))->toBe([], $mode);
    }

    (new ThemeValidator)->validate($theme);
}

test('a derived palette keeps AA for any brand colour', function (string $primary) {
    expectAccessible(paletteTheme($primary));
})->with(['#ffd400', '#00ff88', '#0a0a0a', '#ffffff', '#d4145a', '#1e40af']);

test('a coloured background keeps AA', function (string $primary) {
    expectAccessible(paletteTheme($primary, '#fffaf3', '#2a1c12'));
})->with(['#b4531f', '#ffd400', '#1e40af']);

test('a grey brand colour does not tint the dark mode', function () {
    $theme = paletteTheme('#808080');

    expectAccessible($theme);

    foreach (['--background', '--foreground', '--primary'] as $token) {
        expect(Color::parse($theme->tokens()['dark'][$token])->chroma)->toBe(0.0, $token);
    }
});

test('the three chosen colours stay as they are in the light mode', function () {
    $light = paletteTheme('#00ff88', '#fffaf3', '#2a1c12')->tokens()['light'];

    expect(Color::parse($light['--primary'])->hex())->toBe('#00ff88')
        ->and(Color::parse($light['--background'])->hex())->toBe('#fffaf3')
        ->and(Color::parse($light['--foreground'])->hex())->toBe('#2a1c12');
});

test('the dark mode takes its hue from the brand colour and keeps it light enough', function () {
    $dark = paletteTheme('#1e40af')->tokens()['dark'];
    $background = Color::parse($dark['--background']);

    expect($background->lightness)->toBe(0.19)
        ->and($background->chroma)->toBe(0.03)
        ->and($background->hue)->toEqualWithDelta(Color::parse('#1e40af')->hue, 0.01)
        ->and(Color::parse($dark['--primary'])->lightness)->toBe(0.72);
});

test('both modes set the same opaque values', function () {
    $tokens = paletteTheme('#d4145a')->tokens();

    expect(array_keys($tokens['dark']))->toBe(array_keys($tokens['light']));

    foreach ([...array_values($tokens['light']), ...array_values($tokens['dark'])] as $value) {
        expect($value)->toMatch('/^(oklch\([\d.]+ [\d.]+ [\d.]+\)|black|white)$/');
    }
});

test('the button gradient moves away from the text on the button', function (string $primary, string $light) {
    expect(paletteTheme($primary)->tokens()['light']['--button-shade'])->toBe($light);
})->with([
    'black text on yellow' => ['#ffd400', 'white'],
    'white text on dark blue' => ['#1e40af', 'black'],
]);

test('no colour of the base theme is left but the listed ones', function () {
    $theme = paletteTheme('#d4145a');
    $printed = app(ThemeStylesheet::class)->tokens($theme);
    $colours = array_filter(Theme::TOKENS, fn (string $token): bool => preg_match('/^--(chart|destructive|sidebar|font|radius|control-radius|overlay)/', $token) !== 1);

    expect(array_diff($colours, array_keys($printed['light'])))->toBe([])
        ->and(array_diff($colours, array_keys($printed['dark'])))->toBe([]);
});

test('text too close to the background is reported', function () {
    $failures = (new ThemeContrast)->failures(paletteVariables(paletteTheme('#1e40af', '#ffffff', '#bbbbbb'), 'light'));

    expect($failures)->not->toBeEmpty()
        ->and($failures[0]['front'])->toBe('--foreground')
        ->and($failures[0]['back'])->toBe('--background')
        ->and($failures[0]['ratio'])->toBeLessThan(4.5)
        ->and($failures[0]['minimum'])->toBe(4.5);
});

test('the adjusted colours keep their contrast as painted in 8 bits', function () {
    $failures = [];

    for ($i = 0; $i < 300; $i++) {
        // A fixed scatter over the whole RGB cube.
        $primary = sprintf('#%06x', ($i * 2654435761) % 0x1000000);
        $background = ['#ffffff', '#fffaf3', '#e8eef8'][$i % 3];
        $palette = (new ThemePalette)->derive(Color::parse($primary), Color::parse($background), Color::parse('#1a1a1a'));

        foreach ($palette as $mode => $tokens) {
            $painted = fn (string $token): Color => Color::parse(Color::parse($tokens[$token])->hex());

            foreach ([
                ['--brand-text', '--background', 4.5],
                ['--muted-foreground', '--background', 4.5],
                ['--muted-foreground', '--muted', 4.5],
                ['--ring', '--background', 3.0],
                ['--input', '--background', 3.0],
            ] as [$front, $back, $minimum]) {
                $ratio = $painted($front)->contrast($painted($back));

                if ($ratio < $minimum) {
                    $failures[] = sprintf('%s %s on %s: %s on %s = %.3f', $mode, $primary, $background, $front, $back, $ratio);
                }
            }
        }
    }

    expect($failures)->toBe([]);
});

test('the shares of the palette table', function () {
    $light = (new ThemePalette)->derive(Color::parse('oklch(0.5 0.08 200)'), Color::parse('#ffffff'), Color::parse('#000000'))['light'];

    expect($light)->toMatchArray([
        '--secondary' => 'oklch(0.96 0 0)',
        '--muted' => 'oklch(0.96 0 0)',
        '--accent' => 'oklch(0.94 0.0096 200)',
        '--border' => 'oklch(0.88 0 0)',
        '--muted-foreground' => 'oklch(0.35 0 0)',
    ]);
});
