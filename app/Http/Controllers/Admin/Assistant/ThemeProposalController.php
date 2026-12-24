<?php

namespace App\Http\Controllers\Admin\Assistant;

use App\Actions\Assistant\ProposeTheme;
use App\Data\Admin\Assistant\ThemeProposalData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Assistant\ProposeThemeRequest;
use App\Models\User;
use App\Themes\ThemeResolver;
use Illuminate\Http\JsonResponse;

/**
 * Keeps a proposed theme as the draft of this session, which the form of a new
 * theme starts with. Nothing is saved; a failed proposal leaves the previous
 * draft or preview as it was.
 */
class ThemeProposalController extends Controller
{
    public function __invoke(ProposeThemeRequest $request, ProposeTheme $proposeTheme): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $draft = $proposeTheme->handle($user, $request->description(), app()->getLocale());

        $request->session()->forget(ThemeResolver::PREVIEW_KEY);
        $request->session()->put(ThemeResolver::DRAFT_KEY, $draft->toArray());

        return response()->json(new ThemeProposalData(
            url: route('admin.themes.create', ['source' => $draft->source]),
        ));
    }
}
