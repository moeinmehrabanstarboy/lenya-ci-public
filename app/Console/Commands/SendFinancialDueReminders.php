<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Integrations\SmsService;
use App\Services\Integrations\WebhookService;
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
        $sentEvents = 0;
        $todayUtc = now()->toDateString();

        $workspaces = DB::table('workspaces')
            ->where('kind', 'business')
            ->whereNull('archived_at')
            ->orderBy('tenant_id')
            ->orderBy('id')
            ->get(['id', 'tenant_id']);

        foreach ($workspaces as $scope) {
            $tenant = Tenant::query()->find((int) $scope->tenant_id);
            $workspace = Workspace::query()
                ->where('tenant_id', (int) $scope->tenant_id)
                ->whereKey((int) $scope->id)
                ->first();

            if (! $tenant || ! $workspace || ! $workspace->isBusiness() || $workspace->isArchived()) {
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
                        ->on('tenant_user.tenant_id', '=', 'workspace_user.tenant_id');
                })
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

            $this->currentTenant->set($tenant);

            try {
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
                        'remaining_amount' => bcsub(
                            (string) $invoice->total_amount,
                            (string) $invoice->received_amount,
                            4,
                        ),
                        'currency' => (string) $invoice->currency,
                        'due_date' => (string) $invoice->due_date,
                    ];

                    $this->sms->queueEvent(
                        (int) $workspace->getKey(),
                        (int) $invoice->customer_party_id,
                        $actor,
                        'financial.receivable.due_reminder',
                        (int) $invoice->id,
                        $payload,
                        true,
                    );

                    $this->webhooks->queueEvent(
                        (int) $workspace->getKey(),
                        $actor,
                        'financial.receivable.due_reminder',
                        (int) $invoice->id,
                        $payload,
                        true,
                    );
                    $sentEvents++;
                }

                $payables = DB::table('financial_payables')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->whereDate('due_date', $today)
                    ->whereIn('status', ['open', 'partially_paid'])
                    ->orderBy('id')
                    ->cursor();

                foreach ($payables as $payable) {
                    $payload = [
                        'payable_id' => (int) $payable->id,
                        'document_number' => (string) $payable->document_number,
                        'supplier_id' => (int) $payable->supplier_party_id,
                        'total_amount' => (string) $payable->total_amount,
                        'paid_amount' => (string) $payable->paid_amount,
                        'remaining_amount' => bcsub(
                            (string) $payable->total_amount,
                            (string) $payable->paid_amount,
                            4,
                        ),
                        'currency' => (string) $payable->currency,
                        'due_date' => (string) $payable->due_date,
                    ];

                    $this->sms->queueEvent(
                        (int) $workspace->getKey(),
                        (int) $payable->supplier_party_id,
                        $actor,
                        'financial.payable.due_reminder',
                        (int) $payable->id,
                        $payload,
                        true,
                    );

                    $this->webhooks->queueEvent(
                        (int) $workspace->getKey(),
                        $actor,
                        'financial.payable.due_reminder',
                        (int) $payable->id,
                        $payload,
                        true,
                    );
                    $sentEvents++;
                }
            } finally {
                $this->currentTenant->set(null);
            }
        }

        $this->info("Processed {$sentEvents} due reminder event(s).");

        return self::SUCCESS;
    }
}
