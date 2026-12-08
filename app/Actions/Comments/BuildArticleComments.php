<?php

namespace App\Actions\Comments;

use App\Actions\Reactions\BuildReactions;
use App\Data\Comments\ArticleCommentsData;
use App\Data\Comments\CommentData;
use App\Data\Reactions\ReactionData;
use App\Enums\CommentStatus;
use App\Enums\Module;
use App\Enums\ReactionTarget;
use App\Models\ArticleTranslation;
use App\Models\Comment;
use App\Models\User;
use App\Repositories\Comments\CommentRepository;
use App\Services\Localization\LocalizedUrlGenerator;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Fortify\Features;

class BuildArticleComments
{
    public const int THREADS_PER_BATCH = 20;

    private const int MAX_BATCHES = 50;

    public function __construct(
        private readonly CommentRepository $comments,
        private readonly LocalizedUrlGenerator $urls,
        private readonly BuildReactions $reactions,
    ) {}

    public function handle(ArticleTranslation $translation, ?User $viewer, int $batches): ArticleCommentsData
    {
        $article = $translation->article;
        $locale = $translation->locale;
        $batches = max(1, min(self::MAX_BATCHES, $batches));
        $limit = $batches * self::THREADS_PER_BATCH;

        $roots = $this->comments->threads($article, $locale, $viewer, $limit + 1);

        $shown = $roots->take($limit);

        if ($viewer !== null && $roots->count() > $limit) {
            $shown = $shown->concat($this->comments->ownNewThreads($article, $locale, $viewer, $shown->modelKeys()));
        }

        $reactions = $this->reactionsFor($shown, $viewer, $locale);

        $items = [];
        foreach ($shown as $root) {
            $items[] = $this->present($root, $viewer, $locale, $root->replies->all(), $reactions);
        }

        $open = $article->comments_enabled;
        $verified = $viewer !== null && $viewer->hasVerifiedEmail();
        $canPost = $open && $verified;
        $slug = ['slug' => $translation->slug];

        return new ArticleCommentsData(
            items: $items,
            total: $this->comments->countVisible($article, $locale),
            batches: $batches,
            hasMore: $roots->count() > $limit,
            open: $open,
            canPost: $canPost,
            loginUrl: $open && $viewer === null ? $this->urls->url('login', [], $locale) : null,
            registerUrl: $open && $viewer === null && Features::enabled(Features::registration())
                ? $this->urls->url('register', [], $locale)
                : null,
            verifyUrl: $open && $viewer !== null && ! $verified ? $this->urls->url('verification.notice', [], $locale) : null,
            storeUrl: $canPost ? $this->urls->url('comments.store', $slug, $locale) : null,
            participantsUrl: $canPost ? $this->urls->url('comments.participants', $slug, $locale) : null,
        );
    }

    /**
     * Votes of the approved comments on the page, loaded at once.
     *
     * @param  Collection<int, Comment>  $roots
     * @return array<int, ReactionData>
     */
    private function reactionsFor(Collection $roots, ?User $viewer, string $locale): array
    {
        if (! Module::Reactions->isEnabled()) {
            return [];
        }

        $targets = [];
        foreach ($roots as $root) {
            foreach ([$root, ...$root->replies] as $comment) {
                if ($comment->deleted_at === null && $comment->status === CommentStatus::Approved) {
                    $targets[$comment->id] = ['reactions.comment', ['comment' => $comment->id]];
                }
            }
        }

        return $this->reactions->handle(ReactionTarget::Comment, $targets, $viewer, $locale);
    }

    /**
     * @param  array<int, Comment>  $replies
     * @param  array<int, ReactionData>  $reactions
     */
    private function present(Comment $comment, ?User $viewer, string $locale, array $replies, array $reactions): CommentData
    {
        $state = match (true) {
            $comment->deleted_at !== null => 'deleted',
            $comment->status === CommentStatus::Hidden => 'hidden',
            $comment->status === CommentStatus::Pending => 'pending',
            default => 'visible',
        };
        $readable = $state === 'visible' || $state === 'pending';

        return new CommentData(
            id: $comment->id,
            authorName: $readable ? $comment->author?->name : null,
            body: $readable ? $comment->body : null,
            createdAt: (string) $comment->created_at?->toIso8601String(),
            state: $state,
            deleteUrl: $readable && $viewer !== null && $viewer->can('delete', $comment)
                ? $this->urls->url('comments.destroy', ['comment' => $comment->id], $locale)
                : null,
            replies: array_values(array_map(
                fn (Comment $reply): CommentData => $this->present($reply, $viewer, $locale, [], $reactions),
                $replies,
            )),
            reactions: $reactions[$comment->id] ?? null,
        );
    }
}
