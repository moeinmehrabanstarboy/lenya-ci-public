<?php

namespace Tests\Feature\Subscriptions;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Invitations\AcceptWorkspaceInvitation;
use App\Services\Invitations\CreateWorkspaceInvitation;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\ManageWorkspaceMembers;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PlanQuotaTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_plan_member_and_branch_quotas_match_the_approved_limits(): void
    {
        $limits = [
            'personal' => ['workspace_members' => 3, 'workspace_branches' => 1],
            'business' => ['workspace_members' => 10, 'workspace_branches' => 3],
            'growth' => ['workspace_members' => 1000, 'workspace_branches' => 10],
        ];

        foreach ($limits as $planCode => $quotas) {
            $planId = Plan::query()->where('code', $planCode)->value('id');

            foreach ($quotas as $quotaKey => $limit) {
                $this->assertDatabaseHas('plan_quotas', [
                    'plan_id' => $planId,
                    'quota_key' => $quotaKey,
                    'quota_limit' => $limit,
                ]);
            }
        }
    }

    public function test_business_plan_rejects_an_eleventh_active_workspace_member(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace('business');

        for ($index = 1; $index <= 9; $index++) {
            $member = User::factory()->create([
                'email' => "quota-member-{$index}@example.test",
            ]);
            $tenant->users()->attach($member->getKey(), ['role' => 'member']);
            $workspace->users()->attach($member->getKey(), [
                'tenant_id' => $tenant->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
        }

        $lastMember = User::factory()->create([
            'email' => 'quota-member-11@example.test',
        ]);
        $tenant->users()->attach($lastMember->getKey(), ['role' => 'member']);
        app(CurrentTenant::class)->set($tenant);

        try {
            app(ManageWorkspaceMembers::class)->add(
                $workspace,
                $tenant,
                $owner,
                $lastMember->email,
                'member',
            );

            $this->fail('The business plan must reject a member above its ten-seat cap.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan', $exception->errors());
        }

        $this->assertSame(
            10,
            DB::table('workspace_user')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('status', 'active')
                ->count(),
        );
    }

    public function test_business_plan_rejects_a_fourth_branch(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace('business');
        app(CurrentTenant::class)->set($tenant);

        $firstBranch = null;

        for ($index = 1; $index <= 3; $index++) {
            $branch = app(CreateBranch::class)->execute($workspace, $owner, [
                'name' => "شعبه {$index}",
                'code' => "QUOTA-{$index}",
                'status' => 'active',
            ]);

            $firstBranch ??= $branch;
        }

        DB::table('branches')
            ->where('id', $firstBranch->getKey())
            ->update(['status' => 'inactive']);

        try {
            app(CreateBranch::class)->execute($workspace, $owner, [
                'name' => 'شعبه چهارم',
                'code' => 'QUOTA-4',
                'status' => 'active',
            ]);

            $this->fail('The business plan must reject a fourth branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan', $exception->errors());
        }

        $this->assertDatabaseCount('branches', 3);
    }

    public function test_growth_plan_rejects_an_eleventh_branch(): void
    {
        [$owner, $tenant, $workspace] = $this->businessWorkspace('growth');

        for ($index = 1; $index <= 10; $index++) {
            app(CreateBranch::class)->execute($workspace, $owner, [
                'name' => "شعبه رشد {$index}",
                'code' => "GROWTH-{$index}",
                'status' => 'active',
            ]);
        }

        try {
            app(CreateBranch::class)->execute($workspace, $owner, [
                'name' => 'شعبه یازدهم',
                'code' => 'GROWTH-11',
                'status' => 'active',
            ]);

            $this->fail('The growth plan must reject an eleventh branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan', $exception->errors());
        }

        $this->assertSame(
            10,
            DB::table('branches')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );
    }

    public function test_invitation_acceptance_rechecks_member_quota_after_pending_invitation_was_created(): void
    {
        Notification::fake();
        [$owner, $tenant, $workspace] = $this->businessWorkspace('business');

        $created = app(CreateWorkspaceInvitation::class)->execute(
            $workspace,
            $tenant,
            $owner,
            'quota-invitee@example.test',
            'member',
        );
        $token = basename(parse_url($created['acceptanceUrl'], PHP_URL_PATH));

        for ($index = 1; $index <= 9; $index++) {
            $member = User::factory()->create([
                'email' => "quota-fill-{$index}@example.test",
            ]);
            $tenant->users()->attach($member->getKey(), ['role' => 'member']);
            $workspace->users()->attach($member->getKey(), [
                'tenant_id' => $tenant->getKey(),
                'role' => 'member',
                'status' => 'active',
            ]);
        }

        $invitee = User::factory()->create([
            'email' => 'quota-invitee@example.test',
        ]);

        try {
            app(AcceptWorkspaceInvitation::class)->execute($token, $invitee);
            $this->fail('Invitation acceptance must re-check the member quota.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('plan', $exception->errors());
        }

        $this->assertDatabaseMissing('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $invitee->getKey(),
        ]);
        $this->assertDatabaseHas('workspace_invitations', [
            'id' => $created['invitation']->getKey(),
            'accepted_at' => null,
            'revoked_at' => null,
        ]);
    }

    public function test_active_plan_quota_definitions_cannot_be_modified_directly(): void
    {
        [, $tenant] = $this->tenantWithPlan('business');
        $planId = $tenant->subscription()->firstOrFail()->plan_id;

        $this->expectException(QueryException::class);

        DB::table('plan_quotas')
            ->where('plan_id', $planId)
            ->where('quota_key', 'workspace_members')
            ->update(['quota_limit' => 999]);
    }

    /**
     * @return array{0: User, 1: Tenant, 2: Workspace}
     */
    private function businessWorkspace(string $planCode): array
    {
        [$owner, $tenant] = $this->tenantWithPlan($planCode);
        app(CurrentTenant::class)->set($tenant);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای سهمیه آزمایشی'],
            ['name' => 'سازمان سهمیه آزمایشی', 'business_type' => 'retail'],
        );

        return [$owner, $tenant, $workspace];
    }

    /**
     * @return array{0: User, 1: Tenant}
     */
    private function tenantWithPlan(string $planCode): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', $planCode)->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);

        return [$owner, $tenant];
    }
}
