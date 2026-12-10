<?php

namespace App\Services\ResponseCache;

use App\Http\Requests\Contact\StoreContactMessageRequest;
use Spatie\ResponseCache\Replacers\Replacer;
use Symfony\Component\HttpFoundation\Response;

/**
 * The contact form token records when the form was shown (spam trap and
 * expiry), so each view of a stored page gets a new one.
 */
class FormTokenReplacer implements Replacer
{
    private const string ISSUED = 'contact.issued_form_tokens';

    public static function remember(string $token): void
    {
        request()->attributes->set(self::ISSUED, [...request()->attributes->get(self::ISSUED, []), $token]);
    }

    public function prepareResponseToCache(Response $response): void
    {
        $content = (string) $response->getContent();

        foreach (request()->attributes->get(self::ISSUED, []) as $token) {
            // As is, and as written inside the JSON page data.
            $content = str_replace([$token, str_replace('/', '\/', $token)], $this->placeholder(), $content);
        }

        $response->setContent($content);
    }

    public function replaceInCachedResponse(Response $response): void
    {
        $content = (string) $response->getContent();

        if (str_contains($content, $this->placeholder())) {
            $response->setContent(str_replace($this->placeholder(), StoreContactMessageRequest::issueFormToken(), $content));
        }
    }

    private function placeholder(): string
    {
        return 'cached-form-token-'.hash_hmac('sha256', 'form-token', (string) config('app.key'));
    }
}
