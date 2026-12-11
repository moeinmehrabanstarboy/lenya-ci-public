<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class ActionApiContractTest extends TestCase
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

        Route::prefix('api/ai/v1')
            ->middleware(['web', 'auth'])
            ->group(function (): void {
                require base_path('routes/ai/actions.php');
            });
    }

    public function test_authenticated_api_discovers_tools_and_executes_a_branch_write_only_after_approval(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessContext();

        $this->actingAs($owner);
        $this->withSession([
            'current_tenant_id' => (int) $tenant->getKey(),
            'current_workspace_id' => (int) $workspace->getKey(),
        ]);

        $this->getJson('/api/ai/v1/tools')
            ->assertOk()
            ->assertJsonFragment(['key' => 'workspace.branch.create'])
            ->assertJsonFragment(['key' => 'store.inventory.read'])
            ->assertJsonFragment(['key' => 'workspace.tax.submissions.read'])
            ->assertJsonFragment(['key' => 'workspace.payroll.runs.read']);

        $this->getJson('/api/ai/v1/forms')
            ->assertOk()
            ->assertJsonFragment(['key' => 'workspace.branch.create'])
            ->assertJsonFragment(['key' => 'projects.project.create']);

        $preview = $this->postJson('/api/ai/v1/actions/preview', [
            'tool_key' => 'workspace.branch.create',
            'arguments' => [
                'name' => 'شعبه HTTP',
                'code' => 'HTTP-BR-001',
            ],
            'idempotency_key' => 'http-action-idempotency-0001',
        ]);

        $preview->assertCreated()
            ->assertJsonPath('data.status', 'pending_approval');

        $actionId = (string) $preview->json('data.id');
        $snapshotHash = (string) $preview->json('data.snapshot_hash');

        $this->assertNotSame('', $actionId);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $snapshotHash);
        $this->assertDatabaseMissing('branches', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'HTTP-BR-001',
        ]);

        $this->postJson('/api/ai/v1/actions/'.$actionId.'/approve', [
            'snapshot_hash' => $snapshotHash,
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $this->postJson('/api/ai/v1/actions/'.$actionId.'/execute', [
            'snapshot_hash' => $snapshotHash,
        ])->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertDatabaseHas('branches', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'HTTP-BR-001',
            'name' => 'شعبه HTTP',
        ]);
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace} */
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
            ['name' => 'فضای کاری API هوش مصنوعی'],
            [
                'name' => 'سازمان API هوش مصنوعی',
                'business_type' => 'retail',
            ],
        );
        $this->workspaceContext->set($workspace);

        return [$owner, $tenant, $workspace];
    }
}
