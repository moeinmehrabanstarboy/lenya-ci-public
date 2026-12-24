<?php

namespace Tests\Feature\Workspaces;

use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Audit\RecordAuditEvent;
use App\Services\Financial\CreateFinancialAccount;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\DeleteBranch;
use App\Services\Workspaces\UpdateBranch;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BranchLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_codes_are_generated_sequentially_without_reusing_deleted_numbers(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        $first = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خودکار اول',
        ]);
        $second = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خودکار دوم',
        ]);

        $this->assertSame('BR-01', $first->code);
        $this->assertSame('BR-02', $second->code);

        app(DeleteBranch::class)->execute($second, $owner);

        $third = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه خودکار سوم',
        ]);

        $this->assertSame('BR-03', $third->code);
    }

    public function test_first_branch_is_automatically_main_when_no_main_branch_exists(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        $branch = $this->createBranch($workspace, $owner, 'اولین شعبه', 'FIRST', false);

        $this->assertTrue($branch->fresh()->is_main);
        $this->assertSame(
            1,
            Branch::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('is_main', true)
                ->count(),
        );
    }

    public function test_database_rejects_a_second_organization_for_the_same_workspace(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        $this->assertSame(
            1,
            Organization::query()
                ->where('tenant_id', $workspace->tenant_id)
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );

        try {
            Organization::query()->create([
                'tenant_id' => $workspace->tenant_id,
                'workspace_id' => $workspace->getKey(),
                'name' => 'سازمان تکراری',
                'business_type' => 'retail',
            ]);

            $this->fail('The database must reject a second Organization for one Workspace.');
        } catch (QueryException) {
            $this->assertSame(
                1,
                Organization::query()
                    ->where('tenant_id', $workspace->tenant_id)
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
            );
        }
    }

    public function test_new_branch_cannot_be_created_for_an_inactive_organization(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();
        $workspace->organization()->update(['status' => 'inactive']);

        try {
            $this->createBranch($workspace, $owner, 'شعبه سازمان غیرفعال', 'ORG-INACTIVE', false);
            $this->fail('A new branch must not be created for an inactive organization.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workspace', $exception->errors());
        }

        $this->assertDatabaseCount('branches', 0);
    }

    public function test_current_main_branch_cannot_be_demoted_without_replacement(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();
        $mainBranch = $this->createBranch($workspace, $owner, 'شعبه اصلی', 'MAIN', true);

        try {
            app(UpdateBranch::class)->execute($mainBranch, $owner, ['is_main' => false]);
            $this->fail('A workspace must keep a main branch.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('is_main', $exception->errors());
        }

        $this->assertTrue($mainBranch->fresh()->is_main);
    }

    public function test_creating_a_new_main_branch_demotes_the_previous_main_branch(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        $first = $this->createBranch($workspace, $owner, 'شعبه اول', 'FIRST', true);
        $second = $this->createBranch($workspace, $owner, 'شعبه دوم', 'SECOND', true);

        $this->assertDatabaseHas('branches', [
            'id' => $first->getKey(),
            'is_main' => false,
        ]);
        $this->assertDatabaseHas('branches', [
            'id' => $second->getKey(),
            'is_main' => true,
        ]);
        $this->assertSame(
            1,
            Branch::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('is_main', true)
                ->count(),
        );

        $events = AuditEvent::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'workspace.branch.created')
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $events);
        $this->assertSame(
            ['status' => 'active', 'is_main' => true],
            $events->first()->metadata,
        );
        $this->assertStringNotContainsString(
            'نشانی خصوصی',
            json_encode($events->first()->metadata, JSON_THROW_ON_ERROR),
        );

        $demotionEvent = AuditEvent::query()
            ->where('event_key', 'workspace.branch.updated')
            ->where('subject_id', $first->getKey())
            ->firstOrFail();
        $this->assertSame(true, $demotionEvent->metadata['before']['is_main']);
        $this->assertSame(false, $demotionEvent->metadata['after']['is_main']);
    }

    public function test_promoting_an_existing_branch_demotes_the_previous_main_branch(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        $first = $this->createBranch($workspace, $owner, 'شعبه اول', 'FIRST', true);
        $second = $this->createBranch($workspace, $owner, 'شعبه دوم', 'SECOND', false);

        $updated = app(UpdateBranch::class)->execute(
            $second,
            $owner,
            ['is_main' => true],
        );

        $this->assertTrue($updated->is_main);
        $this->assertDatabaseHas('branches', [
            'id' => $first->getKey(),
            'is_main' => false,
        ]);
        $this->assertSame(
            1,
            Branch::query()
                ->where('workspace_id', $workspace->getKey())
                ->where('is_main', true)
                ->count(),
        );

        $updateEvent = AuditEvent::query()
            ->where('event_key', 'workspace.branch.updated')
            ->where('subject_id', $second->getKey())
            ->firstOrFail();

        $this->assertSame(
            ['status' => 'active', 'is_main' => false],
            $updateEvent->metadata['before'],
        );
        $this->assertSame(
            ['status' => 'active', 'is_main' => true],
            $updateEvent->metadata['after'],
        );
        $this->assertContains('is_main', $updateEvent->metadata['changed_fields']);

        $demotedEvent = AuditEvent::query()
            ->where('event_key', 'workspace.branch.updated')
            ->where('subject_id', $first->getKey())
            ->firstOrFail();
        $this->assertSame(true, $demotedEvent->metadata['before']['is_main']);
        $this->assertSame(false, $demotedEvent->metadata['after']['is_main']);
    }

    public function test_failed_main_branch_promotion_rolls_back_the_previous_main_demotion(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        $first = $this->createBranch($workspace, $owner, 'شعبه اصلی فعلی', 'MAIN-ROLLBACK-A', true);
        $second = $this->createBranch($workspace, $owner, 'شعبه جایگزین', 'MAIN-ROLLBACK-B', false);

        $audit = $this->mock(RecordAuditEvent::class);
        $audit->shouldReceive('execute')
            ->once()
            ->andThrow(new \RuntimeException('Simulated audit failure.'));

        try {
            app(UpdateBranch::class)->execute($second, $owner, ['is_main' => true]);
            $this->fail('A failed audit must abort the main branch promotion transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated audit failure.', $exception->getMessage());
        }

        $this->assertDatabaseHas('branches', [
            'id' => $first->getKey(),
            'is_main' => true,
        ]);
        $this->assertDatabaseHas('branches', [
            'id' => $second->getKey(),
            'is_main' => false,
        ]);
        $this->assertSame(
            1,
            Branch::query()
                ->where('organization_id', $first->organization_id)
                ->where('is_main', true)
                ->count(),
        );
    }

    public function test_only_the_workspace_owner_can_create_a_branch(): void
    {
        [$owner, $workspace, $tenant] = $this->createBusinessWorkspaceWithTenant();
        $member = User::factory()->create();

        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->expectException(AuthorizationException::class);

        $this->createBranch($workspace, $member, 'شعبه غیرمجاز', 'DENIED', true);
    }

    public function test_non_owner_cannot_probe_branch_codes_when_creating_a_branch(): void
    {
        [$owner, $workspace, $tenant] = $this->createBusinessWorkspaceWithTenant();
        $this->createBranch($workspace, $owner, 'شعبه اصلی', 'MAIN-CODE', true);

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->post(route('workspaces.branches.store', $workspace), [
                'name' => 'شعبه غیرمجاز',
                'code' => 'MAIN-CODE',
            ])
            ->assertForbidden();
    }

    public function test_non_owner_cannot_probe_branch_codes_when_updating_a_branch(): void
    {
        [$owner, $workspace, $tenant] = $this->createBusinessWorkspaceWithTenant();
        $this->createBranch($workspace, $owner, 'شعبه اصلی', 'MAIN-CODE', true);
        $subBranch = $this->createBranch($workspace, $owner, 'شعبه فرعی', 'SUB-CODE', false);

        $member = User::factory()->create();
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $this->actingAs($member)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->put(route('branches.update', $subBranch), [
                'code' => 'MAIN-CODE',
            ])
            ->assertForbidden();
    }

    public function test_main_branch_cannot_be_deleted(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();
        $mainBranch = $this->createBranch($workspace, $owner, 'شعبه اصلی', 'MAIN', true);

        $this->expectException(ValidationException::class);

        app(DeleteBranch::class)->execute($mainBranch, $owner);
    }

    public function test_branch_with_financial_account_cannot_be_deleted(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();
        $this->createBranch($workspace, $owner, 'شعبه اصلی', 'MAIN', true);
        $branch = $this->createBranch($workspace, $owner, 'شعبه دارای حساب', 'ACCOUNT-BRANCH', false);

        app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'صندوق شعبه',
            'type' => 'cash',
            'currency' => 'EUR',
            'branch_id' => $branch->getKey(),
        ]);

        try {
            app(DeleteBranch::class)->execute($branch, $owner);
            $this->fail('A branch with a financial account must not be physically deleted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch', $exception->errors());
        }

        $this->assertDatabaseHas('branches', [
            'id' => $branch->getKey(),
            'workspace_id' => $workspace->getKey(),
        ]);
        $this->assertDatabaseMissing('audit_events', [
            'event_key' => 'workspace.branch.deleted',
            'subject_id' => $branch->getKey(),
        ]);
    }

    public function test_branch_with_restaurant_dining_area_cannot_be_deleted(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();
        $this->createBranch($workspace, $owner, 'شعبه اصلی', 'MAIN', true);
        $branch = $this->createBranch($workspace, $owner, 'شعبه رستوران', 'RESTAURANT-BRANCH', false);

        DB::table('restaurant_dining_areas')->insert([
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $branch->getKey(),
            'name' => 'سالن اصلی',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(DeleteBranch::class)->execute($branch, $owner);
            $this->fail('A branch with restaurant records must not be physically deleted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch', $exception->errors());
        }

        $this->assertDatabaseHas('branches', [
            'id' => $branch->getKey(),
            'workspace_id' => $workspace->getKey(),
        ]);
        $this->assertDatabaseHas('restaurant_dining_areas', [
            'branch_id' => $branch->getKey(),
            'name' => 'سالن اصلی',
        ]);
    }

    public function test_deleting_a_non_main_branch_is_recorded_in_the_workspace_audit_log(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();
        $this->createBranch($workspace, $owner, 'شعبه اصلی', 'MAIN', true);
        $branch = $this->createBranch($workspace, $owner, 'شعبه فرعی', 'SUB', false);

        app(DeleteBranch::class)->execute($branch, $owner);

        $this->assertDatabaseMissing('branches', [
            'id' => $branch->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $workspace->tenant_id,
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.branch.deleted',
            'subject_type' => 'branch',
            'subject_id' => $branch->getKey(),
            'actor_user_id' => $owner->getKey(),
        ]);
    }

    public function test_database_rejects_a_branch_linked_to_another_workspace_organization_in_the_same_tenant(): void
    {
        [$owner, $workspace, $tenant] = $this->createBusinessWorkspaceWithTenant();

        $otherWorkspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری دوم'],
            [
                'name' => 'سازمان دوم',
                'business_type' => 'retail',
            ],
        );

        $otherOrganization = $otherWorkspace->organization()->firstOrFail();

        try {
            Branch::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'organization_id' => $otherOrganization->getKey(),
                'name' => 'شعبه با ارتباط نامعتبر',
                'code' => 'CROSS-WORKSPACE',
                'status' => 'active',
            ]);

            $this->fail('A branch must reference the organization belonging to its own workspace.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('branches', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'organization_id' => $otherOrganization->getKey(),
                'code' => 'CROSS-WORKSPACE',
            ]);
        }
    }

    public function test_database_rejects_a_branch_linked_to_another_tenants_organization(): void
    {
        [$ownerA, $workspaceA, $tenantA] = $this->createBusinessWorkspaceWithTenant();

        $ownerB = User::factory()->create();
        $tenantB = app(ProvisionPersonalTenant::class)->execute($ownerB);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenantB->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);
        $workspaceB = app(CreateBusinessWorkspace::class)->execute(
            $ownerB,
            ['name' => 'فضای کاری Tenant دوم'],
            [
                'name' => 'سازمان Tenant دوم',
                'business_type' => 'retail',
            ],
        );
        $organizationB = $workspaceB->organization()->firstOrFail();

        app(CurrentTenant::class)->set($tenantA);

        try {
            Branch::query()->create([
                'tenant_id' => $tenantA->getKey(),
                'workspace_id' => $workspaceA->getKey(),
                'organization_id' => $organizationB->getKey(),
                'name' => 'شعبه با سازمان Tenant دیگر',
                'code' => 'CROSS-TENANT',
                'status' => 'active',
            ]);

            $this->fail('A branch must not reference an organization from another tenant.');
        } catch (QueryException) {
            $this->assertDatabaseMissing('branches', [
                'tenant_id' => $tenantA->getKey(),
                'workspace_id' => $workspaceA->getKey(),
                'organization_id' => $organizationB->getKey(),
                'code' => 'CROSS-TENANT',
            ]);
        }
    }

    public function test_branch_cannot_be_updated_after_switching_to_another_tenant(): void
    {
        [$ownerA, $workspaceA] = $this->createBusinessWorkspace();
        $branch = $this->createBranch($workspaceA, $ownerA, 'شعبه امن', 'SAFE', true);

        $ownerB = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($ownerB);

        try {
            app(UpdateBranch::class)->execute(
                $branch,
                $ownerA,
                ['name' => 'تغییر غیرمجاز'],
            );

            $this->fail('A branch from another tenant must not be updated.');
        } catch (ModelNotFoundException) {
            $this->assertDatabaseHas('branches', [
                'id' => $branch->getKey(),
                'name' => 'شعبه امن',
            ]);
        }
    }

    /**
     * @return array{0: User, 1: Workspace}
     */
    public function test_database_allows_multiple_secondary_branches_but_rejects_a_second_main_branch(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        $main = $this->createBranch($workspace, $owner, 'شعبه اصلی', 'MAIN-DB', true);
        $secondaryOne = $this->createBranch($workspace, $owner, 'شعبه فرعی یک', 'SECONDARY-DB-1', false);
        $secondaryTwo = $this->createBranch($workspace, $owner, 'شعبه فرعی دو', 'SECONDARY-DB-2', false);

        $this->assertFalse($secondaryOne->fresh()->is_main);
        $this->assertFalse($secondaryTwo->fresh()->is_main);

        try {
            Branch::query()->create([
                'tenant_id' => $workspace->tenant_id,
                'workspace_id' => $workspace->getKey(),
                'organization_id' => $main->organization_id,
                'name' => 'شعبه اصلی تکراری',
                'code' => 'DUPLICATE-MAIN-DB',
                'is_main' => true,
                'status' => 'active',
            ]);

            $this->fail('The database must reject a second main branch for one organization.');
        } catch (QueryException) {
            $this->assertSame(
                1,
                Branch::query()
                    ->where('organization_id', $main->organization_id)
                    ->where('is_main', true)
                    ->count(),
            );
        }
    }

    public function test_deleting_main_branch_promotes_an_explicit_active_replacement_atomically(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        $main = $this->createBranch($workspace, $owner, 'شعبه اصلی فعلی', 'MAIN-REPLACE', true);
        $replacement = $this->createBranch($workspace, $owner, 'شعبه جایگزین', 'MAIN-NEW', false);

        app(DeleteBranch::class)->execute(
            $main,
            $owner,
            (int) $replacement->getKey(),
        );

        $this->assertDatabaseMissing('branches', ['id' => $main->getKey()]);
        $this->assertDatabaseHas('branches', [
            'id' => $replacement->getKey(),
            'is_main' => true,
        ]);
        $this->assertSame(
            1,
            Branch::query()
                ->where('organization_id', $replacement->organization_id)
                ->where('is_main', true)
                ->count(),
        );
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'workspace.branch.deleted',
            'subject_type' => 'branch',
            'subject_id' => $main->getKey(),
        ]);
        $this->assertDatabaseHas('audit_events', [
            'event_key' => 'workspace.branch.updated',
            'subject_type' => 'branch',
            'subject_id' => $replacement->getKey(),
        ]);
    }

    public function test_failed_main_branch_deletion_rolls_back_replacement_promotion(): void
    {
        [$owner, $workspace] = $this->createBusinessWorkspace();

        $main = $this->createBranch($workspace, $owner, 'شعبه اصلی دارای وابستگی', 'MAIN-DEPENDENT', true);
        $replacement = $this->createBranch($workspace, $owner, 'شعبه جایگزین', 'MAIN-ROLLBACK', false);

        app(CreateFinancialAccount::class)->execute($workspace, $owner, [
            'name' => 'حساب متصل به شعبه اصلی',
            'type' => 'cash',
            'currency' => 'EUR',
            'branch_id' => $main->getKey(),
        ]);

        try {
            app(DeleteBranch::class)->execute(
                $main,
                $owner,
                (int) $replacement->getKey(),
            );

            $this->fail('A branch with financial dependencies must not be deleted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch', $exception->errors());
        }

        $this->assertDatabaseHas('branches', [
            'id' => $main->getKey(),
            'is_main' => true,
        ]);
        $this->assertDatabaseHas('branches', [
            'id' => $replacement->getKey(),
            'is_main' => false,
        ]);
        $this->assertSame(
            1,
            Branch::query()
                ->where('organization_id', $main->organization_id)
                ->where('is_main', true)
                ->count(),
        );
        $this->assertDatabaseMissing('audit_events', [
            'event_key' => 'workspace.branch.deleted',
            'subject_id' => $main->getKey(),
        ]);
    }

    public function test_workspace_owner_without_active_tenant_membership_cannot_manage_branches(): void
    {
        [$owner, $workspace, $tenant] = $this->createBusinessWorkspaceWithTenant();
        $branch = $this->createBranch($workspace, $owner, 'شعبه اصلی', 'TENANT-OWNER-MEMBERSHIP', true);

        $tenant->users()->detach($owner->getKey());

        $this->expectException(AuthorizationException::class);

        app(UpdateBranch::class)->execute(
            $branch,
            $owner,
            ['name' => 'تغییر غیرمجاز پس از لغو عضویت Tenant'],
        );
    }

    public function test_workspace_owner_can_rename_a_branch_through_the_existing_update_route(): void
    {
        [$owner, $workspace, $tenant] = $this->createBusinessWorkspaceWithTenant();
        $branch = $this->createBranch($workspace, $owner, 'شعبه قدیمی', 'INLINE-RENAME', false);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->from(route('workspaces.branches.index', $workspace))
            ->put(route('branches.update', $branch), [
                'name' => 'شعبه به‌روزشده',
            ])
            ->assertRedirect(route('workspaces.branches.index', $workspace))
            ->assertSessionHas('status', 'branch-updated');

        $this->assertDatabaseHas('branches', [
            'id' => $branch->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'شعبه به‌روزشده',
        ]);

        // The authenticated request middleware clears its request-scoped tenant context
        // after the response. Restore the known tenant before querying the tenant-scoped
        // AuditEvent model in this test.
        app(CurrentTenant::class)->set($tenant);

        $event = AuditEvent::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('event_key', 'workspace.branch.updated')
            ->where('subject_id', $branch->getKey())
            ->firstOrFail();

        $this->assertContains('name', $event->metadata['changed_fields']);
    }

    public function test_workspace_branch_rename_rejects_an_empty_name_without_mutating_the_branch(): void
    {
        [$owner, $workspace, $tenant] = $this->createBusinessWorkspaceWithTenant();
        $branch = $this->createBranch($workspace, $owner, 'نام اولیه', 'INLINE-RENAME-EMPTY', false);

        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->getKey()])
            ->put(route('branches.update', $branch), ['name' => ''])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseHas('branches', [
            'id' => $branch->getKey(),
            'name' => 'نام اولیه',
        ]);
    }

    private function createBusinessWorkspace(): array
    {
        [$owner, $workspace] = $this->createBusinessWorkspaceWithTenant();

        return [$owner, $workspace];
    }

    /**
     * @return array{0: User, 1: Workspace, 2: Tenant}
     */
    private function createBusinessWorkspaceWithTenant(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();

        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری شعب'],
            [
                'name' => 'سازمان شعب',
                'business_type' => 'retail',
            ],
        );

        return [$owner, $workspace, $tenant];
    }

    private function createBranch(
        Workspace $workspace,
        User $user,
        string $name,
        string $code,
        bool $isMain,
    ): Branch {
        return app(CreateBranch::class)->execute(
            $workspace,
            $user,
            [
                'name' => $name,
                'code' => $code,
                'is_main' => $isMain,
                'address' => 'نشانی خصوصی',
                'phone' => '+49123456789',
            ],
        );
    }
}
