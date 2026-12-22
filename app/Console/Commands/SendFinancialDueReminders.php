<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\Workspace;
use App\Services\Integrations\SmsService;
use App\Services\Integrations\WebhookService;
use App\Services\Subscriptions\EntitlementService;
use Illuminate\Auth\Access\AuthorizationException;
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
        private readonly EntitlementService $entitlements,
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

                // This is a scheduled system-owned reminder, not a user action.
                // Do not attribute it to an arbitrary current member.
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
        Tenant $tenant,
        Workspace $candidateWorkspace,
        int $partyId,
        string $eventKey,
        int $sourceId,
        array $payload,
    ): bool {
        return DB::transaction(function () use (
            $tenant,
            $candidateWorkspace,
            $partyId,
            $eventKey,
            $sourceId,
            $payload,
        ): bool {
            $workspace = Workspace::query()
                ->where('tenant_id', $tenant->getKey())
                ->whereKey($candidateWorkspace->getKey())
                ->lockForUpdate()
                ->first();

            if (! $workspace || ! $workspace->isBusiness() || $workspace->isArchived()) {
                return false;
            }

            // Treat the scheduled workflow as a system actor. The integration
            // configuration, consent checks and outbox idempotency remain the
            // authorization boundary; a disabled or unrelated human member is
            // never recorded as having initiated this reminder.
            try {
                $this->entitlements->assertCanWriteBusinessWorkspace($tenant, $workspace, true);
            } catch (AuthorizationException) {
                return false;
            }

            $workspaceId = (int) $workspace->getKey();

            $this->sms->queueEvent(
                $workspaceId,
                $partyId,
                null,
                $eventKey,
                $sourceId,
                $payload,
                true,
            );

            $this->webhooks->queueEvent(
                $workspaceId,
                null,
                $eventKey,
                $sourceId,
                $payload,
                true,
            );

            return true;
        }, 3);
    }
}
}
