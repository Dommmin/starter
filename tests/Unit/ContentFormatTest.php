<?php

use App\Enums\ContentFormat;
use App\Models\ArticleTranslation;
use App\Models\PageTranslation;
use Tests\TestCase;

// The translation models boot Laravel Scout, which needs the application.
uses(TestCase::class);

test('a translation with markdown has the markdown format', function (string $class) {
    $translation = new $class(['body_markdown' => '# Title']);

    expect($translation->contentFormat())->toBe(ContentFormat::Markdown);
})->with([
    'page' => [PageTranslation::class],
    'article' => [ArticleTranslation::class],
]);

test('a translation without markdown keeps the tiptap format', function (string $class) {
    $translation = new $class(['body' => ['type' => 'doc', 'content' => []]]);

    expect($translation->contentFormat())->toBe(ContentFormat::Tiptap);
})->with([
    'page' => [PageTranslation::class],
    'article' => [ArticleTranslation::class],
]);

test('a translation with neither body has the tiptap format', function (string $class) {
    $translation = new $class;

    expect($translation->contentFormat())->toBe(ContentFormat::Tiptap);
})->with([
    'page' => [PageTranslation::class],
    'article' => [ArticleTranslation::class],
]);
