<?php

namespace App\Services\Integrations;

use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

final class WorkspaceIntegrationHealthService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WebhookService $webhooks,
        private readonly SmsService $sms,
    ) {}

    /**
     * Aggregate integration configuration and queue health for one authorized
     * Workspace. This report intentionally excludes URLs, hostnames, API keys,
     * recipient data, payload bodies, provider IDs and raw delivery errors.
     *
     * @return array<string, mixed>
     */
    public function dashboard(int $workspaceId, User $actor): array
    {
        // Existing services enforce active Workspace membership, operations.view
        // and Workspace-wide access. Reuse those authorization boundaries.
        $webhookSummary = $this->webhooks->assistantDeliveryStatusSummary($workspaceId, $actor);
        $smsSummary = $this->sms->assistantDeliveryStatusSummary($workspaceId, $actor);
        $tenant = $this->currentTenant->require();
        $now = now();
        $staleBefore = $now->copy()->subMinutes(15);
        $smsRetryStaleBefore = $now->copy()->subMinutes(80);
        // Data Exchange recovery commands use a one-hour worker lease window.
        $dataExchangeStaleBefore = $now->copy()->subHour();

        $scope = fn ($query) => $query
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId);

        $endpointStats = $scope(DB::table('api_webhook_endpoints'))
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active')
            ->selectRaw('SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS inactive')
            ->selectRaw('MAX(CASE WHEN is_active = 1 THEN last_success_at ELSE NULL END) AS last_success_at')
            ->first();

        $webhookQueue = [
            'queued' => (int) $scope(DB::table('api_webhook_deliveries'))->where('status', 'queued')->count(),
            'retrying' => (int) $scope(DB::table('api_webhook_deliveries'))->where('status', 'retrying')->count(),
            'retry_due' => (int) $scope(DB::table('api_webhook_deliveries'))
                ->where('status', 'retrying')
                ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now))
                ->count(),
            'stale_queued' => (int) $scope(DB::table('api_webhook_deliveries'))
                ->where('status', 'queued')
                ->where('updated_at', '<=', $staleBefore)
                ->count(),
            'stale_sending' => (int) $scope(DB::table('api_webhook_deliveries'))
                ->where('status', 'sending')
                ->whereNotNull('sending_at')
                ->where('sending_at', '<=', $staleBefore)
                ->count(),
        ];

        $smsSettings = $scope(DB::table('sms_workspace_settings'))
            ->first(['enabled', 'transactional_enabled', 'marketing_enabled', 'daily_message_limit', 'sender_id']);

        $smsQueue = [
            'queued' => (int) $scope(DB::table('sms_messages'))->where('status', 'queued')->count(),
            'sending' => (int) $scope(DB::table('sms_messages'))->where('status', 'sending')->count(),
            'retrying' => (int) $scope(DB::table('sms_messages'))->where('status', 'retrying')->count(),
            'stale_queued' => (int) $scope(DB::table('sms_messages'))
                ->where('status', 'queued')
                ->where('updated_at', '<=', $staleBefore)
                ->count(),
            'stale_sending' => (int) $scope(DB::table('sms_messages'))
                ->where('status', 'sending')
                ->whereNotNull('sending_at')
                ->where('sending_at', '<=', $staleBefore)
                ->count(),
            'stale_retrying' => (int) $scope(DB::table('sms_messages'))
                ->where('status', 'retrying')
                ->where('updated_at', '<=', $smsRetryStaleBefore)
                ->count(),
            'unknown_outcome' => (int) $scope(DB::table('sms_messages'))
                ->where('status', 'unknown')
                ->count(),
        ];

        $importStatusCounts = $scope(DB::table('data_imports'))
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(static fn ($row): array => [
                'status' => (string) $row->status,
                'count' => (int) $row->total,
            ])
            ->values()
            ->all();

        $exportStatusCounts = $scope(DB::table('data_exports'))
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(static fn ($row): array => [
                'status' => (string) $row->status,
                'count' => (int) $row->total,
            ])
            ->values()
            ->all();

        $dataExchange = [
            'imports' => [
                'by_status' => $importStatusCounts,
                'stale_processing' => (int) $scope(DB::table('data_imports'))
                    ->whereIn('status', ['validating', 'processing'])
                    ->where(function ($query) use ($dataExchangeStaleBefore): void {
                        $query->where(function ($active) use ($dataExchangeStaleBefore): void {
                            $active->whereNotNull('processing_at')
                                ->where('processing_at', '<=', $dataExchangeStaleBefore);
                        })->orWhere(function ($unclaimed) use ($dataExchangeStaleBefore): void {
                            $unclaimed->whereNull('processing_at')
                                ->where('updated_at', '<=', $dataExchangeStaleBefore);
                        });
                    })
                    ->count(),
            ],
            'exports' => [
                'by_status' => $exportStatusCounts,
                'stale_queued' => (int) $scope(DB::table('data_exports'))
                    ->where('status', 'queued')
                    ->whereNull('processing_token')
                    ->where('updated_at', '<=', $dataExchangeStaleBefore)
                    ->count(),
                'stale_processing' => (int) $scope(DB::table('data_exports'))
                    ->where('status', 'processing')
                    ->where(function ($query) use ($dataExchangeStaleBefore): void {
                        $query->where(function ($active) use ($dataExchangeStaleBefore): void {
                            $active->whereNotNull('processing_at')
                                ->where('processing_at', '<=', $dataExchangeStaleBefore);
                        })->orWhere(function ($unclaimed) use ($dataExchangeStaleBefore): void {
                            $unclaimed->whereNull('processing_at')
                                ->where('updated_at', '<=', $dataExchangeStaleBefore);
                        });
                    })
                    ->count(),
            ],
        ];

        $smsEnvironment = $this->smsEnvironmentConfiguration();
        $mailEnvironment = $this->mailEnvironmentConfiguration();
        $allowedWebhookHosts = config('services.api_webhooks.allowed_hosts', []);
        $allowedWebhookHosts = is_array($allowedWebhookHosts) ? $allowedWebhookHosts : [];

        return [
            'workspace' => [
                'id' => $workspaceId,
                'name' => $webhookSummary['workspace_name'],
            ],
            'webhooks' => [
                'allowed_hosts_configured' => count($allowedWebhookHosts) > 0,
                'allowed_hosts_count' => count($allowedWebhookHosts),
                'endpoint_count' => (int) ($endpointStats->total ?? 0),
                'active_endpoints' => (int) ($endpointStats->active ?? 0),
                'inactive_endpoints' => (int) ($endpointStats->inactive ?? 0),
                'last_success_at' => $endpointStats->last_success_at,
                'deliveries_30d' => $webhookSummary['total_deliveries'],
                'by_status' => $webhookSummary['by_status'],
                'queue' => $webhookQueue,
                'delivery_verified' => (int) ($endpointStats->active ?? 0) > 0
                    && $endpointStats->last_success_at !== null,
            ],
            'data_exchange' => $dataExchange,
            'sms' => [
                'environment_enabled' => (bool) config('services.sms.enabled'),
                'provider' => (string) config('services.sms.provider', 'generic_http'),
                'environment_configured' => $smsEnvironment['configured'],
                'configuration_issue' => $smsEnvironment['issue'],
                'workspace_enabled' => (bool) ($smsSettings->enabled ?? false),
                'transactional_enabled' => (bool) ($smsSettings->transactional_enabled ?? false),
                'marketing_enabled' => (bool) ($smsSettings->marketing_enabled ?? false),
                'sender_configured' => filled($smsSettings->sender_id ?? null)
                    || filled(config('services.sms.sender_id')),
                'daily_message_limit' => (int) ($smsSettings->daily_message_limit ?? 0),
                'messages_30d' => $smsSummary['total_messages'],
                'by_status' => $smsSummary['by_status'],
                'queue' => $smsQueue,
                // This is an owner-declared capability flag, not independent provider verification.
                'idempotency_supported' => config('services.sms.idempotency_supported') === true,
                // Configuration is not proof that the external provider accepts requests.
                'delivery_verified' => false,
            ],
            'email' => $mailEnvironment,
            'recovery' => [
                'command' => 'integrations:recover-stuck-deliveries',
                'scheduler_declared' => true,
                'declared_cadence' => 'everyFifteenMinutes',
                'data_exchange_command' => 'data-exchange:recover-stuck-exports',
                'data_exchange_scheduler_declared' => true,
                'data_exchange_declared_cadence' => 'everyFifteenMinutes',
                'runtime_verified' => false,
                'note' => 'فرمان Integration برای SMS، Webhook و Import و فرمان Data Exchange برای Export در Scheduler تعریف شده است؛ اجرای واقعی Scheduler و Worker در این گزارش قابل مشاهده نیست.',
            ],
        ];
    }

    /**
     * @return array{configured: bool, issue: string|null}
     */
    private function smsEnvironmentConfiguration(): array
    {
        if (! (bool) config('services.sms.enabled')) {
            return ['configured' => false, 'issue' => 'provider_disabled'];
        }

        $url = trim((string) config('services.sms.api_url'));
        $key = trim((string) config('services.sms.api_key'));
        $allowedHosts = config('services.sms.allowed_hosts', []);
        $allowedHosts = is_array($allowedHosts)
            ? array_map(static fn ($host): string => strtolower(rtrim(trim((string) $host), '.')), $allowedHosts)
            : [];

        if ($key === '') {
            return ['configured' => false, 'issue' => 'api_key_missing'];
        }

        $parts = parse_url($url);
        $host = is_array($parts) && is_string($parts['host'] ?? null)
            ? strtolower(rtrim($parts['host'], '.'))
            : '';

        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || $host === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || (isset($parts['port']) && (int) $parts['port'] !== 443)
            || filter_var($host, FILTER_VALIDATE_IP) !== false
            || $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || ! in_array($host, $allowedHosts, true)) {
            return ['configured' => false, 'issue' => 'https_host_not_allowlisted'];
        }

        if ((string) config('services.sms.provider', 'generic_http') !== 'generic_http') {
            return ['configured' => false, 'issue' => 'provider_adapter_not_registered'];
        }

        return ['configured' => true, 'issue' => null];
    }

    /**
     * Report configuration presence only. No connection or delivery test is made.
     *
     * @return array<string, mixed>
     */
    private function mailEnvironmentConfiguration(): array
    {
        $mailerName = (string) config('mail.default', 'log');
        $mailer = config('mail.mailers.'.$mailerName, []);
        $mailer = is_array($mailer) ? $mailer : [];
        $transport = (string) ($mailer['transport'] ?? $mailerName);
        $fromAddressConfigured = filter_var(
            (string) config('mail.from.address', ''),
            FILTER_VALIDATE_EMAIL,
        ) !== false;

        $transportConfigured = match ($transport) {
            'smtp' => $this->smtpMailerConfigured($mailer),
            'sendmail' => filled($mailer['path'] ?? null),
            'ses', 'ses-v2' => filled(config('services.ses.key'))
                && filled(config('services.ses.secret'))
                && filled(config('services.ses.region')),
            'postmark' => filled(config('services.postmark.key')),
            'resend' => filled(config('services.resend.key')),
            'log', 'array' => false,
            default => false,
        };

        $developmentTransport = in_array($transport, ['log', 'array'], true);
        $configured = $transportConfigured && $fromAddressConfigured && ! $developmentTransport;

        return [
            'mailer' => $mailerName,
            'transport' => $transport,
            'configuration_present' => $configured,
            'from_address_configured' => $fromAddressConfigured,
            'development_transport' => $developmentTransport,
            'delivery_verified' => false,
            'status' => $developmentTransport
                ? 'non_delivery_transport'
                : ($configured ? 'configured_not_verified' : 'configuration_incomplete'),
        ];
    }

    /**
     * @param array<string, mixed> $mailer
     */
    private function smtpMailerConfigured(array $mailer): bool
    {
        $url = trim((string) ($mailer['url'] ?? ''));
        $urlHost = $url !== '' ? parse_url($url, PHP_URL_HOST) : null;
        $host = strtolower(trim((string) ($urlHost ?: ($mailer['host'] ?? ''))));
        $port = filter_var($mailer['port'] ?? null, FILTER_VALIDATE_INT);

        return $host !== ''
            && ! in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            && ! str_ends_with($host, '.localhost')
            && $port !== false
            && $port >= 1
            && $port <= 65535;
    }
}
