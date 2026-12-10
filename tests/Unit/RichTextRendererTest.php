<?php

use App\Services\Content\RichTextRenderer;

/**
 * @param  list<array<string, mixed>>  $content
 * @return array<string, mixed>
 */
function doc(array $content): array
{
    return ['type' => 'doc', 'content' => $content];
}

/**
 * @param  list<array<string, mixed>>  $marks
 * @return array<string, mixed>
 */
function linkedText(string $href, array $marks = []): array
{
    return ['type' => 'paragraph', 'content' => [[
        'type' => 'text',
        'text' => 'link',
        'marks' => [['type' => 'link', 'attrs' => ['href' => $href, 'target' => '_self', 'onclick' => 'alert(1)']], ...$marks],
    ]]];
}

test('allowlisted nodes and marks render to html', function () {
    $html = (new RichTextRenderer(null))->toHtml(doc([
        ['type' => 'heading', 'attrs' => ['level' => 3], 'content' => [['type' => 'text', 'text' => 'Title']]],
        ['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'bold', 'marks' => [['type' => 'bold']]],
            ['type' => 'hardBreak'],
            ['type' => 'text', 'text' => 'code', 'marks' => [['type' => 'code']]],
        ]],
        ['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'item']]]]]]],
        ['type' => 'orderedList', 'attrs' => ['start' => 3], 'content' => [['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'three']]]]]]],
        ['type' => 'blockquote', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'quote']]]]],
        ['type' => 'horizontalRule'],
    ]));

    expect($html)->toBe(
        '<h3>Title</h3><p><strong>bold</strong><br><code>code</code></p>'
        .'<ul><li><p>item</p></li></ul><ol start="3"><li><p>three</p></li></ol>'
        .'<blockquote><p>quote</p></blockquote><hr>'
    );
});

test('links keep only an allowed href and get a safe rel', function (string $href) {
    $html = (new RichTextRenderer(null))->toHtml(doc([linkedText($href)]));

    expect($html)->toBe('<p><a rel="noopener noreferrer" href="'.htmlspecialchars($href).'">link</a></p>');
})->with(['https://example.com/a?b=1', 'http://example.com', 'mailto:hello@example.com']);

test('unsafe links lose the link mark', function (string $href) {
    $renderer = new RichTextRenderer(null);
    $html = $renderer->toHtml(doc([linkedText($href)]));

    expect($html)->toBe('<p>link</p>')
        ->and($renderer->violations(doc([linkedText($href)])))->toContain('invalid_link');
})->with(['javascript:alert(1)', ' JavaScript:alert(1)', 'java&#10;script:x', 'data:text/html,x', 'vbscript:x', '/relative', '//evil.example', 'https:evil', 'ftp://example.com']);

test('text is escaped and unknown nodes, marks and attributes never reach the html', function () {
    $renderer = new RichTextRenderer(null);
    $document = doc([
        ['type' => 'paragraph', 'attrs' => ['onclick' => 'alert(1)', 'class' => 'x', 'style' => 'color:red'], 'content' => [
            ['type' => 'text', 'text' => '<script>alert(1)</script>', 'marks' => [['type' => 'textStyle', 'attrs' => ['style' => 'x']]]],
        ]],
        ['type' => 'image', 'attrs' => ['src' => 'x', 'onerror' => 'alert(1)']],
        ['type' => 'iframe', 'content' => [['type' => 'text', 'text' => 'hidden']]],
        ['type' => 'heading', 'attrs' => ['level' => 1, 'onmouseover' => 'x'], 'content' => [['type' => 'text', 'text' => 'h']]],
    ]);

    $html = $renderer->toHtml($document);

    expect($html)->toBe('<p>&lt;script&gt;alert(1)&lt;/script&gt;</p><h2>h</h2>')
        ->and($html)->not->toContain('<script')
        ->and($html)->not->toContain('on')
        ->and($renderer->violations($document))->toContain('unknown_node', 'unknown_mark', 'invalid_heading');
});

test('sanitize keeps the allowed structure and drops everything else', function () {
    $sanitized = (new RichTextRenderer(null))->sanitize([
        'type' => 'doc',
        'attrs' => ['x' => 1],
        'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'a', 'marks' => [['type' => 'italic', 'attrs' => ['x' => 1]]]]]],
            ['type' => 'script', 'content' => []],
            'not a node',
        ],
    ]);

    expect($sanitized)->toBe(doc([
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'a', 'marks' => [['type' => 'italic']]]]],
    ]));
});

