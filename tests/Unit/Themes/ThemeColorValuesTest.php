<?php

use App\Themes\Color;
use App\Themes\Stored\StoredTheme;

/**
 * The editor reads the same file (theme-overrides.test.ts), so both sides agree.
 *
 * @return array{opaque: array<string, string>, translucent: list<string>, refused: list<string>}
 */
function themeColorValues(): array
{
    $path = dirname(__DIR__, 3).'/resources/js/pages/admin/themes/theme-colors.fixture.json';

    return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
}

test('an opaque colour is read as the browser reads it', function (string $value, string $hex) {
    expect(StoredTheme::isOverride('--accent', $value))->toBeTrue()
        ->and(Color::parse($value)->hex())->toBe($hex);
})->with(fn (): array => array_map(
    fn (string $value, string $hex): array => [$value, $hex],
    array_keys(themeColorValues()['opaque']),
    array_values(themeColorValues()['opaque']),
));

test('only the overlay takes a translucent colour', function (string $value) {
    expect(StoredTheme::isOverride('--overlay', $value))->toBeTrue()
        ->and(StoredTheme::isOverride('--accent', $value))->toBeFalse();
})->with(fn (): array => themeColorValues()['translucent']);

test('anything else is refused', function (string $value) {
    expect(StoredTheme::isOverride('--overlay', $value))->toBeFalse()
        ->and(StoredTheme::isOverride('--accent', $value))->toBeFalse();
})->with(fn (): array => themeColorValues()['refused']);
