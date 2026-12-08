<?php

namespace Tests\Feature\Workspaces;

use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MainBranchConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    /** @var list<string> */
    protected array $exceptTables = ['plans', 'plan_entitlements', 'plan_quotas'];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Real process concurrency is verified only against MySQL.');
        }

        if (! function_exists('proc_open')) {
            $this->markTestSkipped('PHP proc_open is required for independent concurrent workers.');
        }
    }

    protected function tearDown(): void
    {
        // Keep the schema and migration ledger intact for the rest of the
        // suite, while preventing committed concurrency fixtures from leaking.
        if (isset($this->app)) {
            $this->truncateDatabaseTables();
        }

        parent::tearDown();
    }

    public function test_two_independent_requests_cannot_create_two_main_branches(): void
    {
        [$tenant, $workspace, $owner, $branches] = $this->createScenario(3);

        $this->runConcurrentPromotions(
            $tenant->getKey(),
            $owner->getKey(),
            [$branches[1]->getKey(), $branches[2]->getKey()],
        );

        $this->assertSame(
            1,
            Branch::query()
                ->where('organization_id', $branches[0]->organization_id)
                ->where('is_main', true)
                ->count(),
        );
        $this->assertSame(3, Branch::query()->where('workspace_id', $workspace->getKey())->count());
    }

    public function test_multiple_independent_requests_leave_exactly_one_main_branch(): void
    {
        [$tenant, $workspace, $owner, $branches] = $this->createScenario(5);

        $this->runConcurrentPromotions(
            $tenant->getKey(),
            $owner->getKey(),
            array_map(
                static fn (Branch $branch): int => (int) $branch->getKey(),
                array_slice($branches, 1),
            ),
        );

        $this->assertSame(
            1,
            Branch::query()
                ->where('organization_id', $branches[0]->organization_id)
                ->where('is_main', true)
                ->count(),
        );
        $this->assertSame(5, Branch::query()->where('workspace_id', $workspace->getKey())->count());
    }

    /**
     * @return array{0: Tenant, 1: Workspace, 2: User, 3: list<Branch>}
     */
    private function createScenario(int $branchCount): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Concurrent main branch workspace'],
            ['name' => 'Concurrent main branch organization', 'business_type' => 'retail'],
        );

        $branches = [];
        for ($index = 0; $index < $branchCount; $index++) {
            $branches[] = app(CreateBranch::class)->execute(
                $workspace,
                $owner,
                [
                    'name' => 'Branch '.($index + 1),
                    'code' => 'RACE-'.($index + 1),
                    'is_main' => $index === 0,
                    'status' => 'active',
                ],
            );
        }

        return [$tenant, $workspace, $owner, $branches];
    }

    /**
     * Start independent PHP application processes behind a shared barrier.
     *
     * @param  list<int>  $branchIds
     */
    private function runConcurrentPromotions(int $tenantId, int $userId, array $branchIds): void
    {
        $barrierPath = tempnam(sys_get_temp_dir(), 'lenya-main-branch-');

        $this->assertNotFalse($barrierPath);
        file_put_contents($barrierPath, '0');

        $processes = [];

        try {
            $workerLogPaths = [];

            foreach ($branchIds as $index => $branchId) {
                $workerLogPath = $barrierPath.'.worker-'.$index.'.log';
                $workerLogPaths[] = $workerLogPath;

                $process = new Process(
                    [
                        PHP_BINARY,
                        base_path('tests/Support/PromoteMainBranchWorker.php'),
                        (string) $tenantId,
                        (string) $userId,
                        (string) $branchId,
                        $barrierPath,
                        $workerLogPath,
                    ],
                    base_path(),
                    ['LENYA_BRANCH_WORKER_COUNT' => (string) count($branchIds)],
                );

                $process->setTimeout(60);
                $process->start();
                $processes[] = $process;
            }

            foreach ($processes as $index => $process) {
                $process->wait();

                $workerLogPath = $workerLogPaths[$index];
                $diagnostics = is_file($workerLogPath)
                    ? trim((string) file_get_contents($workerLogPath))
                    : 'Worker did not create its diagnostic log.';

                $this->assertTrue(
                    $process->isSuccessful(),
                    sprintf(
                        "Concurrent worker %d exited with code %s.\n%s",
                        $index + 1,
                        (string) $process->getExitCode(),
                        $diagnostics,
                    ),
                );
            }
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }

            @unlink($barrierPath);

            foreach ($workerLogPaths ?? [] as $workerLogPath) {
                @unlink($workerLogPath);
            }
        }
    }
}
