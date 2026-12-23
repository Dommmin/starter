<?php

use App\Themes\Color;

test('black on white has the maximal contrast', function () {
    expect(Color::parse('#ffffff')->contrast(Color::parse('#000000')))->toEqualWithDelta(21.0, 0.01)
        ->and(Color::parse('#000000')->contrast(Color::parse('#ffffff')))->toEqualWithDelta(21.0, 0.01);
});

test('a hex colour survives the trip through oklch', function (string $hex) {
    expect(Color::parse($hex)->hex())->toBe($hex)
        ->and(Color::parse(Color::parse($hex)->css())->hex())->toBe($hex);
})->with(['#3366cc', '#ffd400', '#00ff88', '#0000ff', '#ff0000', '#000000', '#ffffff', '#808080']);

test('short hex and oklch() notations are read', function () {
    expect(Color::parse('#FA0')->hex())->toBe('#ffaa00')
        ->and(Color::parse(' oklch(100% 0 0) ')->hex())->toBe('#ffffff')
        ->and(Color::parse('oklch(0.55 0.2 262)')->css())->toBe('oklch(0.55 0.2 262)');
});

test('anything else is rejected', function (string $css) {
    Color::parse($css);
})->with([
    '', 'red', '#12', '#12345', '#gggggg', '3366cc', 'rgb(0 0 0)',
    'oklch(0.5 0.1)', 'oklch(0.5 0.1 200 / 0.5)', 'oklch(a b c)', 'oklch(0.5 0.1 200); }',
])->throws(InvalidArgumentException::class);

test('a colour outside sRGB is written with less chroma and the same lightness and hue', function () {
    $written = Color::parse(Color::parse('oklch(0.72 0.4 262)')->css());

    expect($written->lightness)->toEqualWithDelta(0.72, 0.0001)
        ->and($written->hue)->toEqualWithDelta(262.0, 0.01)
        ->and($written->chroma)->toBeLessThan(0.2)->toBeGreaterThan(0.1);
});

test('mixing takes a share of the other colour', function () {
    $white = Color::parse('#ffffff');
    $black = Color::parse('#000000');

    expect($white->mix($black, 0.0)->hex())->toBe('#ffffff')
        ->and($white->mix($black, 1.0)->hex())->toBe('#000000')
        ->and($white->mix($black, 0.25)->lightness)->toEqualWithDelta(0.75, 0.0001);
});

test('towards changes the lightness only as far as the contrast needs', function () {
    $white = Color::parse('#ffffff');
    $moved = Color::parse('#ffd400')->towards(Color::parse('#000000'), $white, 4.5);

    expect($moved->contrast($white))->toBeGreaterThanOrEqual(4.5)->toBeLessThan(4.7)
        ->and($moved->hue)->toEqualWithDelta(Color::parse('#ffd400')->hue, 0.5)
        ->and(Color::parse('#000000')->towards($white, $white, 4.5)->hex())->toBe('#000000');
});

test('towards returns the best it can reach when the minimum is out of reach', function () {
    $grey = Color::parse('#777777');

    expect($grey->towards(Color::parse('#000000'), $grey, 21.0)->hex())->toBe('#000000');
});

test('no hex colour moves by a step on its way through css()', function () {
    // The faces of the RGB cube, where rounding shows first, and one known case.
    $colours = ['#00effd'];

    foreach ([0, 255] as $fixed) {
        for ($a = 0; $a <= 255; $a += 5) {
            for ($b = 0; $b <= 255; $b += 5) {
                array_push($colours, sprintf('#%02x%02x%02x', $fixed, $a, $b), sprintf('#%02x%02x%02x', $a, $fixed, $b), sprintf('#%02x%02x%02x', $a, $b, $fixed));
            }
        }
    }

    $moved = array_filter($colours, function (string $hex): bool {
        // Twice: a written value is read and written again on its way to a theme.
        $written = Color::parse(Color::parse($hex)->css())->css();

        return Color::parse($written)->hex() !== $hex;
    });

    expect(array_values($moved))->toBe([]);
});

test('tiny numbers are written as css reads them', function () {
    $css = (new Color(0.00001, 0.00001, 0.001))->css();

    expect($css)->not->toContain('E')
        ->and(Color::parse($css)->hex())->toBe('#000000');
});
