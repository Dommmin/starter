<?php

namespace App\Support\Assistant;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Uri;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * HTTP middleware: a redirect answered by the AI address set in the panel is
 * an error. Following it could send the prompt to a server that address
 * check never saw, including an internal one. Other requests pass through.
 */
class BlockAiEndpointRedirects
{
    public function __invoke(callable $handler): Closure
    {
        return function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
            $endpoint = app(AiCredentials::class)->panelEndpoint();
            $promise = $handler($request, $options);

            // The client normalizes the request URI (lower case host, no
            // default port), so the stored address is normalized the same way.
            if ($endpoint === null || ! str_starts_with((string) $request->getUri(), rtrim((string) new Uri($endpoint), '/').'/')) {
                return $promise;
            }

            return $promise->then(function (ResponseInterface $response): ResponseInterface {
                if ($response->getStatusCode() >= 300 && $response->getStatusCode() < 400) {
                    throw new RuntimeException('The AI API address answered with a redirect, which is not followed.');
                }

                return $response;
            });
        };
    }
}
