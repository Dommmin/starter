<?php

namespace App\Observers;

use App\Enums\ReactionTarget;
use App\Models\Article;
use App\Models\Comment;
use App\Repositories\Reactions\ReactionRepository;

/**
 * Votes have no foreign key to their target, so they are removed here. Runs
 * also when the module is turned off: the data is still there.
 */
class ReactionTargetObserver
{
    public function __construct(private readonly ReactionRepository $reactions) {}

    public function forceDeleting(Article $article): void
    {
        // The database removes the comments itself, without model events.
        $this->reactions->forget(
            ReactionTarget::Comment,
            array_values(array_map(intval(...), Comment::query()->where('article_id', $article->id)->pluck('id')->all())),
        );
        $this->reactions->forget(ReactionTarget::Article, [$article->id]);
    }

    public function updated(Article|Comment $model): void
    {
        // An emptied placeholder is a removed comment.
        if ($model instanceof Comment && $model->wasChanged('deleted_at') && $model->deleted_at !== null) {
            $this->reactions->forget(ReactionTarget::Comment, [$model->id]);
        }
    }

    public function deleted(Article|Comment $model): void
    {
        // A trashed article can come back, so only comments lose votes here.
        if ($model instanceof Comment) {
            $this->reactions->forget(ReactionTarget::Comment, [$model->id]);
        }
    }
}
