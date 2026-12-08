<?php

use App\Services\Content\ArticleHeadings;
use App\Services\Content\MarkdownText;

function headingsOf(?string $html, ?string $markdown): array
{
    return (new ArticleHeadings(new MarkdownText))->of($html, $markdown);
}

test('second level markdown headings become plain text', function () {
    $markdown = <<<'MD'
    # Title

    ## **Bold** and [a link](https://example.com)

    ```bash
    ## a shell comment
    ```

    ### Third level

    ## `code` & more {#custom-id}

    Setext heading
    ---
    MD;

    expect(headingsOf(null, $markdown))->toBe(['Bold and a link', 'code & more', 'Setext heading']);
});

test('headings of a rich text body are read from its html', function () {
    expect(headingsOf('<h2>One</h2><p>x</p><h2><strong>Two</strong> &amp; a half</h2><h3>no</h3><h2>One</h2>', null))
        ->toBe(['One', 'Two & a half', 'One']);
});

test('fewer than three headings give no table of contents', function () {
    expect(headingsOf(null, "## One\n\n## Two"))->toBe([])
        ->and(headingsOf(null, null))->toBe([]);
});

test('empty headings do not count towards the minimum', function () {
    expect(headingsOf('<h2>One</h2><h2></h2><h2>Two</h2>', null))->toBe([])
        ->and(headingsOf('<h2>One</h2><h2></h2><h2>Two</h2><h2>Three</h2>', null))->toBe(['One', '', 'Two', 'Three']);
});
