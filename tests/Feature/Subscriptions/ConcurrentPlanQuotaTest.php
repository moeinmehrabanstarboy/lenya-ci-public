<?php

namespace Tests\Feature\Subscriptions;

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

class ConcurrentPlanQuotaTest extends TestCase
{
    use DatabaseTruncation;

    /** @var list<string> */
    protected array $exceptTables = ['plans', 'plan_entitlements', 'plan_quotas'];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Independent quota concurrency is verified against MySQL.');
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

    public function test_concurrent_member_additions_cannot_oversubscribe_the_last_seat(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();

        for ($index = 1; $index <= 8; $index++) {
            $member = User::factory()->create([
                'email' => "quota-race-existing-{$index}@example.test",
            ]);

            $tenant->users()->attach($member->getKey(), ['role' => 'member']);
            $workspace->users()->attach($member->getKey(), [
                'tenant_id' => $tenant->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
        }

        $candidates = [];

        for ($index = 1; $index <= 2; $index++) {
            $candidate = User::factory()->create([
                'email' => "quota-race-candidate-{$index}@example.test",
            ]);

            $tenant->users()->attach($candidate->getKey(), ['role' => 'member']);
            $candidates[] = $candidate;
        }

        $logs = $this->runWorkers(
            $tenant,
            $owner,
            $workspace,
            [
                ['scenario' => 'member', 'email' => $candidates[0]->email],
                ['scenario' => 'member', 'email' => $candidates[1]->email],
            ],
        );

        $this->assertCount(1, array_filter($logs, static fn (string $log): bool => $log === 'SUCCESS'));
        $this->assertCount(1, array_filter($logs, static fn (string $log): bool => $log === 'QUOTA_REJECTED'));

        $this->assertSame(
            10,
            DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->count(),
        );

        $acceptedCandidates = DB::table('workspace_user')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('user_id', array_map(
                static fn (User $candidate): int => (int) $candidate->getKey(),
                $candidates,
            ))
            ->where('status', 'active')
            ->count();

        $this->assertSame(1, $acceptedCandidates);
    }

    public function test_concurrent_branch_creations_cannot_oversubscribe_the_last_branch(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace();

        foreach ([
            ['name' => 'Quota race branch one', 'code' => 'QUOTA-RACE-ONE'],
            ['name' => 'Quota race branch two', 'code' => 'QUOTA-RACE-TWO'],
        ] as $branchData) {
            app(CreateBranch::class)->execute($workspace, $owner, $branchData);
        }

        $logs = $this->runWorkers(
            $tenant,
            $owner,
            $workspace,
            [
                [
                    'scenario' => 'branch',
                    'branch' => ['name' => 'Quota race branch A', 'code' => 'QUOTA-RACE-A'],
                ],
                [
                    'scenario' => 'branch',
                    'branch' => ['name' => 'Quota race branch B', 'code' => 'QUOTA-RACE-B'],
                ],
            ],
        );

        $this->assertCount(1, array_filter($logs, static fn (string $log): bool => $log === 'SUCCESS'));
        $this->assertCount(1, array_filter($logs, static fn (string $log): bool => $log === 'QUOTA_REJECTED'));

        $this->assertSame(
            3,
            DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );

        $racingBranches = DB::table('branches')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('name', ['Quota race branch A', 'Quota race branch B'])
            ->count();

        $this->assertSame(1, $racingBranches);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function businessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $businessPlan = Plan::query()->where('code', 'business')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $businessPlan->getKey()]);

        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Concurrent quota workspace'],
            ['name' => 'Concurrent quota organization', 'business_type' => 'retail'],
        );

        return [$owner, $tenant, $workspace];
    }

    /**
     * Start independent Laravel application processes behind one release barrier.
     *
     * @param  list<array<string, mixed>>  $jobs
     * @return list<string>
     */
    private function runWorkers(
        Tenant $tenant,
        User $owner,
        Workspace $workspace,
        array $jobs,
    ): array {
        $barrierPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lenya-quota-race-'.bin2hex(random_bytes(6));

        $this->assertTrue(
            @mkdir($barrierPath, 0700),
            'Could not create the quota concurrency barrier directory.',
        );

        $processes = [];
        $workerLogPaths = [];
        $logs = [];

        try {
            foreach ($jobs as $index => $job) {
                $workerLogPath = $barrierPath.'.worker-'.$index.'.log';
                $workerLogPaths[] = $workerLogPath;

                $process = new Process(
                    [
                        PHP_BINARY,
                        base_path('tests/Support/WorkspaceQuotaWorker.php'),
                        (string) $tenant->getKey(),
                        (string) $owner->getKey(),
                        (string) $workspace->getKey(),
                        json_encode($job, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        $barrierPath,
                        $workerLogPath,
                    ],
                    base_path(),
                    ['LENYA_QUOTA_WORKER_COUNT' => (string) count($jobs)],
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
                $logs[] = $log;

                $this->assertTrue(
                    $process->isSuccessful(),
                    sprintf(
                        "Quota worker %d exited with code %s.\n%s",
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

        return $logs;
    }
}
