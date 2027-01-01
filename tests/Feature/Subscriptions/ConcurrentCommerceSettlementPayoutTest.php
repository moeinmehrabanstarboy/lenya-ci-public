<?php

namespace Tests\Feature\Subscriptions;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Financial\FinancialDocumentService;
use App\Services\Financial\WorkspaceCommerceSettlementService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class ConcurrentCommerceSettlementPayoutTest extends TestCase
{
    use DatabaseTruncation;

    /** @var list<string> */
    protected array $exceptTables = ['plans', 'plan_entitlements', 'plan_quotas'];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Independent settlement payout concurrency is verified against MySQL.');
        }

        if (! function_exists('proc_open')) {
            $this->markTestSkipped('PHP proc_open is required for independent concurrent workers.');
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            $this->truncateDatabaseTables();
        }

        parent::tearDown();
    }

    public function test_two_settlement_batches_cannot_claim_the_same_bank_payout_concurrently(): void
    {
        [$owner, $tenant, $workspace, $account] = $this->createWorkspace();
        $date = now('UTC')->toDateString();
        $payoutReference = 'PAYOUT-CONCURRENT-0001';

        $firstPayload = $this->batchPayload(
            (int) $account->getKey(),
            $date,
            'settlement-race-idempotency-0001',
            'SETTLEMENT-RACE-FIRST-0001',
            'EXT-RACE-ORDER-FIRST-0001',
            $payoutReference,
        );
        $secondPayload = $this->batchPayload(
            (int) $account->getKey(),
            $date,
            'settlement-race-idempotency-0002',
            'SETTLEMENT-RACE-SECOND-0002',
            'EXT-RACE-ORDER-SECOND-0002',
            $payoutReference,
        );

        $service = app(WorkspaceCommerceSettlementService::class);
        $firstBatch = $service->ingest((int) $workspace->getKey(), $owner, $firstPayload);
        $secondBatch = $service->ingest((int) $workspace->getKey(), $owner, $secondPayload);

        $csv = implode("\n", [
            'date,amount,currency,description,reference',
            $date.',10.0000,USD,Concurrent provider payout,'.$payoutReference,
        ]);
        $import = app(FinancialDocumentService::class)->importBankCsv(
            (int) $workspace->getKey(),
            $owner,
            UploadedFile::fake()->createWithContent('concurrent-provider-payout.csv', $csv),
            (int) $account->getKey(),
        );

        $bankTransactionId = (int) DB::table('financial_bank_transactions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('import_id', $import['importId'])
            ->value('id');
        $this->assertGreaterThan(0, $bankTransactionId);

        $batchIds = [(int) $firstBatch['id'], (int) $secondBatch['id']];
        $ledgerCountBefore = DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        $results = $this->runWorkers(
            $tenant,
            $owner,
            $workspace,
            $batchIds,
            $bankTransactionId,
        );

        $this->assertCount(1, array_filter($results, static fn (string $result): bool => $result === 'SUCCESS'));
        $this->assertCount(1, array_filter($results, static fn (string $result): bool => $result === 'CONFLICT'));

        $matches = DB::table('financial_commerce_settlement_bank_matches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('bank_transaction_id', $bankTransactionId)
            ->get();

        $this->assertCount(1, $matches);
        $this->assertContains((int) $matches->first()->batch_id, $batchIds);
        $this->assertSame(1, DB::table('financial_commerce_settlement_bank_matches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('batch_id', $batchIds)
            ->count());
        $this->assertSame($ledgerCountBefore, DB::table('ledger_entries')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count(), 'A bank payout evidence match must not create another ledger posting.');
    }

    private function batchPayload(
        int $financialAccountId,
        string $date,
        string $idempotencyKey,
        string $settlementReference,
        string $orderReference,
        string $payoutReference,
    ): array {
        return [
            'provider' => 'test_marketplace',
            'provider_account_reference' => 'TEST-ACCOUNT-CONCURRENT-01',
            'settlement_reference' => $settlementReference,
            'payout_reference' => $payoutReference,
            'financial_account_id' => $financialAccountId,
            'period_start' => $date,
            'period_end' => $date,
            'currency' => 'USD',
            'gross_total' => '10.0000',
            'discount_total' => '0.0000',
            'fee_total' => '0.0000',
            'refund_total' => '0.0000',
            'adjustment_total' => '0.0000',
            'net_payout' => '10.0000',
            'idempotency_key' => $idempotencyKey,
            'lines' => [[
                'line_type' => 'sale',
                'line_reference' => $settlementReference.'-LINE',
                'external_order_reference' => $orderReference,
                'gross_amount' => '10.0000',
                'discount_amount' => '0.0000',
            ]],
        ];
    }

    private function createWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای آزمون هم‌زمانی تسویه'],
            ['name' => 'سازمان آزمون هم‌زمانی تسویه', 'business_type' => 'retail'],
        );

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه آزمون تسویه',
            'code' => 'SETTLEMENT-RACE',
            'is_main' => true,
        ]);
        $account = app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب آزمون تسویه',
            'type' => 'bank',
            'currency' => 'USD',
            'branch_id' => $branch->getKey(),
        ]);

        return [$owner, $tenant, $workspace, $account];
    }

    /**
     * @param  list<int>  $batchIds
     * @return list<string>
     */
    private function runWorkers(
        Tenant $tenant,
        User $owner,
        object $workspace,
        array $batchIds,
        int $bankTransactionId,
    ): array {
        $barrierPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lenya-settlement-race-'.bin2hex(random_bytes(6));
        $this->assertTrue(@mkdir($barrierPath, 0700), 'Could not create the settlement race barrier.');

        $processes = [];
        $workerLogPaths = [];
        $results = [];

        try {
            foreach ($batchIds as $index => $batchId) {
                $workerLogPath = $barrierPath.'.worker-'.$index.'.log';
                $workerLogPaths[] = $workerLogPath;

                $process = new Process(
                    [
                        PHP_BINARY,
                        base_path('tests/Support/CommerceSettlementPayoutWorker.php'),
                        (string) $tenant->getKey(),
                        (string) $owner->getKey(),
                        (string) $workspace->getKey(),
                        (string) $batchId,
                        (string) $bankTransactionId,
                        $barrierPath,
                        $workerLogPath,
                    ],
                    base_path(),
                    ['LENYA_SETTLEMENT_WORKER_COUNT' => (string) count($batchIds)],
                );
                $process->setTimeout(90);
                $process->start();
                $processes[] = $process;
            }

            foreach ($processes as $index => $process) {
                $process->wait();
                $workerLogPath = $workerLogPaths[$index];
                $log = is_file($workerLogPath)
                    ? trim((string) file_get_contents($workerLogPath))
                    : 'Worker did not create its diagnostic log.';
                $results[] = $log;

                $this->assertTrue(
                    $process->isSuccessful(),
                    sprintf(
                        "Settlement worker %d exited with code %s.\n%s",
                        $index + 1,
                        (string) $process->getExitCode(),
                        $log,
                    ),
                );
                $this->assertStringNotContainsString('UNEXPECTED_ERROR', $log);
            }
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }

            foreach (glob($barrierPath.DIRECTORY_SEPARATOR.'*.ready') ?: [] as $readyPath) {
                @unlink($readyPath);
            }

            @rmdir($barrierPath);

            foreach ($workerLogPaths as $workerLogPath) {
                @unlink($workerLogPath);
            }
        }

        return $results;
    }
}
