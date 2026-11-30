<?php

namespace App\Support\Assistant;

/**
 * Whether an AI API address from the panel may be used: https only, no
 * credentials, query or fragment, and every address of the host public.
 * Local and private addresses (also over http) need the server setting
 * AI_ALLOW_PRIVATE_URLS. The check runs when the address is saved, so it
 * cannot stop a name that starts pointing inside later; redirects are
 * refused separately ({@see BlockAiEndpointRedirects}).
 */
class AiEndpointUrl
{
    public function __construct(private readonly HostResolver $resolver) {}

    public function isAllowed(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return false;
        }

        $scheme = strtolower($parts['scheme']);

        if ($scheme !== 'https' && $scheme !== 'http') {
            return false;
        }

        $allowPrivate = config('assistant.allow_private_urls') === true;
        $public = $this->isPublicHost(strtolower(trim($parts['host'], '[]')));

        if ($scheme === 'http') {
            return $allowPrivate && ! $public;
        }

        return $public || $allowPrivate;
    }

    private function isPublicHost(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $this->isPublicAddress($host);
        }

        // A real public name has a dot and a non-numeric last label; this
        // also refuses `127.1`, `2130706433` and `0x7f000001`.
        $labels = explode('.', rtrim($host, '.'));
        $last = $labels[count($labels) - 1];

        if (count($labels) < 2 || preg_match('/^(0x[0-9a-f]*|\d+)$/', $last) === 1) {
            return false;
        }

        $addresses = $this->resolver->addresses($host);

        return $addresses !== [] && array_all($addresses, fn (string $address): bool => $this->isPublicAddress($address));
    }

    private function isPublicAddress(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
    }
}
