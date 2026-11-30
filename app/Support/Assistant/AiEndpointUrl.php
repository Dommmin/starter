<?php

namespace App\Support\Assistant;

/**
 * Whether an AI API address from the panel may be used: https only, no
 * credentials, query or fragment, and every address of the host public.
 * Local and private addresses (also over http) need the server setting
 * AI_ALLOW_PRIVATE_URLS. Checked when the address is saved and again before
 * every request ({@see GuardAiEndpointRequests}).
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

    /**
     * Where a request to the host may connect now: the addresses to pin, an
     * empty list when there is nothing to pin (an IP literal, or a local name
     * only the system resolves while private addresses are allowed), or null
     * when the host must not be called.
     *
     * @return list<string>|null
     */
    public function connectionAddresses(string $host): ?array
    {
        $host = strtolower($host);
        $allowPrivate = config('assistant.allow_private_urls') === true;

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $allowPrivate || $this->isPublicAddress($host) ? [] : null;
        }

        if ($allowPrivate) {
            return $this->resolver->addresses($host);
        }

        return $this->publicAddresses($host);
    }

    private function isPublicHost(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $this->isPublicAddress($host);
        }

        return $this->publicAddresses($host) !== null;
    }

    /**
     * The addresses of a public name, or null when it is not one: no
     * addresses, or any of them not public.
     *
     * @return list<string>|null
     */
    private function publicAddresses(string $host): ?array
    {
        // A real public name has a dot and a non-numeric last label; this
        // also refuses `127.1`, `2130706433` and `0x7f000001`.
        $labels = explode('.', rtrim($host, '.'));
        $last = $labels[count($labels) - 1];

        if (count($labels) < 2 || preg_match('/^(0x[0-9a-f]*|\d+)$/', $last) === 1) {
            return null;
        }

        $addresses = $this->resolver->addresses($host);

        return $addresses !== [] && array_all($addresses, fn (string $address): bool => $this->isPublicAddress($address))
            ? $addresses
            : null;
    }

    private function isPublicAddress(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
    }
}
