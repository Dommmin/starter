<?php

use App\Contracts\Search\PublicSearchType;
use App\Enums\SearchResultType;

// Każdy typ wyniku (enum) ma dokładnie jedno źródło w rejestrze: nowy case bez
// źródła, duplikat albo źródło bez case'a wywala ten test.
test('every search result type has exactly one registered source', function () {
    $registered = array_map(
        fn (PublicSearchType $source): string => $source->type()->value,
        iterator_to_array(app()->tagged(PublicSearchType::class)),
    );
    sort($registered);

    $expected = array_map(fn (SearchResultType $type): string => $type->value, SearchResultType::cases());
    sort($expected);

    expect($registered)->toBe($expected);
});
