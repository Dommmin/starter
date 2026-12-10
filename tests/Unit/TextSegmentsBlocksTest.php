<?php

use App\Services\Content\RichText\TextSegments;

test('captions and button labels are translated, addresses are not', function () {
    $document = ['type' => 'doc', 'content' => [
        ['type' => 'image', 'attrs' => ['mediaId' => 1, 'alt' => 'a', 'caption' => 'Our office']],
        ['type' => 'image', 'attrs' => ['mediaId' => 2, 'alt' => 'b']],
        ['type' => 'ctaButton', 'attrs' => ['href' => '/contact', 'label' => 'Write to us']],
    ]];
    $segments = new TextSegments;

    expect($segments->extract($document))->toBe(['Our office', 'Write to us']);

    $translated = $segments->replace($document, ['Nasze biuro', 'Napisz do nas']);

    expect($translated['content'][0]['attrs']['caption'])->toBe('Nasze biuro')
        ->and($translated['content'][2]['attrs'])->toBe(['href' => '/contact', 'label' => 'Napisz do nas']);
});
