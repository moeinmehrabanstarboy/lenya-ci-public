<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Integrations\SmsService;
use App\Services\Integrations\WebhookService;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SendFinancialDueReminders extends Command
{
    protected $signature = 'financial:send-due-reminders';

    protected $description = 'Queue consent-aware due-date reminders for open receivables and payables';

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly SmsService $sms,
        private readonly WebhookService $webhooks,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $processedReminders = 0;

        $workspaces = DB::table('workspaces')
            ->where('type', 'business')
            ->whereNull('archived_at')
            ->orderBy('tenant_id')
            ->orderBy('id')
            ->get(['id', 'tenant_id']);

        foreach ($workspaces as $scope) {
            $tenant = Tenant::query()->find((int) $scope->tenant_id);
            if (! $tenant) {
                continue;
            }

            $this->currentTenant->set($tenant);

            try {
                $workspace = Workspace::query()
                    ->where('tenant_id', (int) $scope->tenant_id)
                    ->whereKey((int) $scope->id)
                    ->first();

                if (! $workspace || ! $workspace->isBusiness() || $workspace->isArchived()) {
                    continue;
                }

                $organization = DB::table('organizations')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->first(['timezone']);

                $timezone = (string) ($organization?->timezone ?: config('app.timezone', 'UTC'));
                if (now($timezone)->format('H') !== '08') {
                    continue;
                }

                $membership = DB::table('workspace_user')
                    ->join('tenant_user', function ($join): void {
                        $join->on('tenant_user.user_id', '=', 'workspace_user.user_id')
                            ->on('tenant_user.tenant_id', '=', 'workspace_user.tenant_id')
                            ->where('tenant_user.status', '=', 'active');
                    })
                    ->join('users', 'users.id', '=', 'workspace_user.user_id')
                    ->whereNull('users.disabled_at')
                    ->where('workspace_user.tenant_id', $tenant->getKey())
                    ->where('workspace_user.workspace_id', $workspace->getKey())
                    ->where('workspace_user.status', 'active')
                    ->orderByRaw("CASE workspace_user.role WHEN 'owner' THEN 0 WHEN 'admin' THEN 1 ELSE 2 END")
                    ->orderBy('workspace_user.user_id')
                    ->first(['workspace_user.user_id']);

                if (! $membership) {
                    continue;
                }

                $actor = User::query()->find((int) $membership->user_id);
                if (! $actor) {
                    continue;
                }

                $today = now($timezone)->toDateString();

                $receivables = DB::table('financial_receivables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereDate('due_date', $today)
                    ->whereIn('status', ['open', 'partially_paid'])
                    ->whereNotNull('customer_party_id')
                    ->orderBy('id')
                    ->cursor();

                foreach ($receivables as $invoice) {
                    $payload = [
                        'receivable_id' => (int) $invoice->id,
                        'document_number' => (string) $invoice->document_number,
                        'customer_id' => (int) $invoice->customer_party_id,
                        'total_amount' => (string) $invoice->total_amount,
                        'received_amount' => (string) $invoice->received_amount,
                        'remaining_amount' => Decimal::subtract((string) $invoice->total_amount, (string) $invoice->received_amount),
                        'currency' => (string) $invoice->currency,
                        'due_date' => (string) $invoice->due_date,
                    ];

                    if ($this->queueReminderEvent(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        $actor,
                        (int) $invoice->customer_party_id,
                        'financial.receivable.due_reminder',
                        (int) $invoice->id,
                        $payload,
                    )) {
                        $processedReminders++;
                    }
                }

                $payables = DB::table('financial_payables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereDate('due_date', $today)
                    ->whereIn('status', ['open', 'partially_paid'])
                    ->whereNull('payroll_slip_id')
                    ->whereNotNull('supplier_party_id')
                    ->orderBy('id')
                    ->cursor();

                foreach ($payables as $payable) {
                    $payload = [
                        'payable_id' => (int) $payable->id,
                        'document_number' => (string) $payable->document_number,
                        'supplier_id' => (int) $payable->supplier_party_id,
                        'total_amount' => (string) $payable->total_amount,
                        'paid_amount' => (string) $payable->paid_amount,
                        'remaining_amount' => Decimal::subtract((string) $payable->total_amount, (string) $payable->paid_amount),
                        'currency' => (string) $payable->currency,
                        'due_date' => (string) $payable->due_date,
                    ];

                    if ($this->queueReminderEvent(
                        (int) $tenant->getKey(),
                        (int) $workspace->getKey(),
                        $actor,
                        (int) $payable->supplier_party_id,
                        'financial.payable.due_reminder',
                        (int) $payable->id,
                        $payload,
                    )) {
                        $processedReminders++;
                    }
                }
            } finally {
                $this->currentTenant->set(null);
            }
        }

        $this->info("Processed {$processedReminders} due reminder event(s).");

        return self::SUCCESS;
    }

    /**
     * Queue reminder outbox entries only while the selected actor and scope
     * remain active. The locks are held across both queue operations so account
     * disablement or membership suspension cannot race the system task's actor
     * validation.
     *
     * @param  array<string,mixed>  $payload
     */
    private function queueReminderEvent(
        int $tenantId,
        int $workspaceId,
        User $candidateActor,
        int $partyId,
        string $eventKey,
        int $sourceId,
        array $payload,
    ): bool {
        return DB::transaction(function () use (
            $tenantId,
            $workspaceId,
            $candidateActor,
            $partyId,
            $eventKey,
            $sourceId,
            $payload,
        ): bool {
            $actor = User::query()
                ->whereKey($candidateActor->getKey())
                ->lockForUpdate()
                ->first();

            if (! $actor || $actor->disabled_at !== null) {
                return false;
            }

            $tenantMembership = DB::table('tenant_user')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['user_id']);

            if (! $tenantMembership) {
                return false;
            }

            $workspaceMembership = DB::table('workspace_user')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspaceId)
                ->where('user_id', $actor->getKey())
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['user_id']);

            if (! $workspaceMembership) {
                return false;
            }

            $workspace = DB::table('workspaces')
                ->where('tenant_id', $tenantId)
                ->where('id', $workspaceId)
                ->where('type', 'business')
                ->whereNull('archived_at')
                ->lockForUpdate()
                ->first(['id']);

            if (! $workspace) {
                return false;
            }

            $this->sms->queueEvent(
                $workspaceId,
                $partyId,
                $actor,
                $eventKey,
                $sourceId,
                $payload,
                true,
            );

            $this->webhooks->queueEvent(
                $workspaceId,
                $actor,
                $eventKey,
                $sourceId,
                $payload,
                true,
            );

            return true;
        }, 3);
    }

}
