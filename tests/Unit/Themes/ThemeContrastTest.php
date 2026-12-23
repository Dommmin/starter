<?php

use App\Themes\ThemeContrast;

test('var() and calc() inside a token are resolved', function () {
    $variables = [
        '--hue' => '260',
        '--base' => 'oklch(0.5 0.1 calc(var(--hue) + 2))',
        '--alias' => 'var(--base)',
    ];

    expect((new ThemeContrast)->color('--alias', $variables)->css())->toBe('oklch(0.5 0.1 262)');
});

test('a token that cannot be measured is an error, never a pass', function (array $variables) {
    (new ThemeContrast)->color('--a', $variables);
})->with([
    'missing token' => [[]],
    'missing reference' => [['--a' => 'var(--b)']],
    'reference loop' => [['--a' => 'var(--b)', '--b' => 'var(--a)']],
    'translucent' => [['--a' => 'oklch(0.5 0.1 200 / 0.5)']],
    'unreadable calc' => [['--a' => 'oklch(0.5 0.1 calc(2 * 3))']],
    'not a colour' => [['--a' => 'black']],
])->throws(InvalidArgumentException::class);

test('failures() rejects a set of variables with a missing token', function () {
    (new ThemeContrast)->failures(['--foreground' => 'oklch(0 0 0)']);
})->throws(InvalidArgumentException::class);

test('a calc() built on another calc() is resolved', function () {
    $variables = [
        '--hue' => 'calc(250 + 10)',
        '--a' => 'oklch(0.5 0.1 calc(var(--hue) + 2))',
    ];

    expect((new ThemeContrast)->color('--a', $variables)->css())->toBe('oklch(0.5 0.1 262)');
});
