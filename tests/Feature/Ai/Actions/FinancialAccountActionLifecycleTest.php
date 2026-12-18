<?php

namespace Tests\\Feature\\Ai\\Actions;

use App\\Ai\\Actions\\ActionLifecycleService;
use App\\Ai\\Actions\\ActionsServiceProvider;
use App\\Models\\AiConversation;
use App\\Models\\FinancialAccount;
use App\\Models\\Plan;
use App\\Models\\User;
use App\\Services\\Tenancy\\ProvisionPersonalTenant;
use App\\Services\\Workspaces\\CreateBusinessWorkspace;
use App\\Support\\Tenancy\\CurrentTenant;
use App\\Support\\Workspaces\\CurrentWorkspace;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Str;
use Tests\\TestCase;

final class FinancialAccountActionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_financial_account_create_update_and_status_require_approval_and_revision_checks(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری چرخه حساب مالی'],
            ['name' => 'سازمان چرخه حساب مالی', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Financial account action lifecycle',
        ]);
        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
        ];

        $actions = app(ActionLifecycleService::class);
        $create = $actions->createPreview(
            'finance.account.create',
            ['name' => 'حساب نقدی آزمون', 'type' => 'cash', 'currency' => 'USD'],
            'finance-account-create-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $create->status);
        $this->assertSame(0, FinancialAccount::query()->where('workspace_id', $workspace->getKey())->count());

        $actions->approve($create->public_id, $create->snapshot_hash, $context);
        $created = $actions->execute($create->public_id, $create->snapshot_hash, $context);
        $this->assertSame('completed', $created->status);
        $this->assertSame('حساب نقدی آزمون', $created->result['name']);

        $account = FinancialAccount::query()
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($created->result['record_id'])
            ->firstOrFail();
        $this->assertNull($account->institution_name);
        $this->assertNull($account->reference_hint);

        $expectedRevision = $account->updated_at->format('Y-m-d\\TH:i:s.uP');
        $update = $actions->createPreview(
            'finance.account.update',
            [
                'account_id' => (int) $account->getKey(),
                'expected_updated_at' => $expectedRevision,
                'name' => 'حساب نقدی اصلاح‌شده',
                'type' => 'cash',
                'currency' => 'USD',
            ],
            'finance-account-update-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $update->status);
        $actions->approve($update->public_id, $update->snapshot_hash, $context);
        $updated = $actions->execute($update->public_id, $update->snapshot_hash, $context);
        $this->assertSame('completed', $updated->status);
        $this->assertSame('حساب نقدی اصلاح‌شده', $updated->result['name']);

        $account->refresh();
        $status = $actions->createPreview(
            'finance.account.status.set',
            [
                'account_id' => (int) $account->getKey(),
                'expected_updated_at' => $account->updated_at->format('Y-m-d\\TH:i:s.uP'),
                'is_active' => false,
            ],
            'finance-account-status-action-0001',
            $context,
        );
        $this->assertSame('pending_approval', $status->status);
        $actions->approve($status->public_id, $status->snapshot_hash, $context);
        $deactivated = $actions->execute($status->public_id, $status->snapshot_hash, $context);
        $this->assertSame('completed', $deactivated->status);
        $this->assertFalse($account->fresh()->is_active);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.account.created',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.account.updated',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'financial.account.status_changed',
        ]);
    }

    public function test_financial_account_update_rejects_stale_preview_revision(): void
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری نسخه حساب'],
            ['name' => 'سازمان نسخه حساب', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);

        $account = app(\\App\\Services\\Financial\\CreateFinancialAccount::class)->execute(
            $workspace,
            $owner,
            ['name' => 'حساب اولیه', 'type' => 'cash', 'currency' => 'USD'],
        );
        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Financial account stale revision',
        ]);
        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $owner,
            'tenant' => $tenant,
            'workspace' => $workspace,
        ];

        $actions = app(ActionLifecycleService::class);
        $preview = $actions->createPreview(
            'finance.account.update',
            [
                'account_id' => (int) $account->getKey(),
                'expected_updated_at' => $account->updated_at->format('Y-m-d\\TH:i:s.uP'),
                'name' => 'نام پیش‌نمایش',
                'type' => 'cash',
                'currency' => 'USD',
            ],
            'finance-account-stale-action-0001',
            $context,
        );
        $actions->approve($preview->public_id, $preview->snapshot_hash, $context);

        $account->update(['name' => 'نام تغییرکرده توسط کاربر']);

        try {
            $actions->execute($preview->public_id, $preview->snapshot_hash, $context);
            $this->fail('A stale financial account preview must not overwrite a newer account revision.');
        } catch (\\Illuminate\\Validation\\ValidationException) {
            $this->assertSame('نام تغییرکرده توسط کاربر', $account->fresh()->name);
        }
    }
}
