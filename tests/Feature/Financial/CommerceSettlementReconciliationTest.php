<?php

namespace Tests\Feature\Financial;

use App\Models\Plan;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\WorkspaceCommerceSettlementService;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageBranchMembers;
use App\Support\Operations\Decimal;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class CommerceSettlementReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_settlement_import_is_idempotent_and_rejects_changed_or_unbalanced_payloads(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createWorkspace();
        $date = now('UTC')->toDateString();
        $payload = $this->batchPayload(
            $account->id,
            $date,
            [
                [
                    'line_type' => 'fee',
                    'line_reference' => 'FEE-LINE-001',
                    'fee_amount' => '1.0000',
                ],
            ],
            [
                'gross_total' => '0.0000',
                'discount_total' => '0.0000',
                'fee_total' => '1.0000',
                'refund_total' => '0.0000',
                'adjustment_total' => '0.0000',
                'net_payout' => '-1.0000',
            ],
            'settlement-idempotency-0001',
        );

        $service = app(WorkspaceCommerceSettlementService::class);
        $first = $service->ingest((int) $workspace->getKey(), $owner, $payload);
        $replay = $service->ingest((int) $workspace->getKey(), $owner, $payload);

        $this->assertSame($first['id'], $replay['id']);
        $this->assertFalse($first['replayed']);
        $this->assertTrue($replay['replayed']);

        $overview = $service->overview((int) $workspace->getKey(), $owner);
        $this->assertSame(1, $overview['summary']['batch_count']);
        $this->assertSame(0, $overview['summary']['unmatched_source_lines']);
        $this->assertSame(1, $overview['batches'][0]['line_count']);
        $this->assertSame(0, $overview['batches'][0]['unmatched_source_line_count']);
        $this->assertFalse($overview['batches'][0]['bank_payout_matched']);

        $this->assertDatabaseCount('financial_commerce_settlement_batches', 1);
        $this->assertDatabaseCount('financial_commerce_settlement_lines', 1);

        $mixedSaleLine = $this->batchPayload(
            $account->id,
            $date,
            [[
                'line_type' => 'sale',
                'line_reference' => 'MIXED-SALE-FEE-001',
                'external_order_reference' => 'EXT-MIXED-SALE-001',
                'gross_amount' => '10.0000',
                'fee_amount' => '1.0000',
            ]],
            [
                'gross_total' => '10.0000',
                'discount_total' => '0.0000',
                'fee_total' => '1.0000',
                'refund_total' => '0.0000',
                'adjustment_total' => '0.0000',
                'net_payout' => '9.0000',
            ],
            'settlement-idempotency-mixed-0001',
        );
        try {
            $service->ingest((int) $workspace->getKey(), $owner, $mixedSaleLine);
            $this->fail('Sale and fee amounts must be separate typed settlement lines.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('lines.0.gross_amount', $exception->errors());
        }

        $changed = $payload;
        $changed['lines'][0]['fee_amount'] = '2.0000';
        $changed['fee_total'] = '2.0000';
        $changed['net_payout'] = '-2.0000';

        try {
            $service->ingest((int) $workspace->getKey(), $owner, $changed);
            $this->fail('A changed settlement payload must not reuse the original idempotency key.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $unbalanced = $payload;
        $unbalanced['net_payout'] = '-0.5000';
        try {
            $service->ingest((int) $workspace->getKey(), $owner, $unbalanced);
            $this->fail('A provider batch whose net does not equal its line arithmetic must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('net_payout', $exception->errors());
        }

        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم برای دامنه کلید تسویه',
            'code' => 'SETTLEMENT-IDEM-SECOND',
            'is_main' => false,
        ]);
        $secondAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب دوم برای دامنه کلید تسویه',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $secondBranch->getKey(),
        ]);
        $sameKeyOtherAccount = $payload;
        $sameKeyOtherAccount['financial_account_id'] = (int) $secondAccount->getKey();

        try {
            $service->ingest((int) $workspace->getKey(), $owner, $sameKeyOtherAccount);
            $this->fail('A settlement idempotency key must be bound to the original bank account and branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('idempotency_key', $exception->errors());
        }

        $duplicateReference = $payload;
        $duplicateReference['idempotency_key'] = 'settlement-different-key-same-ref';
        try {
            $service->ingest((int) $workspace->getKey(), $owner, $duplicateReference);
            $this->fail('A Provider settlement reference must not be imported again with a different idempotency key.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('settlement_reference', $exception->errors());
        }

        DB::table('financial_accounts')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $account->getKey())
            ->update(['is_active' => false]);

        $inactiveReplay = $service->ingest((int) $workspace->getKey(), $owner, $payload);
        $this->assertSame($first['id'], $inactiveReplay['id']);
        $this->assertTrue($inactiveReplay['replayed']);

        $newImportOnInactiveAccount = $payload;
        $newImportOnInactiveAccount['settlement_reference'] = 'SETTLEMENT-INACTIVE-ACCOUNT-0001';
        $newImportOnInactiveAccount['idempotency_key'] = 'settlement-inactive-account-0001';

        try {
            $service->ingest((int) $workspace->getKey(), $owner, $newImportOnInactiveAccount);
            $this->fail('A new provider settlement must not be imported into an inactive bank account.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('financial_account_id', $exception->errors());
        }

        $this->assertDatabaseHas('financial_commerce_settlement_batches', [
            'id' => $first['id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'provider' => 'test_marketplace',
            'settlement_reference' => 'SETTLEMENT-TEST-0001',
            'net_payout' => '-1.0000',
        ]);
        $this->assertSame(1, DB::table('financial_commerce_settlement_batches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_settlement_import_preserves_exact_chargeback_and_signed_adjustment_totals(): void
    {
        [$owner, $tenant, $workspace, , $account] = $this->createWorkspace();
        $date = now('UTC')->toDateString();
        $payload = $this->batchPayload(
            (int) $account->id,
            $date,
            [
                [
                    'line_type' => 'sale',
                    'line_reference' => 'MIXED-SALE-001',
                    'external_order_reference' => 'EXT-MIXED-ORDER-001',
                    'gross_amount' => '12.0000',
                    'discount_amount' => '2.0000',
                ],
                [
                    'line_type' => 'refund',
                    'line_reference' => 'MIXED-REFUND-001',
                    'external_order_reference' => 'EXT-MIXED-ORDER-001',
                    'refund_amount' => '1.5000',
                ],
                [
                    'line_type' => 'chargeback',
                    'line_reference' => 'MIXED-CHARGEBACK-001',
                    'external_order_reference' => 'EXT-MIXED-ORDER-001',
                    'refund_amount' => '2.2500',
                ],
                [
                    'line_type' => 'fee',
                    'line_reference' => 'MIXED-FEE-001',
                    'fee_amount' => '0.3000',
                ],
                [
                    'line_type' => 'adjustment',
                    'line_reference' => 'MIXED-ADJUSTMENT-CREDIT-001',
                    'adjustment_amount' => '0.1000',
                ],
                [
                    'line_type' => 'adjustment',
                    'line_reference' => 'MIXED-ADJUSTMENT-DEBIT-001',
                    'adjustment_amount' => '-0.2500',
                ],
            ],
            [
                'gross_total' => '12.0000',
                'discount_total' => '2.0000',
                'fee_total' => '0.3000',
                'refund_total' => '3.7500',
                'adjustment_total' => '-0.1500',
                'net_payout' => '5.8000',
            ],
            'settlement-mixed-ledger-evidence-0001',
        );

        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $result = app(WorkspaceCommerceSettlementService::class)->ingest(
            (int) $workspace->getKey(),
            $owner,
            $payload,
        );

        $this->assertSame(6, $result['line_count']);
        $this->assertSame('5.8000', $result['net_payout']);
        $this->assertDatabaseHas('financial_commerce_settlement_batches', [
            'id' => $result['id'],
            'gross_total' => '12.0000',
            'discount_total' => '2.0000',
            'fee_total' => '0.3000',
            'refund_total' => '3.7500',
            'adjustment_total' => '-0.1500',
            'net_payout' => '5.8000',
        ]);

        $lines = DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $result['id'])
            ->orderBy('line_number')
            ->get();

        $this->assertSame([
            ['sale', '10.0000'],
            ['refund', '-1.5000'],
            ['chargeback', '-2.2500'],
            ['fee', '-0.3000'],
            ['adjustment', '0.1000'],
            ['adjustment', '-0.2500'],
        ], $lines->map(static fn (object $line): array => [
            (string) $line->line_type,
            Decimal::add('0.0000', (string) $line->net_amount),
        ])->all());

        $this->assertSame(
            $ledgerCountBefore,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'Provider settlement evidence import must not post a second financial journal.',
        );
    }

    public function test_settlement_overview_requires_finance_view_for_active_workspace_members(): void
    {
        [$owner, $tenant, $workspace] = $this->createWorkspace();
        $member = User::factory()->create();

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(WorkspaceCommerceSettlementService::class)->overview(
                (int) $workspace->getKey(),
                $member,
            );
            $this->fail('A Workspace member without finance.view must not read settlement evidence.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('workspace_user', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $member->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
        }
    }

    public function test_branch_finance_manager_cannot_ingest_settlement_for_an_unassigned_bank_account(): void
    {
        [$owner, $tenant, $workspace, $assignedBranch] = $this->createWorkspace();
        $unassignedBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خارج از دسترسی تسویه',
            'code' => 'SETTLEMENT-UNASSIGNED',
            'is_main' => false,
        ]);
        $unassignedAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی شعبه خارج از دسترسی',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $unassignedBranch->getKey(),
        ]);

        $branchManager = User::factory()->create();
        $tenant->users()->attach($branchManager->getKey(), ['role' => 'member']);
        $workspace->users()->attach($branchManager->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'manager',
            'status' => 'active',
        ]);
        app(ManageBranchMembers::class)->add(
            $assignedBranch,
            $owner,
            (int) $branchManager->getKey(),
            'employee',
        );

        $date = now('UTC')->toDateString();
        $payload = $this->batchPayload(
            (int) $unassignedAccount->getKey(),
            $date,
            [[
                'line_type' => 'fee',
                'line_reference' => 'UNASSIGNED-BRANCH-FEE-001',
                'fee_amount' => '1.0000',
            ]],
            [
                'gross_total' => '0.0000',
                'discount_total' => '0.0000',
                'fee_total' => '1.0000',
                'refund_total' => '0.0000',
                'adjustment_total' => '0.0000',
                'net_payout' => '-1.0000',
            ],
            'settlement-branch-scope-idem-0001',
        );
        $payload['settlement_reference'] = 'SETTLEMENT-UNASSIGNED-BRANCH-001';

        try {
            app(WorkspaceCommerceSettlementService::class)->ingest(
                (int) $workspace->getKey(),
                $branchManager,
                $payload,
            );
            $this->fail('A branch finance manager must not import settlement evidence for another branch bank account.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('branch_memberships', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $assignedBranch->getKey(),
                'user_id' => $branchManager->getKey(),
                'status' => 'active',
            ]);
        }

        $this->assertSame(0, DB::table('financial_commerce_settlement_batches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame(0, DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
        $this->assertSame(0, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.commerce.settlement.imported')
            ->count());
    }

    public function test_sale_line_matches_by_source_reference_and_bank_payout_requires_exact_account_currency_amount(): void
    {
        [$owner, $tenant, $workspace, $branch, $account, $warehouse, $product, $customer] = $this->createWorkspace();
        $saleId = $this->createPostedSale(
            $owner,
            $workspace,
            $warehouse,
            $product,
            $customer,
            'EXT-ORDER-SETTLEMENT-0001',
            'commerce-settlement-sale-0001',
        );

        $date = now('UTC')->toDateString();
        $payload = $this->batchPayload(
            $account->id,
            $date,
            [
                [
                    'line_type' => 'sale',
                    'line_reference' => 'SALE-LINE-001',
                    'external_order_reference' => 'EXT-ORDER-SETTLEMENT-0001',
                    'gross_amount' => '10.0000',
                    'discount_amount' => '0.0000',
                ],
                [
                    'line_type' => 'fee',
                    'line_reference' => 'FEE-LINE-002',
                    'fee_amount' => '1.0000',
                ],
            ],
            [
                'gross_total' => '10.0000',
                'discount_total' => '0.0000',
                'fee_total' => '1.0000',
                'refund_total' => '0.0000',
                'adjustment_total' => '0.0000',
                'net_payout' => '9.0000',
            ],
            'settlement-idempotency-0002',
            'PAYOUT-SETTLEMENT-0002',
        );

        $service = app(WorkspaceCommerceSettlementService::class);
        $batch = $service->ingest((int) $workspace->getKey(), $owner, $payload);
        $lineId = (int) DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $batch['id'])
            ->where('line_reference', 'SALE-LINE-001')
            ->value('id');

        $detailsBeforeMatch = $service->details(
            (int) $workspace->getKey(),
            (int) $batch['id'],
            $owner,
        );
        $saleDetail = collect($detailsBeforeMatch['lines'])->firstWhere('id', $lineId);
        $this->assertFalse($saleDetail['matched']);
        $this->assertSame($saleId, $saleDetail['sale_candidates'][0]['id']);
        $this->assertSame('10.0000', $saleDetail['sale_candidates'][0]['remaining_amount']);
        $this->assertTrue($detailsBeforeMatch['can_manage']);

        $matchId = $service->matchSaleLine(
            (int) $workspace->getKey(),
            $batch['id'],
            $lineId,
            $saleId,
            $owner,
        );

        $this->assertSame($matchId, $service->matchSaleLine(
            (int) $workspace->getKey(),
            $batch['id'],
            $lineId,
            $saleId,
            $owner,
        ));

        $this->assertDatabaseHas('financial_commerce_settlement_line_matches', [
            'id' => $matchId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'settlement_line_id' => $lineId,
            'source_type' => 'sale',
            'sale_order_id' => $saleId,
            'source_reference' => 'EXT-ORDER-SETTLEMENT-0001',
            'matched_amount' => '10.0000',
        ]);

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $date.',8.9900,USD,مبلغ واریز اشتباه,PAYOUT-WRONG-0002',
            $date.',9.0000,USD,واریز بدون مرجع Provider,',
            $date.',9.0000,USD,واریز خالص کانال فروش,PAYOUT-SETTLEMENT-0002',
        ]);
        $import = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('commerce-settlement-payout.csv', $csv),
            (int) $account->id,
        );
        $bankRows = DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->get()
            ->keyBy('external_reference');

        $detailsWithBankCandidates = $service->details(
            (int) $workspace->getKey(),
            (int) $batch['id'],
            $owner,
        );
        $this->assertCount(1, $detailsWithBankCandidates['bank_candidates']);
        $this->assertSame(
            (int) $bankRows['PAYOUT-SETTLEMENT-0002']->id,
            $detailsWithBankCandidates['bank_candidates'][0]['id'],
        );

        try {
            $service->linkBankPayout(
                (int) $workspace->getKey(),
                $batch['id'],
                (int) $bankRows['PAYOUT-WRONG-0002']->id,
                $owner,
            );
            $this->fail('A payout with a different amount must not be linked to the settlement.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('bank_transaction_id', $exception->errors());
        }

        $missingReferenceRow = $bankRows->firstWhere('description', 'واریز بدون مرجع Provider');
        $this->assertNotNull($missingReferenceRow);
        $this->assertNull($missingReferenceRow->external_reference);

        try {
            $service->linkBankPayout(
                (int) $workspace->getKey(),
                $batch['id'],
                (int) $missingReferenceRow->id,
                $owner,
            );
            $this->fail('A payout with a missing Provider reference must not be linked when the batch supplies one.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('bank_transaction_id', $exception->errors());
        }

        $ledgerCountBeforePayoutLink = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();
        $bankMatchId = $service->linkBankPayout(
            (int) $workspace->getKey(),
            $batch['id'],
            (int) $bankRows['PAYOUT-SETTLEMENT-0002']->id,
            $owner,
        );

        $this->assertSame($bankMatchId, $service->linkBankPayout(
            (int) $workspace->getKey(),
            $batch['id'],
            (int) $bankRows['PAYOUT-SETTLEMENT-0002']->id,
            $owner,
        ));

        $secondBatchPayload = $payload;
        $secondBatchPayload['settlement_reference'] = 'SETTLEMENT-TEST-SECOND-0002';
        $secondBatchPayload['idempotency_key'] = 'settlement-idempotency-0003';
        $secondBatch = $service->ingest(
            (int) $workspace->getKey(),
            $owner,
            $secondBatchPayload,
        );

        try {
            $service->linkBankPayout(
                (int) $workspace->getKey(),
                $secondBatch['id'],
                (int) $bankRows['PAYOUT-SETTLEMENT-0002']->id,
                $owner,
            );
            $this->fail('A bank transaction already linked to a batch must not be reused by another settlement batch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('bank_transaction_id', $exception->errors());
        }

        $this->assertSame(1, DB::table('financial_commerce_settlement_bank_matches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('bank_transaction_id', $bankRows['PAYOUT-SETTLEMENT-0002']->id)
            ->count());

        $this->assertDatabaseHas('financial_commerce_settlement_bank_matches', [
            'id' => $bankMatchId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'batch_id' => $batch['id'],
            'bank_transaction_id' => $bankRows['PAYOUT-SETTLEMENT-0002']->id,
            'matched_amount' => '9.0000',
            'currency' => 'USD',
        ]);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankRows['PAYOUT-SETTLEMENT-0002']->id,
            'status' => 'unmatched',
            'matched_ledger_entry_id' => null,
        ]);
        $this->assertSame(
            $ledgerCountBeforePayoutLink,
            DB::table('ledger_entries')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count(),
        );
    }

    public function test_pos_sale_reconciles_to_channel_settlement_and_bank_payout_without_duplicate_ledger_posting(): void
    {
        [$owner, $tenant, $workspace, $branch, $bankAccount, $warehouse, $product, $customer] = $this->createWorkspace();
        $operations = app(SharedOperationsService::class);
        $posAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'POS payment clearing account',
            'type' => 'cash',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);
        $sourceReference = 'EXT-POS-SETTLEMENT-0001';

        // POS checkout uses the same posted sale source record, with its paid
        // amount recorded immediately against the POS clearing account.
        $saleId = $operations->createSale((int) $workspace->getKey(), $owner, [
            'party_id' => $customer,
            'warehouse_id' => $warehouse->id,
            'currency' => 'USD',
            'source_reference' => $sourceReference,
            'idempotency_key' => 'commerce-settlement-pos-sale-0001',
            'items' => [[
                'product_id' => $product,
                'quantity' => '1.0000',
                'unit_price' => '10.0000',
            ]],
        ]);
        $operations->postSale((int) $workspace->getKey(), $saleId, $owner, [
            'payment_amount' => '10.0000',
            'financial_account_id' => (int) $posAccount->getKey(),
        ]);

        $sale = DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $saleId)
            ->firstOrFail();
        $this->assertSame('posted', $sale->status);
        $this->assertSame($sourceReference, $sale->source_reference);
        $this->assertNotNull($sale->ledger_entry_id);

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();
        $this->assertSame('10.0000', Decimal::add('0.0000', (string) $receivable->received_amount));
        $this->assertSame('paid', $receivable->status);

        $ledgerCountBeforeReconciliation = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $date = now('UTC')->toDateString();
        $payload = $this->batchPayload(
            (int) $bankAccount->id,
            $date,
            [[
                'line_type' => 'sale',
                'line_reference' => 'POS-SALE-LINE-001',
                'external_order_reference' => $sourceReference,
                'gross_amount' => '10.0000',
                'discount_amount' => '0.0000',
            ]],
            [
                'gross_total' => '10.0000',
                'discount_total' => '0.0000',
                'fee_total' => '0.0000',
                'refund_total' => '0.0000',
                'adjustment_total' => '0.0000',
                'net_payout' => '10.0000',
            ],
            'settlement-idempotency-pos-0001',
            'PAYOUT-POS-SETTLEMENT-0001',
        );

        $service = app(WorkspaceCommerceSettlementService::class);
        $batch = $service->ingest((int) $workspace->getKey(), $owner, $payload);
        $lineId = (int) DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $batch['id'])
            ->where('line_reference', 'POS-SALE-LINE-001')
            ->value('id');

        $beforeMatch = $service->details(
            (int) $workspace->getKey(),
            (int) $batch['id'],
            $owner,
        );
        $posLine = collect($beforeMatch['lines'])->firstWhere('id', $lineId);
        $this->assertNotNull($posLine);
        $this->assertFalse($posLine['matched']);
        $this->assertCount(1, $posLine['sale_candidates']);
        $this->assertSame($saleId, $posLine['sale_candidates'][0]['id']);
        $this->assertSame('10.0000', $posLine['sale_candidates'][0]['remaining_amount']);

        $matchId = $service->matchSaleLine(
            (int) $workspace->getKey(),
            (int) $batch['id'],
            $lineId,
            $saleId,
            $owner,
        );
        $this->assertSame($matchId, $service->matchSaleLine(
            (int) $workspace->getKey(),
            (int) $batch['id'],
            $lineId,
            $saleId,
            $owner,
        ));

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $date.',10.0000,USD,واریز تسویه POS,PAYOUT-POS-SETTLEMENT-0001',
        ]);
        $import = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('pos-settlement-payout.csv', $csv),
            (int) $bankAccount->id,
        );
        $bankTransaction = DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->where('external_reference', 'PAYOUT-POS-SETTLEMENT-0001')
            ->firstOrFail();

        $bankMatchId = $service->linkBankPayout(
            (int) $workspace->getKey(),
            (int) $batch['id'],
            (int) $bankTransaction->id,
            $owner,
        );
        $this->assertSame($bankMatchId, $service->linkBankPayout(
            (int) $workspace->getKey(),
            (int) $batch['id'],
            (int) $bankTransaction->id,
            $owner,
        ));

        $this->assertDatabaseHas('financial_commerce_settlement_line_matches', [
            'id' => $matchId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'settlement_line_id' => $lineId,
            'source_type' => 'sale',
            'sale_order_id' => $saleId,
            'source_reference' => $sourceReference,
            'matched_amount' => '10.0000',
        ]);
        $this->assertDatabaseHas('financial_commerce_settlement_bank_matches', [
            'id' => $bankMatchId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'batch_id' => $batch['id'],
            'bank_transaction_id' => $bankTransaction->id,
            'matched_amount' => '10.0000',
            'currency' => 'USD',
        ]);
        $this->assertSame(
            $ledgerCountBeforeReconciliation,
            DB::table('ledger_entries')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
            'POS settlement matching is evidence-only and must not post duplicate revenue.',
        );
    }

    public function test_settlement_line_and_bank_payout_cannot_cross_account_branches(): void
    {
        [$owner, $tenant, $workspace, $batchBranch, $batchAccount, $warehouse, $productId, $customerId] = $this->createWorkspace();
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مبدأ مستقل تسویه',
            'code' => 'SETTLEMENT-OTHER-BRANCH',
            'is_main' => false,
        ]);
        $otherAccount = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب بانکی شعبه مستقل',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $otherBranch->getKey(),
        ]);
        $otherWarehouseId = app(SharedOperationsService::class)->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'SETTLEMENT-OTHER-WH',
            'name' => 'انبار شعبه مستقل',
            'branch_id' => $otherBranch->getKey(),
        ]);
        $otherSaleId = $this->createPostedSale(
            $owner,
            $workspace,
            (object) ['id' => $otherWarehouseId],
            $productId,
            $customerId,
            'EXT-ORDER-OTHER-BRANCH-001',
            'commerce-other-branch-sale-0001',
        );

        $date = now('UTC')->toDateString();
        $payoutReference = 'PAYOUT-OTHER-BRANCH-001';
        $payload = $this->batchPayload(
            (int) $batchAccount->id,
            $date,
            [[
                'line_type' => 'sale',
                'line_reference' => 'OTHER-BRANCH-SALE-LINE-001',
                'external_order_reference' => 'EXT-ORDER-OTHER-BRANCH-001',
                'gross_amount' => '10.0000',
                'discount_amount' => '0.0000',
            ]],
            [
                'gross_total' => '10.0000',
                'discount_total' => '0.0000',
                'fee_total' => '0.0000',
                'refund_total' => '0.0000',
                'adjustment_total' => '0.0000',
                'net_payout' => '10.0000',
            ],
            'settlement-branch-mismatch-idem-0001',
            $payoutReference,
        );
        $payload['settlement_reference'] = 'SETTLEMENT-OTHER-BRANCH-001';

        $service = app(WorkspaceCommerceSettlementService::class);
        $batch = $service->ingest((int) $workspace->getKey(), $owner, $payload);
        $lineId = (int) DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $batch['id'])
            ->value('id');

        $bankCsv = implode("\n", [
            'date,amount,currency,description,reference',
            $date.',10.0000,USD,واریز شعبه دیگر,'.$payoutReference,
        ]);
        $import = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('other-branch-payout.csv', $bankCsv),
            (int) $otherAccount->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->value('id');

        $ledgerEntryCountBeforeMatches = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        try {
            $service->matchSaleLine(
                (int) $workspace->getKey(),
                (int) $batch['id'],
                $lineId,
                $otherSaleId,
                $owner,
            );
            $this->fail('A sale from another branch must not reconcile to this branch settlement line.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sale_order_id', $exception->errors());
        }

        try {
            $service->linkBankPayout(
                (int) $workspace->getKey(),
                (int) $batch['id'],
                $bankTransactionId,
                $owner,
            );
            $this->fail('A payout from another branch bank account must not link to this settlement.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('bank_transaction_id', $exception->errors());
        }

        $this->assertSame(0, DB::table('financial_commerce_settlement_line_matches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $batch['id'])
            ->count());
        $this->assertDatabaseMissing('financial_commerce_settlement_bank_matches', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'batch_id' => $batch['id'],
        ]);
        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'financial_account_id' => $otherAccount->getKey(),
            'status' => 'unmatched',
            'matched_ledger_entry_id' => null,
        ]);
        $this->assertSame($ledgerEntryCountBeforeMatches, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());
    }

    public function test_partial_sale_settlement_matches_accumulate_exactly_across_batches(): void
    {
        [$owner, $tenant, $workspace, $branch, $account, $warehouse, $product, $customer] = $this->createWorkspace();
        $saleId = $this->createPostedSale(
            $owner,
            $workspace,
            $warehouse,
            $product,
            $customer,
            'EXT-ORDER-PARTIAL-SETTLEMENT-0001',
            'commerce-partial-settlement-sale-0001',
        );

        $service = app(WorkspaceCommerceSettlementService::class);
        $date = now('UTC')->toDateString();
        $matchIds = [];

        foreach ([
            ['gross' => '4.0000', 'key' => 'partial-sale-settlement-batch-0001', 'reference' => 'PARTIAL-SETTLEMENT-0001'],
            ['gross' => '6.0000', 'key' => 'partial-sale-settlement-batch-0002', 'reference' => 'PARTIAL-SETTLEMENT-0002'],
        ] as $index => $part) {
            $payload = $this->batchPayload(
                (int) $account->id,
                $date,
                [[
                    'line_type' => 'sale',
                    'line_reference' => 'PARTIAL-SALE-LINE-'.($index + 1),
                    'external_order_reference' => 'EXT-ORDER-PARTIAL-SETTLEMENT-0001',
                    'gross_amount' => $part['gross'],
                    'discount_amount' => '0.0000',
                ]],
                [
                    'gross_total' => $part['gross'],
                    'discount_total' => '0.0000',
                    'fee_total' => '0.0000',
                    'refund_total' => '0.0000',
                    'adjustment_total' => '0.0000',
                    'net_payout' => $part['gross'],
                ],
                $part['key'],
            );
            $payload['settlement_reference'] = $part['reference'];

            $batch = $service->ingest((int) $workspace->getKey(), $owner, $payload);
            $lineId = (int) DB::table('financial_commerce_settlement_lines')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('batch_id', $batch['id'])
                ->where('line_reference', 'PARTIAL-SALE-LINE-'.($index + 1))
                ->value('id');

            $matchIds[] = $service->matchSaleLine(
                (int) $workspace->getKey(),
                (int) $batch['id'],
                $lineId,
                $saleId,
                $owner,
            );

            $this->assertSame(
                $matchIds[$index],
                $service->matchSaleLine(
                    (int) $workspace->getKey(),
                    (int) $batch['id'],
                    $lineId,
                    $saleId,
                    $owner,
                ),
            );
        }

        $matchedTotal = '0.0000';
        $saleMatches = DB::table('financial_commerce_settlement_line_matches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_type', 'sale')
            ->where('sale_order_id', $saleId)
            ->orderBy('id')
            ->get(['matched_amount']);

        foreach ($saleMatches as $match) {
            $matchedTotal = Decimal::add($matchedTotal, (string) $match->matched_amount);
        }

        $this->assertSame('10.0000', $matchedTotal);
        $this->assertSame(2, $saleMatches->count());
        $this->assertSame(2, DB::table('audit_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'financial.commerce.settlement.sale_line_matched')
            ->count());

        $overSettlement = $this->batchPayload(
            (int) $account->id,
            $date,
            [[
                'line_type' => 'sale',
                'line_reference' => 'PARTIAL-SALE-LINE-003',
                'external_order_reference' => 'EXT-ORDER-PARTIAL-SETTLEMENT-0001',
                'gross_amount' => '0.0001',
                'discount_amount' => '0.0000',
            ]],
            [
                'gross_total' => '0.0001',
                'discount_total' => '0.0000',
                'fee_total' => '0.0000',
                'refund_total' => '0.0000',
                'adjustment_total' => '0.0000',
                'net_payout' => '0.0001',
            ],
            'partial-sale-settlement-batch-0003',
        );
        $overSettlement['settlement_reference'] = 'PARTIAL-SETTLEMENT-0003';
        $thirdBatch = $service->ingest((int) $workspace->getKey(), $owner, $overSettlement);
        $thirdLineId = (int) DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $thirdBatch['id'])
            ->value('id');

        try {
            $service->matchSaleLine(
                (int) $workspace->getKey(),
                (int) $thirdBatch['id'],
                $thirdLineId,
                $saleId,
                $owner,
            );
            $this->fail('Cumulative partial settlements must not exceed the posted sale total.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('line', $exception->errors());
        }

        $this->assertSame(2, DB::table('financial_commerce_settlement_line_matches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('source_type', 'sale')
            ->where('sale_order_id', $saleId)
            ->count());
    }

    public function test_refund_settlement_line_matches_the_exact_immutable_credit_note(): void
    {
        [$owner, $tenant, $workspace, $branch, $account, $warehouse, $product, $customer] = $this->createWorkspace();
        $saleId = $this->createPostedSale(
            $owner,
            $workspace,
            $warehouse,
            $product,
            $customer,
            'EXT-ORDER-REFUND-0001',
            'commerce-settlement-refund-sale-001',
        );

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();
        app(FinancialDocumentService::class)->recordReceivablePayment(
            (int) $workspace->getKey(),
            (int) $receivable->id,
            $owner,
            [
                'amount' => '10.0000',
                'financial_account_id' => (int) $account->id,
                'idempotency_key' => 'commerce-settlement-refund-prepay-001',
            ],
        );

        $itemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');
        app(SharedOperationsService::class)->returnSale(
            (int) $workspace->getKey(),
            $saleId,
            $owner,
            [
                'idempotency_key' => 'commerce-settlement-refund-return-001',
                'reason' => 'بازپرداخت آزمون تطبیق تسویه کانال',
                'refund_amount' => '3.0000',
                'financial_account_id' => $account->id,
                'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
            ],
        );

        $creditNote = DB::table('financial_receivable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_return_id', function ($query) use ($tenant, $workspace, $saleId): void {
                $query->select('id')
                    ->from('operations_sales_returns')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('sale_order_id', $saleId)
                    ->limit(1);
            })
            ->firstOrFail();

        $date = now('UTC')->toDateString();
        $payload = $this->batchPayload(
            $account->id,
            $date,
            [[
                'line_type' => 'refund',
                'line_reference' => 'REFUND-LINE-001',
                'external_order_reference' => 'EXT-ORDER-REFUND-0001',
                'refund_amount' => '3.0000',
            ]],
            [
                'gross_total' => '0.0000',
                'discount_total' => '0.0000',
                'fee_total' => '0.0000',
                'refund_total' => '3.0000',
                'adjustment_total' => '0.0000',
                'net_payout' => '-3.0000',
            ],
            'settlement-idempotency-refund-0001',
        );

        $service = app(WorkspaceCommerceSettlementService::class);
        $batch = $service->ingest((int) $workspace->getKey(), $owner, $payload);
        $lineId = (int) DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $batch['id'])
            ->value('id');

        $detailsBeforeMatch = $service->details(
            (int) $workspace->getKey(),
            (int) $batch['id'],
            $owner,
        );
        $refundLine = collect($detailsBeforeMatch['lines'])->firstWhere('id', $lineId);
        $this->assertNotNull($refundLine);
        $this->assertFalse($refundLine['matched']);
        $this->assertCount(1, $refundLine['credit_note_candidates']);
        $this->assertSame((int) $creditNote->id, $refundLine['credit_note_candidates'][0]['id']);
        $this->assertCount(0, $refundLine['refund_record_candidates']);

        $matchId = $service->matchCreditNoteRefundLine(
            (int) $workspace->getKey(),
            $batch['id'],
            $lineId,
            (int) $creditNote->id,
            $owner,
        );

        $this->assertSame($matchId, $service->matchCreditNoteRefundLine(
            (int) $workspace->getKey(),
            $batch['id'],
            $lineId,
            (int) $creditNote->id,
            $owner,
        ));

        $this->assertDatabaseHas('financial_commerce_settlement_line_matches', [
            'id' => $matchId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'settlement_line_id' => $lineId,
            'source_type' => 'credit_note',
            'credit_note_id' => $creditNote->id,
            'source_reference' => 'EXT-ORDER-REFUND-0001',
            'matched_amount' => '3.0000',
        ]);

        $secondPayload = $this->batchPayload(
            (int) $account->id,
            $date,
            [[
                'line_type' => 'refund',
                'line_reference' => 'REFUND-LINE-002',
                'external_order_reference' => 'EXT-ORDER-REFUND-0001',
                'refund_amount' => '3.0000',
            ]],
            [
                'gross_total' => '0.0000',
                'discount_total' => '0.0000',
                'fee_total' => '0.0000',
                'refund_total' => '3.0000',
                'adjustment_total' => '0.0000',
                'net_payout' => '-3.0000',
            ],
            'settlement-idempotency-refund-0002',
        );
        $secondPayload['settlement_reference'] = 'SETTLEMENT-REFUND-SECOND-0001';
        $secondBatch = $service->ingest((int) $workspace->getKey(), $owner, $secondPayload);
        $secondLineId = (int) DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $secondBatch['id'])
            ->value('id');

        try {
            $service->matchCreditNoteRefundLine(
                (int) $workspace->getKey(),
                (int) $secondBatch['id'],
                $secondLineId,
                (int) $creditNote->id,
                $owner,
            );
            $this->fail('One immutable customer credit note must not be matched to two Provider settlement lines.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('credit_note_id', $exception->errors());
        }

        try {
            DB::table('financial_commerce_settlement_line_matches')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'batch_id' => $secondBatch['id'],
                'settlement_line_id' => $secondLineId,
                'source_type' => 'credit_note',
                'sale_order_id' => null,
                'credit_note_id' => $creditNote->id,
                'credit_note_refund_id' => null,
                'source_reference' => 'EXT-ORDER-REFUND-0001',
                'matched_amount' => '3.0000',
                'matched_by' => $owner->getKey(),
                'matched_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('The database must reject a second settlement match for the same credit note source.');
        } catch (QueryException) {
            $this->assertSame(1, DB::table('financial_commerce_settlement_line_matches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('credit_note_id', $creditNote->id)
                ->count());
        }

        $this->assertSame(1, DB::table('financial_commerce_settlement_line_matches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('credit_note_id', $creditNote->id)
            ->count());
    }

    public function test_refund_record_settlement_match_is_safe_to_retry(): void
    {
        [$owner, $tenant, $workspace, $branch, $account, $warehouse, $product, $customer] = $this->createWorkspace();
        $saleId = $this->createPostedSale(
            $owner,
            $workspace,
            $warehouse,
            $product,
            $customer,
            'EXT-ORDER-REFUND-RECORD-0001',
            'commerce-settlement-refund-record-sale-0001',
        );

        $receivable = DB::table('financial_receivables')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->firstOrFail();
        $documents = app(FinancialDocumentService::class);
        $documents->recordReceivablePayment(
            (int) $workspace->getKey(),
            (int) $receivable->id,
            $owner,
            [
                'amount' => '10.0000',
                'financial_account_id' => (int) $account->id,
                'idempotency_key' => 'commerce-settlement-refund-record-prepay-001',
            ],
        );

        $itemId = (int) DB::table('operations_sales_order_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('sale_order_id', $saleId)
            ->value('id');
        app(SharedOperationsService::class)->returnSale(
            (int) $workspace->getKey(),
            $saleId,
            $owner,
            [
                'idempotency_key' => 'commerce-settlement-refund-record-return-001',
                'reason' => 'صدور اعتبار مشتری برای بازپرداخت مستقل',
                'items' => [['order_item_id' => $itemId, 'quantity' => '1.0000']],
            ],
        );

        $creditNote = DB::table('financial_receivable_credit_notes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('receivable_id', $receivable->id)
            ->firstOrFail();
        $refundId = $documents->refundCustomerCreditNote(
            (int) $workspace->getKey(),
            (int) $receivable->id,
            (int) $creditNote->id,
            $owner,
            [
                'amount' => '3.0000',
                'financial_account_id' => (int) $account->id,
                'reason' => 'بازپرداخت بخشی از اعتبار مشتری',
                'idempotency_key' => 'commerce-settlement-refund-record-0001',
            ],
        );
        $refund = DB::table('financial_receivable_credit_note_refunds')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $refundId)
            ->firstOrFail();

        $date = now('UTC')->toDateString();
        $payload = $this->batchPayload(
            (int) $account->id,
            $date,
            [[
                'line_type' => 'refund',
                'line_reference' => 'REFUND-RECORD-LINE-001',
                'external_order_reference' => 'EXT-ORDER-REFUND-RECORD-0001',
                'refund_amount' => '3.0000',
            ]],
            [
                'gross_total' => '0.0000',
                'discount_total' => '0.0000',
                'fee_total' => '0.0000',
                'refund_total' => '3.0000',
                'adjustment_total' => '0.0000',
                'net_payout' => '-3.0000',
            ],
            'settlement-idempotency-refund-record-0001',
        );

        $service = app(WorkspaceCommerceSettlementService::class);
        $batch = $service->ingest((int) $workspace->getKey(), $owner, $payload);
        $lineId = (int) DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $batch['id'])
            ->value('id');

        $detailsBeforeMatch = $service->details(
            (int) $workspace->getKey(),
            (int) $batch['id'],
            $owner,
        );
        $refundLine = collect($detailsBeforeMatch['lines'])->firstWhere('id', $lineId);
        $this->assertNotNull($refundLine);
        $this->assertFalse($refundLine['matched']);
        $this->assertCount(1, $refundLine['refund_record_candidates']);
        $this->assertSame($refundId, $refundLine['refund_record_candidates'][0]['id']);
        $this->assertCount(0, $refundLine['credit_note_candidates']);

        $matchId = $service->matchRefundRecordLine(
            (int) $workspace->getKey(),
            $batch['id'],
            $lineId,
            $refundId,
            $owner,
        );
        $this->assertSame($matchId, $service->matchRefundRecordLine(
            (int) $workspace->getKey(),
            $batch['id'],
            $lineId,
            $refundId,
            $owner,
        ));

        $this->assertDatabaseHas('financial_commerce_settlement_line_matches', [
            'id' => $matchId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'batch_id' => $batch['id'],
            'settlement_line_id' => $lineId,
            'source_type' => 'credit_note_refund',
            'credit_note_refund_id' => $refundId,
            'source_reference' => 'EXT-ORDER-REFUND-RECORD-0001',
            'matched_amount' => '3.0000',
        ]);
        $this->assertSame((int) $creditNote->id, (int) $refund->credit_note_id);

        // A refund record and its parent credit note are two views of the
        // same value; Provider evidence must not link both representations.
        try {
            $service->matchCreditNoteRefundLine(
                (int) $workspace->getKey(),
                (int) $batch['id'],
                $lineId,
                (int) $creditNote->id,
                $owner,
            );
            $this->fail('A credit note with separate immutable refund records must not be matched again as a whole-note refund.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('credit_note_id', $exception->errors());
        }

        $secondPayload = $this->batchPayload(
            (int) $account->id,
            $date,
            [[
                'line_type' => 'refund',
                'line_reference' => 'REFUND-RECORD-LINE-002',
                'external_order_reference' => 'EXT-ORDER-REFUND-RECORD-0001',
                'refund_amount' => '3.0000',
            ]],
            [
                'gross_total' => '0.0000',
                'discount_total' => '0.0000',
                'fee_total' => '0.0000',
                'refund_total' => '3.0000',
                'adjustment_total' => '0.0000',
                'net_payout' => '-3.0000',
            ],
            'settlement-idempotency-refund-record-0002',
        );
        $secondPayload['settlement_reference'] = 'SETTLEMENT-REFUND-RECORD-SECOND-0001';
        $secondBatch = $service->ingest((int) $workspace->getKey(), $owner, $secondPayload);
        $secondLineId = (int) DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $secondBatch['id'])
            ->value('id');

        try {
            $service->matchRefundRecordLine(
                (int) $workspace->getKey(),
                (int) $secondBatch['id'],
                $secondLineId,
                $refundId,
                $owner,
            );
            $this->fail('One immutable customer refund record must not be matched to two Provider settlement lines.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('refund_record_id', $exception->errors());
        }

        try {
            DB::table('financial_commerce_settlement_line_matches')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'batch_id' => $secondBatch['id'],
                'settlement_line_id' => $secondLineId,
                'source_type' => 'credit_note_refund',
                'sale_order_id' => null,
                'credit_note_id' => null,
                'credit_note_refund_id' => $refundId,
                'source_reference' => 'EXT-ORDER-REFUND-RECORD-0001',
                'matched_amount' => '3.0000',
                'matched_by' => $owner->getKey(),
                'matched_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('The database must reject a second settlement match for the same refund record.');
        } catch (QueryException) {
            $this->assertSame(1, DB::table('financial_commerce_settlement_line_matches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('credit_note_refund_id', $refundId)
                ->count());
        }

        try {
            DB::table('financial_commerce_settlement_line_matches')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'batch_id' => $secondBatch['id'],
                'settlement_line_id' => $secondLineId,
                'source_type' => 'credit_note',
                'sale_order_id' => null,
                'credit_note_id' => $creditNote->id,
                'credit_note_refund_id' => null,
                'source_reference' => 'EXT-ORDER-REFUND-RECORD-0001',
                'matched_amount' => '3.0000',
                'matched_by' => $owner->getKey(),
                'matched_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('The database must not allow the same refund to be matched both as a refund record and as its parent credit note.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('commerce settlement refund source already matched', strtolower($exception->getMessage()));
        }

        $this->assertSame(1, DB::table('financial_commerce_settlement_line_matches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('credit_note_refund_id', $refundId)
            ->count());
    }

    public function test_database_rejects_mutation_and_deletion_of_all_settlement_evidence(): void
    {
        [$owner, $tenant, $workspace, $branch, $account, $warehouse, $product, $customer] = $this->createWorkspace();
        $saleId = $this->createPostedSale(
            $owner,
            $workspace,
            $warehouse,
            $product,
            $customer,
            'EXT-ORDER-IMMUTABLE-SETTLEMENT-01',
            'commerce-immutable-settlement-sale-0001',
        );

        $date = now('UTC')->toDateString();
        $service = app(WorkspaceCommerceSettlementService::class);
        $batch = $service->ingest((int) $workspace->getKey(), $owner, $this->batchPayload(
            (int) $account->id,
            $date,
            [[
                'line_type' => 'sale',
                'line_reference' => 'IMMUTABLE-SALE-LINE-01',
                'external_order_reference' => 'EXT-ORDER-IMMUTABLE-SETTLEMENT-01',
                'gross_amount' => '10.0000',
                'discount_amount' => '0.0000',
            ]],
            [
                'gross_total' => '10.0000',
                'discount_total' => '0.0000',
                'fee_total' => '0.0000',
                'refund_total' => '0.0000',
                'adjustment_total' => '0.0000',
                'net_payout' => '10.0000',
            ],
            'immutable-settlement-import-0001',
            'IMMUTABLE-PAYOUT-REF-01',
        ));

        $lineId = (int) DB::table('financial_commerce_settlement_lines')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('batch_id', $batch['id'])
            ->where('line_reference', 'IMMUTABLE-SALE-LINE-01')
            ->value('id');
        $lineMatchId = $service->matchSaleLine(
            (int) $workspace->getKey(),
            (int) $batch['id'],
            $lineId,
            $saleId,
            $owner,
        );

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $date.',10.0000,USD,واریز تسویه تغییرناپذیر,IMMUTABLE-PAYOUT-REF-01',
        ]);
        $import = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('immutable-commerce-settlement-payout.csv', $csv),
            (int) $account->id,
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->value('id');

        $bankMatchId = $service->linkBankPayout(
            (int) $workspace->getKey(),
            (int) $batch['id'],
            $bankTransactionId,
            $owner,
        );

        $evidence = [
            [
                'table' => 'financial_commerce_settlement_batches',
                'id' => (int) $batch['id'],
                'column' => 'net_payout',
                'original' => '10.0000',
                'tampered' => '99.0000',
            ],
            [
                'table' => 'financial_commerce_settlement_lines',
                'id' => $lineId,
                'column' => 'net_amount',
                'original' => '10.0000',
                'tampered' => '99.0000',
            ],
            [
                'table' => 'financial_commerce_settlement_line_matches',
                'id' => $lineMatchId,
                'column' => 'matched_amount',
                'original' => '10.0000',
                'tampered' => '99.0000',
            ],
            [
                'table' => 'financial_commerce_settlement_bank_matches',
                'id' => $bankMatchId,
                'column' => 'matched_amount',
                'original' => '10.0000',
                'tampered' => '99.0000',
            ],
        ];

        foreach ($evidence as $record) {
            try {
                DB::table($record['table'])
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $record['id'])
                    ->update([$record['column'] => $record['tampered']]);
                $this->fail($record['table'].' must reject direct updates.');
            } catch (QueryException) {
                $this->assertDatabaseHas($record['table'], [
                    'id' => $record['id'],
                    $record['column'] => $record['original'],
                ]);
            }

            try {
                DB::table($record['table'])
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $record['id'])
                    ->delete();
                $this->fail($record['table'].' must reject direct deletion.');
            } catch (QueryException) {
                $this->assertDatabaseHas($record['table'], ['id' => $record['id']]);
            }
        }

        try {
            (require database_path('migrations/2026_12_24_001100_create_financial_commerce_settlement_evidence.php'))->down();
            $this->fail('Settlement evidence must prevent rollback of its immutable storage migration.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('immutable financial data', $exception->getMessage());
        }

        $this->assertDatabaseHas('financial_commerce_settlement_batches', [
            'id' => $batch['id'],
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
        ]);
        $this->assertDatabaseHas('financial_commerce_settlement_line_matches', ['id' => $lineMatchId]);
        $this->assertDatabaseHas('financial_commerce_settlement_bank_matches', ['id' => $bankMatchId]);
    }

    public function test_database_rejects_cross_tenant_commerce_settlement_bank_match(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createWorkspace();
        [$otherOwner, $otherTenant, $otherWorkspace, $otherBranch, $otherAccount] = $this->createWorkspace();
        $date = now('UTC')->toDateString();

        app(CurrentTenant::class)->set($tenant);
        $batch = app(WorkspaceCommerceSettlementService::class)->ingest(
            (int) $workspace->getKey(),
            $owner,
            $this->batchPayload(
                (int) $account->getKey(),
                $date,
                [[
                    'line_type' => 'sale',
                    'line_reference' => 'CROSS-TENANT-SALE-001',
                    'external_order_reference' => 'EXT-CROSS-TENANT-SALE-001',
                    'gross_amount' => '9.0000',
                    'fee_amount' => '0.0000',
                ]],
                [
                    'gross_total' => '9.0000',
                    'discount_total' => '0.0000',
                    'fee_total' => '0.0000',
                    'refund_total' => '0.0000',
                    'adjustment_total' => '0.0000',
                    'net_payout' => '9.0000',
                ],
                'cross-tenant-settlement-bank-match-0001',
            ),
        );

        app(CurrentTenant::class)->set($otherTenant);
        $import = app(FinancialDocumentService::class)->importBankCsv(
            (int) $otherWorkspace->getKey(),
            $otherOwner,
            UploadedFile::fake()->createWithContent(
                'other-tenant-settlement-payout.csv',
                implode("\n", [
                    'date,amount,currency,description,reference',
                    $date.',9.0000,USD,واریز تسویه فضای دیگر,PAYOUT-OTHER-TENANT-0001',
                ]),
            ),
            (int) $otherAccount->getKey(),
        );

        $otherTenantBankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $otherTenant->getKey())
            ->where('workspace_id', $otherWorkspace->getKey())
            ->where('import_id', $import['importId'])
            ->value('id');
        $this->assertGreaterThan(0, $otherTenantBankTransactionId);

        try {
            DB::table('financial_commerce_settlement_bank_matches')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'batch_id' => $batch['id'],
                'bank_transaction_id' => $otherTenantBankTransactionId,
                'financial_account_id' => $account->getKey(),
                'matched_amount' => '9.0000',
                'currency' => 'USD',
                'matched_by' => $owner->getKey(),
                'matched_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('A settlement batch must not reference another tenant\'s bank transaction.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('scope or payout mismatch', strtolower($exception->getMessage()));
        }

        $this->assertDatabaseCount('financial_commerce_settlement_bank_matches', 0);
    }

    public function test_linked_settlement_bank_transaction_cannot_be_ignored_or_rewritten(): void
    {
        [$owner, $tenant, $workspace, $branch, $account] = $this->createWorkspace();
        $date = now('UTC')->toDateString();
        $payoutReference = 'PAYOUT-LOCKED-SETTLEMENT-0001';
        $settlements = app(WorkspaceCommerceSettlementService::class);

        $batch = $settlements->ingest(
            (int) $workspace->getKey(),
            $owner,
            $this->batchPayload(
                (int) $account->getKey(),
                $date,
                [[
                    'line_type' => 'sale',
                    'line_reference' => 'LOCKED-SALE-001',
                    'external_order_reference' => 'EXT-LOCKED-SALE-001',
                    'gross_amount' => '9.0000',
                    'fee_amount' => '0.0000',
                ]],
                [
                    'gross_total' => '9.0000',
                    'discount_total' => '0.0000',
                    'fee_total' => '0.0000',
                    'refund_total' => '0.0000',
                    'adjustment_total' => '0.0000',
                    'net_payout' => '9.0000',
                ],
                'locked-settlement-bank-match-0001',
                $payoutReference,
            ),
        );

        $import = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent(
                'locked-settlement-payout.csv',
                implode("\n", [
                    'date,amount,currency,description,reference',
                    $date.',9.0000,USD,واریز تسویه کانال فروش,'.$payoutReference,
                ]),
            ),
            (int) $account->getKey(),
        );
        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->value('id');
        $this->assertGreaterThan(0, $bankTransactionId);

        DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $bankTransactionId)
            ->update(['external_reference' => strtolower($payoutReference)]);

        try {
            DB::table('financial_commerce_settlement_bank_matches')->insert([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'batch_id' => $batch['id'],
                'bank_transaction_id' => $bankTransactionId,
                'financial_account_id' => $account->getKey(),
                'matched_amount' => '9.0000',
                'currency' => 'USD',
                'matched_by' => $owner->getKey(),
                'matched_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('The database must compare provider payout references byte-for-byte, not with a case-insensitive collation.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('scope or payout mismatch', strtolower($exception->getMessage()));
        }

        $this->assertDatabaseCount('financial_commerce_settlement_bank_matches', 0);

        DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $bankTransactionId)
            ->update(['external_reference' => $payoutReference]);

        $settlements->linkBankPayout(
            (int) $workspace->getKey(),
            (int) $batch['id'],
            $bankTransactionId,
            $owner,
        );

        try {
            app(FinancialDocumentService::class)->ignoreBankTransaction(
                (int) $workspace->getKey(),
                $bankTransactionId,
                $owner,
                'پیشگیری از نادیده‌گرفتن تسویه ثبت‌شده',
            );
            $this->fail('A bank transaction linked to immutable settlement evidence must not be ignored.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transaction', $exception->errors());
        }

        foreach ([
            ['status' => 'ignored'],
            ['amount' => '10.0000'],
            ['external_reference' => 'PAYOUT-TAMPERED-0001'],
            ['external_reference' => strtolower($payoutReference)],
        ] as $mutation) {
            try {
                DB::table('financial_bank_transactions')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->where('id', $bankTransactionId)
                    ->update([...$mutation, 'updated_at' => now()]);
                $this->fail('Linked bank transaction financial evidence must reject protected updates.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('linked commerce settlement bank transaction is immutable', strtolower($exception->getMessage()));
            }
        }

        $this->assertDatabaseHas('financial_bank_transactions', [
            'id' => $bankTransactionId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'amount' => '9.0000',
            'currency' => 'USD',
            'external_reference' => $payoutReference,
            'status' => 'unmatched',
        ]);

        try {
            (require database_path('migrations/2026_12_26_000400_enforce_commerce_settlement_bank_scope.php'))->down();
            $this->fail('Retained commerce settlement evidence must prevent rollback of its database guards.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Commerce settlement evidence and its database guards', $exception->getMessage());
        }
    }

    private function batchPayload(
        int $financialAccountId,
        string $date,
        array $lines,
        array $totals,
        string $idempotencyKey,
        ?string $payoutReference = null,
    ): array {
        return [
            'provider' => 'test_marketplace',
            'provider_account_reference' => 'TEST-ACCOUNT-01',
            'settlement_reference' => 'SETTLEMENT-TEST-0001',
            'payout_reference' => $payoutReference,
            'financial_account_id' => $financialAccountId,
            'period_start' => $date,
            'period_end' => $date,
            'currency' => 'USD',
            ...$totals,
            'idempotency_key' => $idempotencyKey,
            'lines' => $lines,
        ];
    }

    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای تسویه کانال فروش'],
            ['name' => 'سازمان تسویه کانال فروش', 'business_type' => 'retail'],
        );
        // These reconciliation fixtures use USD consistently for sales and bank accounts.
        // Set the base currency explicitly rather than weakening the production FX policy.
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);
        app(CurrentTenant::class)->set($tenant);
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه تسویه',
            'code' => 'SETTLEMENT-01',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب تسویه کانال فروش',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);
        $operations = app(SharedOperationsService::class);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'SETTLEMENT-WH',
            'name' => 'انبار تسویه کانال فروش',
            'branch_id' => $branch->getKey(),
        ]);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'commerce-settlement-product-0001',
            'sku' => 'SETTLEMENT-SKU',
            'name' => 'کالای قابل فروش برای تسویه',
            'type' => 'service',
            'unit' => 'عدد',
            'track_inventory' => false,
        ]);
        $customerId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری کانال تسویه',
            'type' => 'customer',
        ]);

        return [$owner, $tenant, $workspace, $branch, $account, (object) ['id' => $warehouseId], $productId, $customerId];
    }

    private function createPostedSale(
        User $owner,
        object $workspace,
        object $warehouse,
        int $productId,
        int $customerId,
        string $sourceReference,
        string $idempotencyKey,
    ): int {
        $operations = app(SharedOperationsService::class);
        $saleId = $operations->createSale((int) $workspace->getKey(), $owner, [
            'party_id' => $customerId,
            'warehouse_id' => $warehouse->id,
            'currency' => 'USD',
            'source_reference' => $sourceReference,
            'idempotency_key' => $idempotencyKey,
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '10.0000',
            ]],
        ]);
        $operations->postSale((int) $workspace->getKey(), $saleId, $owner, []);

        return $saleId;
    }
}
