<?php

namespace App\Http\Controllers\Settings;

use App\Actions\ApiTokens\IssueContentApiToken;
use App\Actions\ApiTokens\RevokeContentApiToken;
use App\Data\Settings\ApiTokenData;
use App\Data\Settings\ApiTokensPageData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ApiTokensRequest;
use App\Http\Requests\Settings\StoreApiTokenRequest;
use App\Models\Article;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

class ApiTokenController extends Controller
{
    public function index(ApiTokensRequest $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/api-tokens', new ApiTokensPageData(
            tokens: array_values($user->tokens()->latest('id')->get()
                ->map(fn (PersonalAccessToken $token): ApiTokenData => ApiTokenData::fromModel($token))
                ->all()),
            canIssue: $user->canUseContentApi(),
            canPublish: $user->can('publish', Article::class),
            endpoint: route('api.articles.store'),
        ));
    }

    public function store(StoreApiTokenRequest $request, IssueContentApiToken $issue): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $token = $issue->handle($user, $user, $request->boolean('publish'), $request->integer('days'), $request->string('name')->toString());

        // Flashed once: only its hash is stored.
        Inertia::flash('apiToken', $token->plainTextToken);

        return to_route('api-tokens.index');
    }

    public function destroy(ApiTokensRequest $request, int $token, RevokeContentApiToken $revoke): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $revoke->handle($user, $token);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('settings.apiTokens.revoked')]);

        return to_route('api-tokens.index');
    }
}
