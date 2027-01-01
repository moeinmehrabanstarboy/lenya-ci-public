<?php

namespace App\Services\Integrations;

use Illuminate\Validation\ValidationException;

class WebhookUrlPolicy
{
    /**
     * @return array{url:string,host:string,ip:string,port:int}
     */
    public function isPublicIpv4(string $ip): bool
    {
        if (filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) === false) {
            return false;
        }

        $numericAddress = ip2long($ip);
        $sharedRangeStart = ip2long('100.64.0.0');
        $sharedRangeEnd = ip2long('100.127.255.255');

        if ($numericAddress === false || $sharedRangeStart === false || $sharedRangeEnd === false) {
            return false;
        }

        // RFC 6598 shared address space is not globally routable.
        return $numericAddress < $sharedRangeStart || $numericAddress > $sharedRangeEnd;
    }

    public function resolve(string $url): array
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || (int) ($parts['port'] ?? 443) !== 443) {
            throw ValidationException::withMessages([
                'url' => 'Webhook فقط باید از HTTPS روی پورت ۴۴۳ و بدون اطلاعات ورود، Query یا Fragment استفاده کند.',
            ]);
        }

        $host = strtolower(rtrim((string) $parts['host'], '.'));
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)) {
            throw ValidationException::withMessages([
                'url' => 'مقصد Webhook باید نام میزبان DNS معتبر باشد.',
            ]);
        }

        $allowedHosts = (array) config('services.api_webhooks.allowed_hosts', []);
        $allowedHosts = array_map(
            static fn (mixed $value): string => strtolower(rtrim(trim((string) $value), '.')),
            $allowedHosts,
        );

        if (! in_array($host, $allowedHosts, true)) {
            throw ValidationException::withMessages([
                'url' => 'دامنه مقصد در فهرست مجاز Webhookهای این سرور وجود ندارد.',
            ]);
        }

        $records = dns_get_record($host, DNS_A);
        $addresses = [];
        foreach (is_array($records) ? $records : [] as $record) {
            if (isset($record['ip']) && is_string($record['ip'])) {
                $addresses[] = $record['ip'];
            }
        }

        if ($addresses === []) {
            $fallback = gethostbynamel($host);
            $addresses = is_array($fallback) ? $fallback : [];
        }

        $public = array_values(array_unique(array_filter(
            $addresses,
            fn (string $ip): bool => $this->isPublicIpv4($ip),
        )));

        if ($public === []) {
            throw ValidationException::withMessages([
                'url' => 'دامنه مقصد به IP عمومی IPv4 قابل استفاده resolve نمی‌شود.',
            ]);
        }

        if (! extension_loaded('curl') || ! defined('CURLOPT_RESOLVE')) {
            throw ValidationException::withMessages([
                'url' => 'برای ارسال امن Webhook، قابلیت cURL با DNS pinning باید روی سرور فعال باشد.',
            ]);
        }

        // Use the normalized hostname in the actual request URL as well as
        // CURLOPT_RESOLVE. Keeping a trailing dot in the URL while pinning the
        // dot-stripped hostname can make the resolver key differ from the
        // hostname libcurl is asked to connect to.
        $requestPath = (string) ($parts['path'] ?? '');
        $canonicalUrl = 'https://'.$host.($requestPath !== '' ? $requestPath : '/');

        return [
            'url' => $canonicalUrl,
            'host' => $host,
            'ip' => $public[0],
            'port' => 443,
        ];
    }
}
