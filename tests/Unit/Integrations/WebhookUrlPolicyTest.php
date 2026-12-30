<?php

namespace Tests\Unit\Integrations;

use App\Services\Integrations\WebhookUrlPolicy;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class WebhookUrlPolicyTest extends TestCase
{
    public function test_http_scheme_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        (new WebhookUrlPolicy)->resolve('http://example.com/events');
    }

    public function test_credentials_query_and_fragment_are_rejected(): void
    {
        foreach ([
            'https://user:secret@example.com/events',
            'https://example.com/events?token=secret',
            'https://example.com/events#fragment',
            'https://example.com:8443/events',
        ] as $url) {
            try {
                (new WebhookUrlPolicy)->resolve($url);
                $this->fail('Unsafe Webhook URL was accepted: '.$url);
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_unlisted_hosts_are_rejected_before_dns_resolution(): void
    {
        Config::set('services.api_webhooks.allowed_hosts', ['trusted.example']);

        $this->expectException(ValidationException::class);

        (new WebhookUrlPolicy)->resolve('https://attacker.example/events');
    }

    public function test_ip_literal_is_not_an_allowed_webhook_hostname(): void
    {
        Config::set('services.api_webhooks.allowed_hosts', ['127.0.0.1']);

        $this->expectException(ValidationException::class);

        (new WebhookUrlPolicy)->resolve('https://127.0.0.1/events');
    }

    public function test_shared_cgnat_ipv4_range_is_not_considered_public(): void
    {
        $policy = new WebhookUrlPolicy;

        $this->assertFalse($policy->isPublicIpv4('100.64.0.1'));
        $this->assertFalse($policy->isPublicIpv4('100.127.255.254'));
        $this->assertTrue($policy->isPublicIpv4('8.8.8.8'));
    }

    public function test_loopback_resolution_is_rejected_even_when_hostname_is_allowlisted(): void
    {
        Config::set('services.api_webhooks.allowed_hosts', ['localhost']);

        $this->expectException(ValidationException::class);

        (new WebhookUrlPolicy)->resolve('https://localhost/events');
    }

    public function test_empty_allowlist_rejects_all_destinations(): void
    {
        Config::set('services.api_webhooks.allowed_hosts', []);

        $this->expectException(ValidationException::class);

        (new WebhookUrlPolicy)->resolve('https://example.com/events');
    }

    public function test_trailing_dot_host_is_canonicalized_to_the_dns_pinned_hostname(): void
    {
        Config::set('services.api_webhooks.allowed_hosts', ['localhost']);

        $policy = \Mockery::mock(WebhookUrlPolicy::class)->makePartial();
        $policy->shouldReceive('isPublicIpv4')->andReturn(true);

        $resolved = $policy->resolve('https://localhost./events');

        $this->assertSame('localhost', $resolved['host']);
        $this->assertSame('https://localhost/events', $resolved['url']);
        $this->assertSame(443, $resolved['port']);
    }

}
