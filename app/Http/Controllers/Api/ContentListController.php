<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ContentReadRequest;
use App\Http\Resources\Api\ArticleResource;
use App\Http\Resources\Api\ArticleSeriesResource;
use App\Http\Resources\Api\TagResource;
use App\Repositories\Content\ArticleRepository;
use App\Repositories\Content\TagRepository;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContentListController extends Controller
{
    public function articles(ContentReadRequest $request, ArticleRepository $articles): AnonymousResourceCollection
    {
        return ArticleResource::collection($articles->apiPage(50));
    }

    public function tags(ContentReadRequest $request, TagRepository $tags): AnonymousResourceCollection
    {
        return TagResource::collection($tags->all());
    }

    public function series(ContentReadRequest $request, ArticleRepository $articles): AnonymousResourceCollection
    {
        return ArticleSeriesResource::collection($articles->allSeriesWithParts());
    }
}