test('violations reject non documents, oversized and too deep documents', function () {
    $renderer = new RichTextRenderer(null);

    $deep = ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'x']]];
    for ($i = 0; $i < RichTextRenderer::MAX_DEPTH + 1; $i++) {
        $deep = ['type' => 'blockquote', 'content' => [$deep]];
    }

    expect($renderer->violations('<p>html</p>'))->toBe(['not_a_document'])
        ->and($renderer->violations(['type' => 'paragraph']))->toBe(['not_a_document'])
        ->and($renderer->violations(doc([['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => str_repeat('a', RichTextRenderer::MAX_BYTES)]]]])))->toBe(['too_large'])
        ->and($renderer->violations(doc([$deep])))->toBe(['too_deep'])
        ->and($renderer->violations(doc([])))->toBe([])
        ->and($renderer->toHtml(null))->toBe('');
});

/**
 * @param  array<string, mixed>  $attrs
 * @return array<string, mixed>
 */
function cell(string $type, string $text, array $attrs = []): array
{
    return [
        'type' => $type,
        'attrs' => $attrs,
        'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]],
    ];
}

test('tables render in a scroll container with bounded spans only', function () {
    $renderer = new RichTextRenderer(null);
    $document = doc([[
        'type' => 'table',
        'content' => [
            ['type' => 'tableRow', 'content' => [
                cell('tableHeader', 'Plan', ['colspan' => 2, 'rowspan' => 1, 'colwidth' => [120], 'style' => 'width:9px']),
            ]],
            ['type' => 'tableRow', 'content' => [
                cell('tableCell', 'Basic', ['colspan' => 1, 'rowspan' => 500]),
                cell('tableCell', '10'),
            ]],
        ],
    ]]);

    expect($renderer->violations($document))->toBe([])
        ->and($renderer->toHtml($document))->toBe(
            '<div data-table="true" tabindex="0"><table>'
            .'<tr><th colspan="2"><p>Plan</p></th></tr>'
            .'<tr><td><p>Basic</p></td><td><p>10</p></td></tr>'
            .'</table></div>'
        );
});

test('table nodes outside the table structure are rejected and dropped', function () {
    $renderer = new RichTextRenderer(null);
    $paragraph = ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'kept']]];
    $document = doc([
        cell('tableCell', 'stray cell'),
        ['type' => 'tableRow', 'content' => [cell('tableCell', 'stray row')]],
        ['type' => 'table', 'content' => [$paragraph]],
        ['type' => 'table', 'content' => [['type' => 'tableRow', 'content' => [$paragraph]]]],
        $paragraph,
    ]);

    expect($renderer->violations($document))->toBe(['invalid_structure'])
        ->and($renderer->toHtml($document))->toBe('<p>kept</p>');
});

test('alignment renders as a data attribute and only for allowed values', function () {
    $renderer = new RichTextRenderer(null);
    $aligned = fn (string $type, mixed $align, array $attrs = []): array => [
        'type' => $type,
        'attrs' => [...$attrs, 'textAlign' => $align],
        'content' => [['type' => 'text', 'text' => 'x']],
    ];

    expect($renderer->toHtml(doc([
        $aligned('heading', 'center', ['level' => 2]),
        $aligned('paragraph', 'right'),
        $aligned('paragraph', 'left'),
        $aligned('paragraph', null),
    ])))->toBe('<h2 data-align="center">x</h2><p data-align="right">x</p><p>x</p><p>x</p>');

    $unsafe = doc([$aligned('paragraph', 'center;background:url(//evil.example)')]);

    expect($renderer->violations($unsafe))->toBe(['invalid_align'])
        ->and($renderer->toHtml($unsafe))->toBe('<p>x</p>');
});

test('code blocks keep plain text only and underline renders', function () {
    $renderer = new RichTextRenderer(null);
    $document = doc([
        ['type' => 'codeBlock', 'attrs' => ['language' => 'php"><script>'], 'content' => [
            ['type' => 'text', 'text' => '<?php echo 1;', 'marks' => [['type' => 'bold']]],
        ]],
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'u', 'marks' => [['type' => 'underline']]]]],
    ]);

    expect($renderer->toHtml($document))->toBe('<pre><code>&lt;?php echo 1;</code></pre><p><u>u</u></p>')
        ->and($renderer->violations(doc([['type' => 'codeBlock', 'content' => [['type' => 'hardBreak']]]])))
        ->toBe(['invalid_structure']);
});
