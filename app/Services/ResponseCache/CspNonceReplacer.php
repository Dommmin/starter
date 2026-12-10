<?php

namespace App\Services\ResponseCache;

use Illuminate\Support\Facades\Vite;
use Spatie\ResponseCache\Replacers\Replacer;
use Symfony\Component\HttpFoundation\Response;

/**
 * A script nonce is valid for one response only: the stored page keeps a
 * placeholder and each view gets the nonce its policy header names.
 */
class CspNonceReplacer implements Replacer
{
    public function prepareResponseToCache(Response $response): void
    {
        // SetContentSecurityPolicy keeps an existing enforcing header, so a
        // stored one would pin every view to the old nonce.
        $response->headers->remove('Content-Security-Policy');
        $response->headers->remove('Content-Security-Policy-Report-Only');

        $nonce = Vite::cspNonce();

        if ($nonce !== null && $nonce !== '') {
            $this->swap($response, $nonce, $this->placeholder());
        }
    }

    public function replaceInCachedResponse(Response $response): void
    {
        $this->swap($response, $this->placeholder(), (string) Vite::cspNonce());
    }

    private function swap(Response $response, string $search, string $replace): void
    {
        $response->setContent(str_replace($search, $replace, (string) $response->getContent()));

        $links = $response->headers->get('Link');

        if ($links !== null) {
            $response->headers->set('Link', str_replace($search, $replace, $links));
        }
    }

    /** Derived from the app key, so text typed into content can never match it. */
    private function placeholder(): string
    {
        return 'cached-nonce-'.hash_hmac('sha256', 'csp-nonce', (string) config('app.key'));
    }
}
