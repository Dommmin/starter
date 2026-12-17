<?php

namespace App\Http\Controllers\Api;

use App\Actions\Content\SaveArticleFromFiles;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Articles\ArticleInputRules;
use App\Http\Requests\Api\ArticleFilesRequest;
use App\Http\Resources\Api\ArticleResource;
use App\Models\ArticleTranslation;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class ArticleController extends Controller
{
    /**
     * Create an article from markdown files, or update it while no visitor can
     * read it yet (409 afterwards: published articles are edited in the panel).
     */
    public function store(ArticleFilesRequest $request, ArticleInputRules $rules, SaveArticleFromFiles $save): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $existing = $request->article();

        abort_if(
            $existing?->translations->contains(fn (ArticleTranslation $translation): bool => $translation->isPublished() && $translation->published_at?->isPast() === true) === true,
            409,
            'The article is already published; edit it in the panel.',
        );

        $article = $save->handle($user, $existing, $rules->toInput($request->validated()), $request->tagNames(), $request->series());

        return ArticleResource::make($article->load('translations'))
            ->response()
            ->setStatusCode($existing === null ? 201 : 200);
    }
}
