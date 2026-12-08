<?php

namespace App\Http\Controllers\Comments;

use App\Http\Controllers\Controller;
use App\Repositories\Comments\CommentRepository;
use App\Repositories\Content\ArticleRepository;
use App\Services\Localization\LocalizationManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mention suggestions: names of the people already in this discussion.
 */
class CommentParticipantController extends Controller
{
    public function __invoke(
        Request $request,
        ArticleRepository $articles,
        CommentRepository $comments,
        LocalizationManager $localization,
    ): JsonResponse {
        $locale = $localization->getCurrentLocale($request);
        $translation = $articles->findPublishedTranslation($locale, (string) $request->route('slug'));

        abort_if($translation === null || ! $translation->article->comments_enabled, 404);

        return response()->json($comments->participants($translation->article, $locale, (int) $request->user()?->getAuthIdentifier()));
    }
}
