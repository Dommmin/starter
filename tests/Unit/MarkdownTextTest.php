<?php

use App\Services\Content\MarkdownText;

function markdown(): MarkdownText
{
    return new MarkdownText;
}

test('plain text keeps the words of every block', function () {
    $text = markdown()->plainText("# Title\n\nSome **bold** text.\n\n- one\n- two\n\n```php\necho 1;\n```\n");

    expect($text)->toBe('Title Some bold text. one two echo 1;');
});

test('line endings are normalised to lf', function () {
    expect(markdown()->normalize("a\r\nb\rc"))->toBe("a\nb\nc");
});

test('plain text drops raw html', function () {
    expect(markdown()->plainText("<div>raw</div>\n\nHello"))->toBe('Hello');
});

test('summary is the first non-empty paragraph shortened on a word boundary', function () {
    $summary = markdown()->summary("# Title\n\nLorem ipsum dolor sit amet consectetur.\n\nSecond paragraph.", 20);

    expect($summary)->toBe('Lorem ipsum dolor…');
});

test('summary is null when no paragraph has text', function () {
    expect(markdown()->summary("# Title\n\n---\n"))->toBeNull();
});

test('links are limited to http, https and mailto', function () {
    $links = markdown()->links('[a](https://example.com) [b](javascript:alert(1)) [c](mailto:hello@example.com) [d](/relative)');

    expect($links)->toBe(['https://example.com', 'mailto:hello@example.com']);
});

test('media ids come from media images only', function () {
    $markdown = '![alt](media:12) ![other](https://cdn.example.com/x.png) ![second](media:7)';

    expect(markdown()->mediaIds($markdown))->toBe([12, 7])
        ->and(markdown()->imageUrls($markdown))->toBe(['media:12', 'https://cdn.example.com/x.png', 'media:7']);
});

test('segments are the text nodes in document order', function () {
    $segments = markdown()->segments("# Title\n\nSome **bold** text.\n\n```\ncode\n```\n\n- one\n- two");

    expect($segments)->toBe(['Title', 'Some ', 'bold', ' text.', 'one', 'two']);
});

test('replace swaps the segments inside the source markdown', function () {
    $result = markdown()->replace("# Title\n\nSome **bold** text.", ['Nagłówek', 'Trochę ', 'pogrubionego', ' tekstu.']);

    expect($result)->toBe("# Nagłówek\n\nTrochę **pogrubionego** tekstu.");
});

test('replace rejects a different number of segments', function () {
    markdown()->replace('Hello **world**', ['Cześć']);
})->throws(InvalidArgumentException::class);

test('replace rejects a blank translation', function () {
    markdown()->replace('Hello', ['   ']);
})->throws(InvalidArgumentException::class);

test('replace rejects markdown it cannot match safely', function (string $source, array $segments) {
    markdown()->replace($source, $segments);
})->with([
    'escaped character' => ['A \\* star', ['A gwiazdka']],
    'text found in a code block first' => ["```\nfoo\n```\n\nfoo", ['bar']],
    'autolink' => ['<https://example.com>', ['https://inny.example.com']],
])->throws(InvalidArgumentException::class);
