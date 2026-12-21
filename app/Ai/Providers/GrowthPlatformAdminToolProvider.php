<?php

namespace App\Ai\Providers;

use App\Ai\Contracts\AiToolProvider;
use App\Models\User;
use App\Services\Growth\GrowthDashboardMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final class GrowthPlatformAdminToolProvider implements AiToolProvider
{
    private const KEY = 'growth.dashboard.summary.read';

    public function __construct(
        private readonly GrowthDashboardMetrics $metrics,
    ) {}

    /** @param array<string, mixed> $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext): array
    {
        if (! $this->platformAdmin($trustedContext)) {
            return [];
        }

        return [[
            'key' => self::KEY,
            'description' => 'Read a bounded aggregate Growth platform dashboard for an explicitly allowlisted platform administrator in a private assistant conversation only. Returns visits, lead/conversion counts, daily aggregates, campaign/industry summaries and net attributed revenue/CAC by currency in minor units. It never returns lead rows, contact details, visitor keys, conversion records, spend receipts or user identities. This read-only tool cannot assign leads, create campaigns, record spend, convert leads, publish content or manage media.',
            'operation' => 'read',
            'requires_approval' => false,
            'parameters' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [],
                'properties' => [
                    'from' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                    'to' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                ],
            ],
        ]];
    }

    /** @param array<string, mixed> $arguments
     * @param  array<string, mixed>  $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        $admin = $this->platformAdmin($trustedContext);
        if ($toolKey !== self::KEY || $admin === null) {
            throw new AuthorizationException('The Growth platform report is available only to an authorized platform administrator in a private conversation.');
        }

        foreach (array_keys($arguments) as $key) {
            if (! is_string($key) || ! in_array($key, ['from', 'to'], true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'Only the Growth report date window is supported.',
                ]);
            }
        }

        $to = $this->strictDate($arguments['to'] ?? now()->toDateString(), 'to');
        $from = $this->strictDate($arguments['from'] ?? now()->subDays(29)->toDateString(), 'from');

        if ($from->greaterThan($to) || $from->diffInDays($to) > 92) {
            throw ValidationException::withMessages([
                'to' => 'The Growth report window must be ordered and no longer than 93 days.',
            ]);
        }

        $this->assertWithinRateLimit($admin);

        $metrics = $this->metrics->forPeriod($from->startOfDay(), $to->endOfDay());
        $trend = $this->metrics->dailyTrend($from->startOfDay(), $to->endOfDay());

        $result = [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'visitors' => max(0, (int) ($metrics['visitors'] ?? 0)),
            'leads' => max(0, (int) ($metrics['leads'] ?? 0)),
            'qualified_leads' => max(0, (int) ($metrics['qualified_leads'] ?? 0)),
            'demo_requests' => max(0, (int) ($metrics['demo_requests'] ?? 0)),
            'trial_activations' => max(0, (int) ($metrics['trial_activations'] ?? 0)),
            'paid_conversions' => max(0, (int) ($metrics['paid_conversions'] ?? 0)),
            'revenue_by_currency' => $this->minorAmountMap($metrics['revenue_attribution_by_currency'] ?? []),
            'cac_by_currency' => $this->minorAmountMap($metrics['customer_acquisition_cost_by_currency'] ?? []),
            'industry_performance' => collect($metrics['industry_performance'] ?? [])
                ->take(10)
                ->map(static fn (array $row): array => [
                    'industry' => mb_substr((string) ($row['industry'] ?? ''), 0, 120, 'UTF-8'),
                    'leads' => max(0, (int) ($row['leads'] ?? 0)),
                ])->values()->all(),
            'campaign_performance' => collect($metrics['campaign_performance'] ?? [])
                ->take(8)
                ->map(static fn ($campaign): array => [
                    'campaign' => mb_substr((string) ($campaign->name ?? ''), 0, 160, 'UTF-8'),
                    'channel' => mb_substr((string) ($campaign->channel ?? ''), 0, 48, 'UTF-8'),
                    'status' => mb_substr((string) ($campaign->status ?? ''), 0, 32, 'UTF-8'),
                    'page_views' => max(0, (int) ($campaign->page_views_count ?? 0)),
                    'leads' => max(0, (int) ($campaign->leads_count ?? 0)),
                    'paid_conversions' => max(0, (int) ($campaign->paid_conversions_count ?? 0)),
                ])->values()->all(),
            'channel_performance' => collect($metrics['channel_performance'] ?? [])
                ->take(12)
                ->map(static fn (array $row): array => [
                    'channel' => mb_substr((string) ($row['channel'] ?? ''), 0, 48, 'UTF-8'),
                    'leads' => max(0, (int) ($row['leads'] ?? 0)),
                ])->values()->all(),
            'daily_trend' => collect($trend)
                ->take(93)
                ->map(static fn (array $row): array => [
                    'date' => (string) ($row['date'] ?? ''),
                    'visitors' => max(0, (int) ($row['visitors'] ?? 0)),
                    'leads' => max(0, (int) ($row['leads'] ?? 0)),
                ])->values()->all(),
        ];

        if (($metrics['conversion_rate'] ?? null) !== null) {
            $result['conversion_rate_percent'] = number_format((float) $metrics['conversion_rate'], 2, '.', '');
        }

        return $result;
    }

    private function assertWithinRateLimit(User $admin): void
    {
        $key = 'growth-platform-admin-report:'.(int) $admin->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($key, 8)) {
            throw ValidationException::withMessages([
                'tool_key' => 'The Growth platform report has reached its read limit for this minute.',
            ]);
        }

        RateLimiter::hit($key, 60);
    }

    /** @param array<string, mixed> $trustedContext */
    private function platformAdmin(array $trustedContext): ?User
    {
        $actor = $trustedContext['user'] ?? null;
        $allowedIds = config('growth.platform_admin_ids', []);

        $accountIsEnabled = $actor instanceof User && DB::table('users')
            ->where('id', $actor->getAuthIdentifier())
            ->whereNull('disabled_at')
            ->exists();

        if (($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ! $actor instanceof User
            || ! $accountIsEnabled
            || ! is_array($allowedIds)
            || ! in_array((int) $actor->getAuthIdentifier(), $allowedIds, true)) {
            return null;
        }

        foreach ([
            'tenant',
            'workspace',
            'tenant_id',
            'workspace_id',
            'conversation_tenant_id',
            'conversation_workspace_id',
        ] as $key) {
            if (($trustedContext[$key] ?? null) !== null) {
                return null;
            }
        }

        return $actor;
    }

    private function strictDate(mixed $value, string $field): CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $value) !== 1) {
            throw ValidationException::withMessages([
                $field => 'The report date must use YYYY-MM-DD format.',
            ]);
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            $date = null;
        }

        if (! $date || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([
                $field => 'The report date is invalid.',
            ]);
        }

        return $date;
    }

    /**
     * @return list<array{currency: string, amount_minor: string}>
     */
    private function minorAmountMap(mixed $amounts): array
    {
        if (! is_array($amounts)) {
            return [];
        }

        $result = [];
        foreach ($amounts as $currency => $amount) {
            if (! is_string($currency) || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                continue;
            }

            $result[] = [
                'currency' => $currency,
                'amount_minor' => (string) max(0, (int) $amount),
            ];
        }

        return array_slice($result, 0, 20);
    }
}
