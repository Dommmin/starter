<?php

namespace App\Data\Comments;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The discussion of one article translation with what the current visitor
 * may do: sign in, confirm the address or post.
 */
#[TypeScript]
class ArticleCommentsData extends Data
{
    /**
     * @param  list<CommentData>  $items
     * @param  int  $total  Visible comments, replies included.
     * @param  int  $batches  Loaded batches of threads; the next page asks for one more.
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $batches,
        public bool $hasMore,
        public bool $open,
        public bool $canPost,
        public ?string $loginUrl,
        public ?string $registerUrl,
        public ?string $verifyUrl,
        public ?string $storeUrl,
        public ?string $participantsUrl,
    ) {}
}
