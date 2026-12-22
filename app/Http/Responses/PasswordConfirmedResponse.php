<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse as PasswordConfirmedResponseContract;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * Where a user lands after confirming the password. The confirmation screen
 * stores the page that asked for it (`intended`). The dialog opened over a
 * page after a rejected save stores nothing, so it falls back to the page the
 * request came from instead of the home page, and the retried save and its
 * toast appear where the user was.
 */
class PasswordConfirmedResponse implements PasswordConfirmedResponseContract
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 201);
        }

        return redirect()->intended(url()->previous(Fortify::redirects('password-confirmation')));
    }
}
