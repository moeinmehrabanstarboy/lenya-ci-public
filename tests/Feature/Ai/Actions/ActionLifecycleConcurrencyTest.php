<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class ActionLifecycleConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    /** @var list<string> */
    protected array $exceptTables = ['plans', 'plan_entitlements', 'plan_quotas'];

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Independent AI action execution concurrency is verified against MySQL.');
        }

        if (! function_exists('proc_open')) {
            $this->markTestSkipped('PHP proc_open is required for independent AI action workers.');
        }

        app()->instance(CurrentTenant::class, new CurrentTenant);
        $this->workspaceContext = new CurrentWorkspace;
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
    }

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            $this->truncateDatabaseTables();
        }

        parent::tearDown();
    }

    public function test_concurrent_execution_of_one_approved_action_commits_exactly_once(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        $actions = app(ActionLifecycleService::class);
        $preview = $actions->createPreview(
            'workspace.branch.create',
            [
                'name' => 'شعبه اجرای هم‌زمان',
                'code' => 'AI-CONCURRENT-001',
            ],
            'ai-concurrent-action-key-0001',
            $context,
        );

        $approved = $actions->approve(
            $preview->public_id,
            $preview->snapshot_hash,
            $context,
        );

        $this->assertSame('approved', $approved->status);
        $this->assertDatabaseMissing('branches', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'AI-CONCURRENT-001',
        ]);

        $results = $this->runWorkers(
            $tenant,
            $owner,
            $workspace,
            $preview->public_id,
            $preview->snapshot_hash,
            2,
        );

        $this->assertCount(2, $results);
        $this->assertSame(['completed', 'completed'], array_column($results, 'status'));
        $this->assertSame($results[0]['result'], $results[1]['result']);

        $this->assertSame(1, $workspace->branches()->where('code', 'AI-CONCURRENT-001')->count());
        $this->assertDatabaseHas('branches', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'AI-CONCURRENT-001',
            'name' => 'شعبه اجرای هم‌زمان',
        ]);

        $action = $actions->find($preview->public_id, $context);
        $this->assertSame('completed', $action->status);
        $this->assertSame(1, $action->events()->where('event_key', 'execution.started')->count());
        $this->assertSame(1, $action->events()->where('event_key', 'execution.completed')->count());
    }

    /**
     * @return list<array{status: string, result: array<string, mixed>|null}>
     */
    private function runWorkers(
        Tenant $tenant,
        User $actor,
        Workspace $workspace,
        string $actionPublicId,
        string $snapshotHash,
        int $workerCount,
    ): array {
        $barrierPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lenya-ai-action-race-'.bin2hex(random_bytes(6));

        $this->assertTrue(
            @mkdir($barrierPath, 0700),
            'Could not create the AI action concurrency barrier directory.',
        );

        $processes = [];
        $workerLogPaths = [];
        $results = [];

        try {
            for ($index = 0; $index < $workerCount; $index++) {
                $workerLogPath = $barrierPath.'.worker-'.$index.'.log';
                $workerLogPaths[] = $workerLogPath;

                $process = new Process(
                    [
                        PHP_BINARY,
                        base_path('tests/Support/AiActionConcurrencyWorker.php'),
                        (string) $tenant->getKey(),
                        (string) $actor->getKey(),
                        (string) $workspace->getKey(),
                        $actionPublicId,
                        $snapshotHash,
                        $barrierPath,
                        $workerLogPath,
                    ],
                    base_path(),
                    ['LENYA_AI_ACTION_WORKER_COUNT' => (string) $workerCount],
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

                $this->assertTrue(
                    $process->isSuccessful(),
                    sprintf(
                        "AI action worker %d exited with code %s.\n%s",
                        $index + 1,
                        (string) $process->getExitCode(),
                        $log,
                    ),
                );
                $this->assertStringStartsWith('SUCCESS:', $log);

                $payload = json_decode(substr($log, strlen('SUCCESS:')), true, 512, JSON_THROW_ON_ERROR);
                $this->assertIsArray($payload);
                $this->assertSame('completed', $payload['status'] ?? null);
                $this->assertIsArray($payload['result'] ?? null);

                $results[] = [
                    'status' => (string) $payload['status'],
                    'result' => $payload['result'],
                ];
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

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace, 3: array<string, mixed>}
     */
    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری اجرای هم‌زمان AI'],
            [
                'name' => 'سازمان اجرای هم‌زمان AI',
                'business_type' => 'retail',
            ],
        );
        $this->workspaceContext->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'request_id' => 'test-ai-action-concurrency',
            ],
        ];
    }
}
