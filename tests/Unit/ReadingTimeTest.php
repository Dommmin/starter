<?php

use App\Services\Content\ReadingTime;

test('minutes are rounded up at 200 words and never zero', function (int $words, int $minutes) {
    expect((new ReadingTime)->minutes(null, str_repeat('word ', $words)))->toBe($minutes);
})->with([[0, 1], [200, 1], [201, 2], [1000, 5]]);

test('markup and link addresses are not counted and polish words are', function () {
    $reader = new ReadingTime;
    $words = str_repeat('zażółć ', 199);

    expect($reader->minutes(null, $words.'[gęślą](https://example.com/a/b/c-d-e) https://example.com/x/y'))->toBe(1)
        ->and($reader->minutes('<p class="a b c">'.$words.'</p><p>jaźń</p><a href="/x/y/z">x</a>', null))->toBe(2);
});
