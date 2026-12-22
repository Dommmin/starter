<?php

namespace App\Support\Assistant;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Uri;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * HTTP middleware for requests to the AI addresses set in the panel; other
 * requests pass through. Right before sending, the host is resolved and
 * checked again and the connection is pinned to those addresses, so a name
 * that starts pointing inside after saving (DNS rebinding) reaches nothing.
 * A redirect answer is an error: following it could send the prompt to a
 * server no check has seen. An HTTP proxy resolves names itself, so a server
 * behind one needs the same rule on the proxy.
 */
class GuardAiEndpointRequests
{
    /** Request option that asks for the same checks for any address set in the panel. */
    public const string OPTION = 'ai_panel_endpoint';

    public function __invoke(callable $handler): Closure
    {
        return function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
            if (($options[self::OPTION] ?? false) !== true && ! $this->targetsPanelEndpoint($request)) {
                return $handler($request, $options);
            }

            return $handler($request, $this->pinned($request, $options))->then(function (ResponseInterface $response): ResponseInterface {
                if ($response->getStatusCode() >= 300 && $response->getStatusCode() < 400) {
                    throw new RuntimeException('The AI API address answered with a redirect, which is not followed.');
                }

                return $response;
            });
        };
    }

    /**
     * Compares scheme, host and port only, so no way of writing a path can
     * leave a request to that server unguarded. Both sides are PSR-7 URIs:
     * lower case scheme and host, no default port.
     */
    private function targetsPanelEndpoint(RequestInterface $request): bool
    {
        $endpoint = app(AiCredentials::class)->panelEndpoint();

        if ($endpoint === null) {
            return false;
        }

        $panel = new Uri($endpoint);
        $uri = $request->getUri();

        return [$uri->getScheme(), $uri->getHost(), $uri->getPort()]
            === [$panel->getScheme(), $panel->getHost(), $panel->getPort()];
    }

    /**
     * @param  array<array-key, mixed>  $options
     * @return array<array-key, mixed>
     *
     * @throws RuntimeException When the host may no longer be called.
     */
    private function pinned(RequestInterface $request, array $options): array
    {
        // Guzzle streams without cURL, which would ignore the pin.
        if (($options['stream'] ?? false) === true) {
            throw new RuntimeException('A streamed response is not supported for an AI API address set in the panel.');
        }

        $uri = $request->getUri();
        $addresses = app(AiEndpointUrl::class)->connectionAddresses(trim($uri->getHost(), '[]'));

        if ($addresses === null) {
            throw new RuntimeException('The AI API address now points to a destination that is not allowed.');
        }

        if ($addresses !== []) {
            $port = $uri->getPort() ?? ($uri->getScheme() === 'http' ? 80 : 443);
            $targets = array_map(
                static fn (string $address): string => str_contains($address, ':') ? "[{$address}]" : $address,
                $addresses,
            );
            $curl = is_array($options['curl'] ?? null) ? $options['curl'] : [];
            $curl[CURLOPT_RESOLVE] = ["{$uri->getHost()}:{$port}:".implode(',', $targets)];
            $options['curl'] = $curl;
        }

        return $options;
    }
}
