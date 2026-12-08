<?php

namespace App\Data\Comments;

use App\Data\Reactions\ReactionData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One comment as the visitor may see it. Hidden and deleted placeholders
 * carry neither text nor author.
 */
#[TypeScript]
class CommentData extends Data
{
    /**
     * @param  list<CommentData>  $replies
     */
    public function __construct(
        public int $id,
        public ?string $authorName,
        public ?string $body,
        public string $createdAt,
        #[LiteralTypeScriptType("'visible' | 'pending' | 'hidden' | 'deleted'")]
        public string $state,
        public ?string $deleteUrl,
        public array $replies = [],
        public ?ReactionData $reactions = null,
    ) {}
}
