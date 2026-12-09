<?php

namespace Tests\Feature\Ai\Forms;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Forms\FormDraftService;
use App\Ai\Forms\FormRegistry;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FormDraftWorkflowTest extends TestCase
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
    }

    public function test_form_draft_collects_missing_fields_and_never_executes_on_preview(): void
    {
        [, , $workspace, $context] = $this->createBusinessContext();
        $drafts = app(FormDraftService::class);
        $draft = $drafts->create(
            'workspace.branch.create',
            ['name' => 'شعبه فرم'],
            'form-idempotency-0001',
            $context,
        );

        $missing = $drafts->missingFieldsFor($draft, $context);
        $this->assertSame('code', $missing[0]['key']);

        $updated = $drafts->update(
            $draft->public_id,
            ['code' => 'AI-FORM-001'],
            $context,
        );
        $this->assertSame('draft', $updated->status);

        $preview = $drafts->preview($draft->public_id, $context);
        $this->assertSame('previewed', $preview['draft']->status);
        $this->assertSame('pending_approval', $preview['action']->status);
        $this->assertSame(0, $workspace->branches()->count());

        try {
            $drafts->update($draft->public_id, ['name' => 'تغییر پس از Preview'], $context);
            $this->fail('A previewed form draft must not be editable.');
        } catch (ValidationException) {
            $this->assertSame(0, $workspace->branches()->count());
        }

        $approved = app(ActionLifecycleService::class)->approve(
            $preview['action']->public_id,
            $preview['action']->snapshot_hash,
            $context,
        );
        $this->assertSame('approved', $approved->status);
    }


    public function test_project_form_draft_requires_all_fields_and_executes_only_after_approval(): void
    {
        [, $tenant, $workspace, $context] = $this->createBusinessContext();
        $drafts = app(FormDraftService::class);
        $draft = $drafts->create(
            'projects.project.create',
            ['code' => 'AI-FORM-PRJ-001'],
            'form-project-create-idempotency-0001',
            $context,
        );

        $missing = $drafts->missingFieldsFor($draft, $context);
        $this->assertSame('title', $missing[0]['key']);

        $drafts->update($draft->public_id, [
            'title' => 'پروژه ثبت‌شده با فرم هوش مصنوعی',
        ], $context);
        $preview = $drafts->preview($draft->public_id, $context);

        $this->assertSame('previewed', $preview['draft']->status);
        $this->assertSame('pending_approval', $preview['action']->status);
        $this->assertDatabaseMissing('project_accounting_projects', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'AI-FORM-PRJ-001',
        ]);

        app(ActionLifecycleService::class)->approve(
            $preview['action']->public_id,
            $preview['action']->snapshot_hash,
            $context,
        );
        $completed = app(ActionLifecycleService::class)->execute(
            $preview['action']->public_id,
            $preview['action']->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completed->status);
        $this->assertDatabaseHas('project_accounting_projects', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'AI-FORM-PRJ-001',
        ]);
    }

    public function test_form_draft_rejects_unknown_fields_and_invalid_values(): void
    {
        [, , , $context] = $this->createBusinessContext();
        $drafts = app(FormDraftService::class);

        $this->expectException(ValidationException::class);
        $drafts->create(
            'workspace.branch.create',
            [
                'name' => 'نام معتبر',
                'code' => 'INVALID CODE WITH SPACES',
            ],
            'form-idempotency-0002',
            $context,
        );
    }

    public function test_form_registry_only_exposes_forms_for_available_tools(): void
    {
        [, , , $context] = $this->createBusinessContext();

        $forms = app(FormRegistry::class)->availableTo($context);

        $this->assertContains('workspace.branch.create', array_column($forms, 'key'));
        $this->assertContains('projects.project.create', array_column($forms, 'key'));
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace, 3: array<string, mixed>} */
    public function test_replaying_create_idempotency_after_draft_edit_returns_the_same_draft(): void
    {
        [, , , $context] = $this->createBusinessContext();
        $drafts = app(FormDraftService::class);

        $created = $drafts->create(
            'workspace.branch.create',
            ['name' => 'شعبه ثابت'],
            'form-idempotency-0003',
            $context,
        );
        $drafts->update($created->public_id, ['code' => 'AI-FORM-003'], $context);

        $replayed = $drafts->create(
            'workspace.branch.create',
            ['name' => 'شعبه ثابت'],
            'form-idempotency-0003',
            $context,
        );

        $this->assertSame($created->public_id, $replayed->public_id);
        $this->assertSame('AI-FORM-003', $replayed->draft_data['code']);
    }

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
            ['name' => 'فضای کاری فرم AI'],
            [
                'name' => 'سازمان فرم AI',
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
                'request_id' => 'test-form-request',
            ],
        ];
    }
}
