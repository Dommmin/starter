<?php

namespace App\Http\Middleware;

use App\Services\ResponseCache\PageCache;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Clears the page cache after anything a signed-in user changes. Model events
 * cover most saves; this also catches reordering and tag assignments, which
 * write without them.
 */
class FlushPageCacheAfterChanges
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $signedIn = $request->user() !== null;
        $response = $next($request);

        if ($signedIn && ! $request->isMethodSafe() && $response->getStatusCode() < 400) {
            PageCache::clear();
        }

        return $response;
    }
}
