<?php

namespace App\Support\Assistant;

/**
 * DNS lookup of a host name; a class of its own so tests can replace it.
 */
class HostResolver
{
    /**
     * Every IPv4 and IPv6 address of the host; empty when it has none.
     *
     * @return list<string>
     */
    public function addresses(string $host): array
    {
        $ipv4 = gethostbynamel($host) ?: [];
        $records = @dns_get_record($host, DNS_AAAA) ?: [];
        $ipv6 = array_values(array_filter(array_column($records, 'ipv6'), 'is_string'));

        return array_values(array_unique([...$ipv4, ...$ipv6]));
    }
}
