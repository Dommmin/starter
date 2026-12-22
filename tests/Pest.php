<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Assertion for the shared `adminMenu` prop: whether the sidebar draws the
 * entry, at any level or in the footer. The parts of a screen that only the
 * search lists (`searchOnly`) are not entries.
 */
function menuHasEntry(string $id, bool $expected = true): Closure
{
    return function (Collection $menu) use ($id, $expected): bool {
        $ids = function (array $items) use (&$ids): array {
            $drawn = array_filter($items, fn (array $item): bool => ! $item['searchOnly']);

            return array_merge(array_column($drawn, 'id'), ...array_map(fn (array $item): array => $ids($item['children']), array_values($drawn)));
        };

        $items = array_merge(...array_column($menu['groups'], 'items'), ...[$menu['footer']]);

        return in_array($id, $ids($items), true) === $expected;
    };
}
