<?php

namespace App\Services\Integrations;

use App\Data\Integrations\IntegrationConnectionScope;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\WorkspacePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class WorkspaceIntegrationHealthService
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WorkspacePermission $permissions,
        private readonly WebhookService $webhooks,
        private readonly SmsService $sms,
        private readonly ReservationChannelRegistry $reservationChannels,
        private readonly CommerceChannelRegistry $commerceChannels,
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
        $tenant = $this->currentTenant->require();
        $tenantMember = DB::table('tenant_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $actor->getKey())
            ->exists();
        $membership = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $actor->getKey())
            ->where('status', 'active')
            ->first(['role']);

        if (! $tenantMember || $membership === null) {
            throw new AuthorizationException('عضویت فعال در این Tenant و Workspace لازم است.');
        }

        $this->permissions->assert(
            (string) $membership->role,
            'integrations.view',
            $workspaceId,
        );

        // Detailed delivery summaries retain their own module-level authorization.
        $webhookSummary = $this->webhooks->assistantDeliveryStatusSummary($workspaceId, $actor);
        $smsSummary = $this->sms->assistantDeliveryStatusSummary($workspaceId, $actor);
        $integrationScope = new IntegrationConnectionScope((int) $tenant->getKey(), $workspaceId);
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

        $reservationOperationStatuses = $scope(DB::table('reservation_channel_operations'))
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

        $reservationOperations = [
            'by_status' => $reservationOperationStatuses,
            'queued_due' => (int) $scope(DB::table('reservation_channel_operations'))
                ->where('status', 'queued')
                ->where(fn ($query) => $query->whereNull('available_at')->orWhere('available_at', '<=', $now))
                ->count(),
            'retrying_due' => (int) $scope(DB::table('reservation_channel_operations'))
                ->where('status', 'retrying')
                ->where(fn ($query) => $query->whereNull('available_at')->orWhere('available_at', '<=', $now))
                ->count(),
            'stale_processing' => (int) $scope(DB::table('reservation_channel_operations'))
                ->where('status', 'processing')
                ->where(fn ($query) => $query->whereNull('processing_at')->orWhere('processing_at', '<=', $staleBefore))
                ->count(),
            'failed_24h' => (int) $scope(DB::table('reservation_channel_operations'))
                ->where('status', 'failed')
                ->where('processed_at', '>=', $now->copy()->subDay())
                ->count(),
        ];

        $commerceOperationStatuses = $scope(DB::table('commerce_channel_operations'))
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

        $commerceOperations = [
            'by_status' => $commerceOperationStatuses,
            'queued_due' => (int) $scope(DB::table('commerce_channel_operations'))
                ->where('status', 'queued')
                ->where(fn ($query) => $query->whereNull('available_at')->orWhere('available_at', '<=', $now))
                ->count(),
            'retrying_due' => (int) $scope(DB::table('commerce_channel_operations'))
                ->where('status', 'retrying')
                ->where(fn ($query) => $query->whereNull('available_at')->orWhere('available_at', '<=', $now))
                ->count(),
            'stale_processing' => (int) $scope(DB::table('commerce_channel_operations'))
                ->where('status', 'processing')
                ->where(fn ($query) => $query->whereNull('processing_at')->orWhere('processing_at', '<=', $staleBefore))
                ->count(),
            'failed_24h' => (int) $scope(DB::table('commerce_channel_operations'))
                ->where('status', 'failed')
                ->where('processed_at', '>=', $now->copy()->subDay())
                ->count(),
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
            'reservation_channels' => $this->reservationChannels->connectionOverview($integrationScope),
            'commerce_channels' => $this->commerceChannels->connectionOverview($integrationScope),
            'reservation_operations' => $reservationOperations,
            'commerce_operations' => $commerceOperations,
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
                'reservation_command' => 'reservation-channels:recover-operations',
                'reservation_scheduler_declared' => true,
                'reservation_declared_cadence' => 'everyFiveMinutes',
                'commerce_command' => 'commerce-channels:recover-operations',
                'commerce_scheduler_declared' => true,
                'commerce_declared_cadence' => 'everyFiveMinutes',
                'runtime_verified' => false,
                'note' => 'فرمان بازیابی SMS، Webhook، Import، Export، عملیات کانال‌های رزرو و کانال‌های فروش در Scheduler تعریف شده است؛ اجرای واقعی Scheduler و Worker در این گزارش قابل مشاهده نیست.',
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
        $transport = $this->mailTransportConfiguration($mailerName, []);
        $fromAddressConfigured = filter_var(
            (string) config('mail.from.address', ''),
            FILTER_VALIDATE_EMAIL,
        ) !== false;

        $configured = $transport['configured'] && $fromAddressConfigured;
        $status = $transport['development_transport']
            ? 'non_delivery_transport'
            : ($configured
                ? ($transport['partially_configured'] ? 'partially_configured' : 'configured_not_verified')
                : 'configuration_incomplete');

        return [
            'mailer' => $mailerName,
            'transport' => $transport['transport'],
            'configuration_present' => $configured,
            'from_address_configured' => $fromAddressConfigured,
            'development_transport' => $transport['development_transport'],
            'child_transports' => $transport['child_transports'],
            'development_fallbacks' => $transport['development_fallbacks'],
            'incomplete_transports' => $transport['incomplete_transports'],
            'delivery_verified' => false,
            'status' => $status,
        ];
    }

    /**
     * Resolve only configuration presence. This method never opens a network
     * connection and never returns hostnames, usernames, passwords or API keys.
     *
     * @param  list<string>  $visited
     * @return array{
     *   transport:string,
     *   configured:bool,
     *   development_transport:bool,
     *   partially_configured:bool,
     *   child_transports:list<string>,
     *   development_fallbacks:list<string>,
     *   incomplete_transports:list<string>
     * }
     */
    private function mailTransportConfiguration(string $mailerName, array $visited): array
    {
        $empty = static fn (string $transport, bool $development = false): array => [
            'transport' => $transport,
            'configured' => false,
            'development_transport' => $development,
            'partially_configured' => false,
            'child_transports' => [],
            'development_fallbacks' => [],
            'incomplete_transports' => [],
        ];

        if (in_array($mailerName, $visited, true)) {
            return $empty('invalid_composite');
        }

        $mailer = config('mail.mailers.'.$mailerName, []);
        if (! is_array($mailer)) {
            return $empty('invalid_configuration');
        }

        $transport = (string) ($mailer['transport'] ?? $mailerName);
        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            $children = $mailer['mailers'] ?? [];
            $children = is_array($children)
                ? array_values(array_unique(array_filter(
                    $children,
                    static fn ($value): bool => is_string($value) && trim($value) !== '',
                )))
                : [];

            if ($children === []) {
                return $empty($transport);
            }

            $childResults = [];
            $nextVisited = [...$visited, $mailerName];
            foreach ($children as $childName) {
                $childResults[$childName] = $this->mailTransportConfiguration($childName, $nextVisited);
            }

            $configuredChildren = array_keys(array_filter(
                $childResults,
                static fn (array $child): bool => $child['configured'],
            ));
            $developmentChildren = array_keys(array_filter(
                $childResults,
                static fn (array $child): bool => $child['development_transport'],
            ));
            $incompleteChildren = array_keys(array_filter(
                $childResults,
                static fn (array $child): bool => ! $child['configured'] && ! $child['development_transport'],
            ));

            $configured = $transport === 'failover'
                ? $configuredChildren !== []
                : $configuredChildren !== []
                    && $incompleteChildren === []
                    && $developmentChildren === []
                    && count($configuredChildren) === count($children);

            $developmentOnly = $configuredChildren === []
                && $incompleteChildren === []
                && count($developmentChildren) === count($children);

            return [
                'transport' => $transport,
                'configured' => $configured,
                'development_transport' => $developmentOnly,
                'partially_configured' => $configured && $incompleteChildren !== [],
                'child_transports' => $children,
                'development_fallbacks' => $developmentChildren,
                'incomplete_transports' => $incompleteChildren,
            ];
        }

        $transportConfigured = match ($transport) {
            'smtp' => $this->smtpMailerConfigured($mailer),
            'sendmail' => filled($mailer['path'] ?? null),
            'ses', 'ses-v2' => filled(config('services.ses.key'))
                && filled(config('services.ses.secret'))
                && filled(config('services.ses.region')),
            'mailgun' => filled(config('services.mailgun.secret'))
                && filled(config('services.mailgun.domain')),
            'postmark' => filled(config('services.postmark.key')),
            'resend' => filled(config('services.resend.key')),
            'log', 'array' => false,
            default => false,
        };

        $developmentTransport = in_array($transport, ['log', 'array'], true);

        return [
            'transport' => $transport,
            'configured' => $transportConfigured && ! $developmentTransport,
            'development_transport' => $developmentTransport,
            'partially_configured' => false,
            'child_transports' => [],
            'development_fallbacks' => [],
            'incomplete_transports' => $transportConfigured || $developmentTransport ? [] : [$transport],
        ];
    }

    /**
     * @param array<string, mixed> $mailer
     */
    private function smtpMailerConfigured(array $mailer): bool
    {
        $url = trim((string) ($mailer['url'] ?? ''));
        $urlParts = $url !== '' ? parse_url($url) : [];
        $urlParts = is_array($urlParts) ? $urlParts : [];
        $host = strtolower(trim((string) ($urlParts['host'] ?? $mailer['host'] ?? '')));
        $scheme = strtolower((string) ($urlParts['scheme'] ?? $mailer['scheme'] ?? ''));
        $portValue = $urlParts['port'] ?? ($mailer['port'] ?? null);
        $port = filter_var($portValue, FILTER_VALIDATE_INT);

        return $host !== ''
            && in_array($scheme, ['', 'smtp', 'smtps'], true)
            && ! in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            && ! str_ends_with($host, '.localhost')
            && $port !== false
            && $port >= 1
            && $port <= 65535;
    }
}
