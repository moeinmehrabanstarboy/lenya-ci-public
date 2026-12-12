<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Contracts\ExecutableAiToolProvider;
use App\Ai\Actions\Models\AiActionRun;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HighRiskActionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private CurrentWorkspace $workspaceContext;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        $this->workspaceContext = new CurrentWorkspace;
        app()->instance(CurrentWorkspace::class, $this->workspaceContext);
        app()->register(ActionsServiceProvider::class);
        RiskPolicyFixtureToolProvider::$executionCount = 0;
    }

    public function test_high_risk_write_cannot_be_approved_through_the_backend_api(): void
    {
        [$owner, , , $context] = $this->createBusinessContext();
        $this->registerRiskFixtureTools();
        $actions = app(ActionLifecycleService::class);

        $preview = $actions->createPreview(
            'tests.high-risk.write',
            [],
            'risk-policy-high-approval-0001',
            $context,
        );

        $this->assertSame('pending_approval', $preview->status);
        $this->assertSame('high', data_get($preview->preview, 'risk'));

        try {
            $actions->approve($preview->public_id, $preview->snapshot_hash, $context);
            $this->fail('The backend must reject approval for a high-risk action.');
        } catch (AuthorizationException $exception) {
            $this->assertStringContainsString('stronger authorization', $exception->getMessage());
        }

        $this->assertSame('pending_approval', $actions->find($preview->public_id, $context)->status);
        $this->assertDatabaseMissing('ai_action_events', [
            'action_id' => $preview->getKey(),
            'event_key' => 'approval.granted',
        ]);
        $this->assertSame(0, RiskPolicyFixtureToolProvider::$executionCount);
    }

    public function test_write_tool_without_a_declared_risk_is_treated_as_high_and_cannot_be_approved(): void
    {
        [, , , $context] = $this->createBusinessContext();
        $this->registerRiskFixtureTools();
        $actions = app(ActionLifecycleService::class);

        $preview = $actions->createPreview(
            'tests.unclassified.write',
            [],
            'risk-policy-missing-approval-0001',
            $context,
        );

        $this->assertSame('high', data_get($preview->preview, 'risk'));

        try {
            $actions->approve($preview->public_id, $preview->snapshot_hash, $context);
            $this->fail('An unclassified write tool must fail closed as high risk.');
        } catch (AuthorizationException $exception) {
            $this->assertStringContainsString('stronger authorization', $exception->getMessage());
        }

        $this->assertSame('pending_approval', $actions->find($preview->public_id, $context)->status);
        $this->assertDatabaseMissing('ai_action_events', [
            'action_id' => $preview->getKey(),
            'event_key' => 'approval.granted',
        ]);
    }

    public function test_high_risk_action_cannot_execute_even_when_an_approved_record_is_present(): void
    {
        [$owner, , , $context] = $this->createBusinessContext();
        $this->registerRiskFixtureTools();
        $actions = app(ActionLifecycleService::class);
        $registry = app(ToolRegistry::class);

        try {
            $registry->execute('tests.high-risk.write', [], $context);
            $this->fail('Direct ToolRegistry execution must reject high-risk writes.');
        } catch (AuthorizationException $exception) {
            $this->assertStringContainsString('stronger authorization', $exception->getMessage());
        }

        $preview = $actions->createPreview(
            'tests.high-risk.write',
            [],
            'risk-policy-high-execute-0001',
            $context,
        );

        $action = AiActionRun::query()->findOrFail($preview->getKey());
        $action->forceFill([
            'status' => 'approved',
            'approved_by_user_id' => $owner->getKey(),
            'approved_snapshot_hash' => $action->snapshot_hash,
            'approved_at' => now(),
            'approval_expires_at' => now()->addMinutes(5),
        ])->save();

        try {
            $actions->execute($action->public_id, $action->snapshot_hash, $context);
            $this->fail('The backend must re-check risk before executing an already-approved record.');
        } catch (AuthorizationException $exception) {
            $this->assertStringContainsString('stronger authorization', $exception->getMessage());
        }

        $this->assertSame('approved', $actions->find($action->public_id, $context)->status);
        $this->assertSame(0, RiskPolicyFixtureToolProvider::$executionCount);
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
            ['name' => 'فضای آزمون ریسک دستیار'],
            [
                'name' => 'سازمان آزمون ریسک دستیار',
                'business_type' => 'retail',
            ],
        );

        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'request_id' => 'high-risk-action-policy-test',
            ],
        ];
    }

    private function registerRiskFixtureTools(): void
    {
        app()->singleton(RiskPolicyFixtureToolProvider::class);
        app()->tag([RiskPolicyFixtureToolProvider::class], ToolRegistry::PROVIDER_TAG);
        app()->forgetInstance(ToolRegistry::class);
        app()->forgetInstance(ActionLifecycleService::class);
    }
}

final class RiskPolicyFixtureToolProvider implements ExecutableAiToolProvider
{
    public static int $executionCount = 0;

    public function definitions(array $trustedContext): array
    {
        return [
            $this->definition('tests.high-risk.write', 'high'),
            $this->definition('tests.unclassified.write', null),
        ];
    }

    public function preview(string $toolKey, array $arguments, array $trustedContext): array
    {
        return ['summary' => 'This fixture never performs a write during preview.'];
    }

    public function execute(string $toolKey, array $arguments, array $trustedContext): array
    {
        self::$executionCount++;

        return ['executed' => true];
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(string $key, ?string $risk): array
    {
        $definition = [
            'key' => $key,
            'version' => '1.0.0',
            'description' => 'Fixture tool used to test fail-closed action risk enforcement.',
            'operation' => 'write',
            'permissions' => ['branches.manage'],
            'scope' => 'workspace',
            'sensitivity' => 'test_write',
            'requires_approval' => true,
            'timeout_ms' => 5_000,
            'rate_limit_per_minute' => 10,
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'properties' => [],
            ],
            'preview_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['summary'],
                'properties' => [
                    'summary' => ['type' => 'string', 'maxLength' => 100],
                ],
            ],
            'output_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['executed'],
                'properties' => [
                    'executed' => ['type' => 'boolean'],
                ],
            ],
        ];

        if ($risk !== null) {
            $definition['risk'] = $risk;
        }

        return $definition;
    }
}
