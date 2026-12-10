<?php

namespace App\Services\Content\RichText;

use Tiptap\Core\Extension;

/**
 * Alignment of paragraphs and headings in the closed rich text schema. The
 * stored `textAlign` attribute renders as `data-align`, never as an inline
 * style, so the output works under a CSP without `unsafe-inline`.
 */
class TextAlign extends Extension
{
    /**
     * @var string
     */
    public static $name = 'textAlign';

    /**
     * @return array{alignments: list<string>}
     */
    public function addOptions()
    {
        return [
            'alignments' => [],
        ];
    }

    /**
     * @return list<array{types: list<string>, attributes: array<string, array<string, mixed>>}>
     */
    public function addGlobalAttributes()
    {
        return [
            [
                'types' => ['heading', 'paragraph'],
                'attributes' => [
                    'textAlign' => [
                        'renderHTML' => function (object $attributes): ?array {
                            $alignment = $attributes->textAlign ?? null;

                            return in_array($alignment, $this->options['alignments'], true)
                                ? ['data-align' => $alignment]
                                : null;
                        },
                    ],
                ],
            ],
        ];
    }
}
