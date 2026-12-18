<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\ToolRegistry;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ChequeSummaryReadToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_cheque_summary_exposes_only_aggregate_status_and_due_date_buckets(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();

        $keys = array_column(app(ToolRegistry::class)->availableTo($context), 'key');
        $this->assertContains('finance.cheques.summary.read', $keys);

        $result = app(ToolRegistry::class)->preview('finance.cheques.summary.read', [], $context);

        $this->assertSame($workspace->name, $result['workspace_name']);
        $this->assertSame(0, $result['total_records']);
        $this->assertSame(0, $result['sampled_records']);
        $this->assertFalse($result['truncated']);
        $this->assertSame([], $result['by_direction']);
        $this->assertSame([], $result['by_status']);
        $this->assertSame([
            'past_due_date' => 0,
            'due_within_7_days' => 0,
            'later' => 0,
        ], $result['due_buckets']);
        $this->assertArrayNotHasKey('cheques', $result);
        $this->assertArrayNotHasKey('accounts', $result);
        $this->assertArrayNotHasKey('books', $result);
    }

    public function test_member_without_cheque_view_permission_cannot_read_cheque_summary(): void
    {
        [, $tenant, $workspace, $context] = $this->createBusinessContext();
        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);
        $context['user'] = $member;

        $this->expectException(AuthorizationException::class);
        app(ToolRegistry::class)->preview('finance.cheques.summary.read', [], $context);
    }

    private function createBusinessContext(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری چک‌ها', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان چک‌ها', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        return [
            $owner,
            $tenant,
            $workspace,
            [
                'request_id' => 'cheque-summary-read-test',
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'conversation_scope' => 'workspace',
            ],
        ];
    }
}
