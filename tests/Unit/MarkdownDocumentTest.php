<?php

use App\Rules\MarkdownDocument;
use App\Services\Content\MarkdownText;

function markdownRule(): MarkdownDocument
{
    return new MarkdownDocument(new MarkdownText);
}

test('markdown without images is accepted', function () {
    expect(markdownRule()->violations("# Title\n\nSome **text** with a [link](https://example.com)."))->toBe([]);
});

test('a value that is not a string is refused', function (mixed $value) {
    expect(markdownRule()->violations($value))->toBe(['not_a_document']);
})->with([
    'array' => [[['type' => 'doc']]],
    'integer' => [1],
    'null' => [null],
]);

test('markdown over the size limit is refused', function () {
    $markdown = str_repeat('a', MarkdownDocument::MAX_BYTES + 1);

    expect(markdownRule()->violations($markdown))->toBe(['too_large']);
});

test('markdown at the size limit is accepted', function () {
    expect(markdownRule()->violations(str_repeat('a', MarkdownDocument::MAX_BYTES)))->toBe([]);
});

test('an image with an address is refused', function (string $markdown) {
    expect(markdownRule()->violations($markdown))->toBe(['invalid_image']);
})->with([
    'absolute url' => ['![alt](https://cdn.example.com/x.png)'],
    'relative path' => ['![alt](/storage/x.png)'],
    'data uri' => ['![alt](data:image/png;base64,AAAA)'],
]);

test('a media image is refused when no repository can verify it', function () {
    expect(markdownRule()->violations('![alt](media:12)'))->toBe(['invalid_image']);
});

test('more media images than the limit are refused', function () {
    $images = implode(' ', array_map(fn (int $id): string => "![alt](media:{$id})", range(1, MarkdownDocument::MAX_IMAGES + 1)));

    expect(markdownRule()->violations($images))->toBe(['invalid_image']);
});
