<?php

namespace App\\Ai\\Core\\Runtime;

class RuntimeEndpointPolicy
{
    public function assertLocal(string $url): void
    {
        $parts = parse_url($url);

        if (! is_array($parts)) {
            throw new RuntimeUnavailableException('runtime_endpoint_rejected');
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true)
            || $host === ''
            || isset($parts['user'])
            || isset($parts['pass'])) {
            throw new RuntimeUnavailableException('runtime_endpoint_rejected');
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            if ($this->isPrivateIpv4($host)) {
                return;
            }

            throw new RuntimeUnavailableException('runtime_endpoint_rejected');
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            if ($this->isPrivateIpv6($host)) {
                return;
            }

            throw new RuntimeUnavailableException('runtime_endpoint_rejected');
        }

        $allowedHosts = config('ai.runtime.allowed_hosts', []);
        $allowedHosts = is_array($allowedHosts)
            ? array_map(static fn ($allowed): string => strtolower(trim((string) $allowed)), $allowedHosts)
            : [];

        if ($host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.internal')
            || in_array($host, $allowedHosts, true)) {
            return;
        }

        throw new RuntimeUnavailableException('runtime_endpoint_rejected');
    }

    private function isPrivateIpv4(string $ip): bool
    {
        $address = unpack('N', inet_pton($ip))[1];

        foreach ([
            ['10.0.0.0', 8],
            ['100.64.0.0', 10],
            ['127.0.0.0', 8],
            ['169.254.0.0', 16],
            ['172.16.0.0', 12],
            ['192.168.0.0', 16],
        ] as [$network, $prefix]) {
            $mask = (-1 << (32 - $prefix)) & 0xffffffff;
            $networkAddress = unpack('N', inet_pton($network))[1];

            if (($address & $mask) === ($networkAddress & $mask)) {
                return true;
            }
        }

        return false;
    }

    private function isPrivateIpv6(string $ip): bool
    {
        $packed = inet_pton($ip);

        if ($packed === str_repeat("\0", 15)."\1") {
            return true;
        }

        if (strlen($packed) !== 16) {
            return false;
        }

        $first = ord($packed[0]);
        $second = ord($packed[1]);

        return ($first & 0xfe) === 0xfc
            || ($first === 0xfe && ($second & 0xc0) === 0x80);
    }
}
