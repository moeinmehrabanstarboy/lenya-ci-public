<?php

namespace App\Ai\Actions\Providers;

use App\Ai\Contracts\AiToolProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Financial\BuildFinancialReport;
use App\Services\Financial\BuildPersonalFinanceReport;
use App\Support\Calendar\PersianCalendar;
use App\Support\Financial\FinancialAccountAuthorization;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

final class PersonalFinanceReadToolProvider implements AiToolProvider
{
    private const MAX_REPORT_DAYS = 366;

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly FinancialAccountAuthorization $authorization,
        private readonly BuildFinancialReport $financialReports,
        private readonly BuildPersonalFinanceReport $personalReports,
        private readonly PersianCalendar $persianCalendar,
    ) {}

    /**
     * @param   array<string, mixed>   $trustedContext
     * @return list<array<string, mixed>>
     */
    public function definitions(array $trustedContext): array
    {
        try {
            $available = $this->withPersonalWorkspace(
                $trustedContext,
                static fn (Tenant $tenant, Workspace $workspace, User $actor): bool => true,
            );
        } catch (AuthorizationException|ModelNotFoundException) {
            return [];
        }

        if (! $available) {
            return [];
        }

        return [[
            'key' => 'personal.finance.summary.read',
            'description' => 'Read the authenticated user’s own personal-finance summary and monthly trends. This tool is available only in a private conversation and only for the owner’s personal workspace. Amounts remain separated by currency. Never use it to answer about a business workspace, and never claim that a read changed data.',
            'operation' => 'read',
            'requires_approval' => false,
            'parameters' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => [],
                'properties' => [
                    'from' => [
                        'type' => 'string',
                        'format' => 'date',
                        'description' => 'Optional inclusive start date in YYYY-MM-DD. Maximum range: 366 days.',
                    ],
                    'to' => [
                        'type' => 'string',
                        'format' => 'date',
                        'description' => 'Optional inclusive end date in YYYY-MM-DD. Must not be in the future.',
                    ],
                ],
            ],
        ]];
    }

    /**
     * @param   array<string, mixed>   $arguments
     * @param   array<string, mixed>   $trustedContext
     * @return array<string, mixed>
     */
    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        if ($toolKey !== 'personal.finance.summary.read') {
            throw new AuthorizationException('The requested personal-finance read tool is unavailable.');
        }

        foreach (array_keys($arguments) as $key) {
            if (! in_array($key, ['from', 'to'], true)) {
                throw ValidationException::withMessages([
                    'arguments' => 'فقط بازه زمانی گزارش مالی شخصی مجاز است.',
                ]);
            }
        }

        return $this->withPersonalWorkspace(
            $trustedContext,
            function (Tenant $tenant, Workspace $workspace, User $actor) use ($arguments): array {
                $timezone = $workspace->organization?->timezone ?: (string) config('app.timezone', 'UTC');
                $today = CarbonImmutable::now($timezone)->toDateString();
                $currentMonth = $this->persianCalendar->monthBounds(
                    CarbonImmutable::now($timezone),
                    $timezone,
                );

                $from = $arguments['from'] ?? $currentMonth['start']->toDateString();
                $to = $arguments['to'] ?? $today;

                $this->assertValidDate($from, 'from');
                $this->assertValidDate($to, 'to');

                if ($from > $to || $to > $today) {
                    throw ValidationException::withMessages([
                        'to' => 'بازه گزارش باید معتبر باشد و به تاریخ آینده نرسد.',
                    ]);
                }

                $fromDate = CarbonImmutable::parse($from, $timezone);
                $toDate = CarbonImmutable::parse($to, $timezone);
                if ($fromDate->diffInDays($toDate) >= self::MAX_REPORT_DAYS) {
                    throw ValidationException::withMessages([
                        'to' => 'بازه گزارش حداکثر می‌تواند ۳۶۶ روز باشد.',
                    ]);
                }

                $filters = ['from' => $from, 'to' => $to];
                $report = $this->financialReports->execute($workspace, $actor, $filters);
                $trends = $this->personalReports->execute($workspace, $actor, $filters);

                $summary = array_slice(
                    is_array($report['summary'] ?? null) ? $report['summary'] : [],
                    0,
                    30,
                );
                $categories = array_slice(
                    is_array($report['categories'] ?? null) ? $report['categories'] : [],
                    0,
                    30,
                );
                $monthly = array_slice(
                    is_array($trends['monthly'] ?? null) ? $trends['monthly'] : [],
                    0,
                    24,
                );

                return [
                    'module' => 'personal_finance',
                    'workspace_name' => mb_substr((string) $workspace->name, 0, 180, 'UTF-8'),
                    'period' => [
                        'from' => $from,
                        'to' => $to,
                        'timezone' => $timezone,
                    ],
                    'summary_by_currency' => $summary,
                    'category_totals_by_currency' => $categories,
                    'monthly_trends_by_currency' => $monthly,
                    'truncated' => count($report['summary'] ?? []) > count($summary)
                        || count($report['categories'] ?? []) > count($categories)
                        || count($trends['monthly'] ?? []) > count($monthly),
                    'methodology' => [
                        'source' => 'posted personal ledger entries',
                        'cross_currency_conversion' => 'disabled',
                        'read_only' => true,
                    ],
                ];
            },
        );
    }

    private function assertValidDate(mixed $value, string $field): void
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            throw ValidationException::withMessages([
                $field => 'تاریخ باید با قالب YYYY-MM-DD ارسال شود.',
            ]);
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            throw ValidationException::withMessages([
                $field => 'تاریخ واردشده معتبر نیست.',
            ]);
        }
    }

    /**
     * Temporarily switches only the request-scoped Tenant context to the
     * authenticated user's own personal Tenant, then restores it exactly.
     *
     * @param   array<string, mixed>   $trustedContext
     */
    private function withPersonalWorkspace(array $trustedContext, callable $callback): mixed
    {
        if (
            ($trustedContext['conversation_scope'] ?? null) !== 'private'
            || ($trustedContext['tenant'] ?? null) !== null
            || ($trustedContext['workspace'] ?? null) !== null
            || ($trustedContext['tenant_id'] ?? null) !== null
            || ($trustedContext['workspace_id'] ?? null) !== null
            || ($trustedContext['conversation_tenant_id'] ?? null) !== null
            || ($trustedContext['conversation_workspace_id'] ?? null) !== null
        ) {
            throw new AuthorizationException('Personal finance is available only in a private conversation.');
        }

        $actor = $trustedContext['user'] ?? null;

        if (! $actor instanceof User) {
            throw new AuthorizationException('An authenticated user is required for personal finance.');
        }

        $tenant = $actor->personalTenant()->first();

        if (
            ! $tenant instanceof Tenant
            || (int) $tenant->personal_owner_id !== (int) $actor->getKey()
        ) {
            throw new AuthorizationException('The user personal Tenant is unavailable.');
        }

        // Private AI requests intentionally have no active Tenant context.
        // Bypass only the Workspace tenant scope, then pin every ownership field.
        $workspace = Workspace::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('personal_tenant_id', $tenant->getKey())
            ->where('type', 'personal')
            ->whereNull('archived_at')
            ->first();

        if (
            ! $workspace instanceof Workspace
            || ! $workspace->isPersonal()
            || (int) $workspace->tenant_id !== (int) $tenant->getKey()
            || (int) $workspace->personal_tenant_id !== (int) $tenant->getKey()
        ) {
            throw new AuthorizationException('The user personal workspace is unavailable.');
        }

        $previousTenant = $this->currentTenant->get();

        try {
            $this->currentTenant->set($tenant);
            $this->authorization->assertCanManage($workspace, $tenant, $actor);

            return $callback($tenant, $workspace, $actor);
        } finally {
            $this->currentTenant->set($previousTenant);
        }
    }
}
