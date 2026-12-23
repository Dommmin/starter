<?php

use App\Themes\CustomCssValidator;

test('ordinary css passes', function (string $css) {
    expect((new CustomCssValidator)->error($css))->toBeNull();
})->with([
    'empty' => '',
    'media query' => '@media (width >= 600px) { main { padding: 2rem } }',
    'keyframes' => '@keyframes rise { from { opacity: 0 } to { opacity: 1 } }',
    'attribute selector' => "[data-slot='hero'] > h1 { letter-spacing: 1px }",
    'line breaks and tabs' => "main {\r\n\tcolor: var(--primary);\n}",
    'text in another alphabet' => 'main::before { content: "Zażółć" }',
    'the longest allowed' => str_repeat('a', 50_000),
]);

test('css that could leave its element or load something is refused', function (string $css) {
    expect((new CustomCssValidator)->error($css))->toBe('admin.themes.css.forbidden');
})->with([
    'closing tag' => 'main { color: red } </style><script>',
    'less than in a media query' => '@media (width < 600px) { main { color: red } }',
    'escape' => 'main { background: u\72l(//evil.test) }',
    'import' => '@import "//evil.test/a.css";',
    'import in capitals' => '@IMPORT "//evil.test/a.css";',
    'url' => 'main { background: url(//evil.test/a.png) }',
    'url in capitals' => 'main { background: URL(//evil.test/a.png) }',
    'image-set' => 'main { background: image-set("//evil.test/a.png" 1x) }',
    'prefixed image-set' => 'main { background: -webkit-image-set("//evil.test/a.png" 1x) }',
    'src' => 'main { background: src("//evil.test/a.png") }',
    'expression' => 'main { width: expression(alert(1)) }',
    'script address' => 'main { background: "javascript:alert(1)" }',
]);

test('characters that are not text are refused', function (string $css) {
    expect((new CustomCssValidator)->error($css))->toBe('admin.themes.css.characters');
})->with([
    'null byte' => "main { color: r\0ed }",
    'control character' => "main { color: r\x1Bed }",
    'broken UTF-8' => "main::before { content: '\xC3\x28' }",
]);

test('the length is limited in characters and in bytes', function (string $css, string $error) {
    expect((new CustomCssValidator)->error($css))->toBe($error);
})->with([
    'one character too many' => [str_repeat('a', 50_001), 'admin.themes.css.tooLong'],
    // MySQL keeps 65 535 bytes of a text column.
    'too many bytes' => [str_repeat('ż', 32_768), 'admin.themes.css.tooManyBytes'],
]);
