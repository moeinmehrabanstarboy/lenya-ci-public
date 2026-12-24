<?php

namespace Tests\Feature\Ai\Forms;

use App\Ai\Actions\ActionLifecycleService;
use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\ActionsToolProvider;
use App\Ai\Actions\ToolRegistry;
use App\Ai\Core\Runtime\LocalModelRuntime;
use App\Ai\Core\Runtime\RuntimeChunk;
use App\Ai\Forms\FormCatalogContextProvider;
use App\Ai\Forms\FormDraftService;
use App\Ai\Forms\FormRegistry;
use App\Ai\Forms\FormsToolProvider;
use App\Ai\Forms\Models\AiFormDraft;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\FakeAiRuntime;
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
        $this->assertSame([], $missing);
        $this->assertSame('draft', $draft->status);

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

    public function test_branch_update_form_only_changes_allowed_fields_after_explicit_approval(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه قدیمی',
            'province' => 'استان قبلی',
            'city' => 'شهر قبلی',
        ]);

        $drafts = app(FormDraftService::class);
        $draft = $drafts->create(
            'workspace.branch.update',
            [
                'branch_name' => 'شعبه قدیمی',
                'name' => 'شعبه جدید',
                'province' => 'استان جدید',
                'city' => 'شهر جدید',
            ],
            'branch-update-form-idempotency-0001',
            $context,
        );

        $preview = $drafts->preview($draft->public_id, $context);
        $this->assertSame('previewed', $preview['draft']->status);
        $this->assertSame('pending_approval', $preview['action']->status);
        $this->assertSame('workspace.branch.update', $preview['action']->tool_key);
        $this->assertSame('ویرایش مشخصات شعبه', $preview['action']->preview['title']);
        $this->assertSame('medium', $preview['action']->preview['risk']);
        $this->assertSame('شعبه قدیمی', $preview['action']->preview['branch_name']);
        $this->assertSame($branch->code, $preview['action']->preview['branch_code']);
        $this->assertStringContainsString('شعبه «شعبه قدیمی» با کد «'.$branch->code.'»', $preview['action']->preview['summary']);
        $this->assertArrayNotHasKey('branch_id', $preview['action']->preview);
        $this->assertCount(3, $preview['action']->preview['changes']);

        $this->assertDatabaseHas('branches', [
            'id' => $branch->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'شعبه قدیمی',
            'province' => 'استان قبلی',
            'city' => 'شهر قبلی',
            'code' => $branch->code,
            'status' => 'active',
            'is_main' => true,
        ]);

        $replayedPreview = $drafts->preview($draft->public_id, $context);
        $this->assertSame($preview['action']->public_id, $replayedPreview['action']->public_id);

        $actions = app(ActionLifecycleService::class);
        $approved = $actions->approve(
            $preview['action']->public_id,
            $preview['action']->snapshot_hash,
            $context,
        );
        $this->assertSame('approved', $approved->status);

        $completed = $actions->execute(
            $preview['action']->public_id,
            $preview['action']->snapshot_hash,
            $context,
        );
        $replayed = $actions->execute(
            $preview['action']->public_id,
            $preview['action']->snapshot_hash,
            $context,
        );

        $this->assertSame('completed', $completed->status);
        $this->assertSame($completed->result, $replayed->result);
        $this->assertSame('شعبه جدید', $completed->result['name']);
        $this->assertSame('استان جدید', $completed->result['province']);
        $this->assertSame('شهر جدید', $completed->result['city']);

        $this->assertDatabaseHas('branches', [
            'id' => $branch->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'شعبه جدید',
            'province' => 'استان جدید',
            'city' => 'شهر جدید',
            'code' => $branch->code,
            'status' => 'active',
            'is_main' => true,
        ]);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.branch.updated',
            'subject_id' => $branch->getKey(),
        ]);
        $this->assertDatabaseCount('ai_action_runs', 1);
    }

    public function test_branch_update_preview_supports_maximum_branch_name_and_code_length(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);

        $branchName = str_repeat('ش', 150);
        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => $branchName,
            'city' => 'تهران',
        ]);
        $branchCode = $branch->code;

        $draft = app(FormDraftService::class)->create(
            'workspace.branch.update',
            [
                'branch_name' => $branchName,
                'branch_city' => 'تهران',
                'city' => 'اصفهان',
            ],
            'branch-update-max-length-idempotency-0001',
            $context,
        );

        $preview = app(FormDraftService::class)->preview($draft->public_id, $context);
        $summary = (string) $preview['action']->preview['summary'];

        $this->assertSame($branchName, $preview['action']->preview['branch_name']);
        $this->assertSame($branchCode, $preview['action']->preview['branch_code']);
        $this->assertLessThanOrEqual(400, mb_strlen($summary, 'UTF-8'));
        $this->assertStringContainsString($branchName, $summary);
        $this->assertStringContainsString($branchCode, $summary);
    }

    public function test_branch_update_uses_location_when_branch_name_is_ambiguous(): void
    {
        [$owner, $tenant, $workspace, $context] = $this->createBusinessContext();
        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);

        $first = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه هم‌نام',
            'city' => 'تهران',
        ]);
        app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه هم‌نام',
            'city' => 'کرج',
        ]);

        try {
            app(ToolRegistry::class)->preview(
                'workspace.branch.update',
                [
                    'branch_name' => 'شعبه هم‌نام',
                    'city' => 'اصفهان',
                ],
                $context,
            );
            $this->fail('A duplicate branch name must require a disambiguating branch code.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_name', $exception->errors());
        }

        $preview = app(ToolRegistry::class)->preview(
            'workspace.branch.update',
            [
                'branch_name' => 'شعبه هم‌نام',
                'branch_city' => 'تهران',
                'city' => 'اصفهان',
            ],
            $context,
        );

        $this->assertSame('شعبه هم‌نام', $preview['branch_name']);
        $this->assertSame($first->code, $preview['branch_code']);
        $this->assertArrayNotHasKey('branch_id', $preview);
        $this->assertSame('تهران', $preview['changes'][0]['before']);
        $this->assertSame('اصفهان', $preview['changes'][0]['after']);
        $this->assertDatabaseHas('branches', [
            'id' => $first->getKey(),
            'city' => 'تهران',
        ]);
    }

    public function test_project_form_draft_requires_all_fields_and_executes_only_after_approval(): void
    {
        [, $tenant, $workspace, $context] = $this->createBusinessContext();
        $drafts = app(FormDraftService::class);
        $draft = $drafts->create(
            'projects.project.create',
            [],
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
        $this->assertDatabaseCount('project_accounting_projects', 0);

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
            'code' => 'PRJ-01',
        ]);
    }

    public function test_form_draft_patch_api_persists_autosaved_values_without_executing_the_action(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessContext();
        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);
        $this->actingAs($owner)->withSession([
            'current_tenant_id' => $tenant->getKey(),
            'current_workspace_id' => $workspace->getKey(),
        ]);

        $created = $this->postJson('/api/ai/v1/forms/workspace.branch.create/drafts', [
            'idempotency_key' => (string) Str::uuid(),
            'fields' => [
                'name' => 'شعبه ذخیره خودکار',
            ],
        ])->assertCreated()->assertJsonPath('data.status', 'draft');

        $draftId = $created->json('data.id');
        $this->assertIsString($draftId);

        $this->patchJson('/api/ai/v1/form-drafts/'.$draftId, [
            'fields' => [
                'city' => 'تهران',
            ],
        ])->assertOk()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.fields.name', 'شعبه ذخیره خودکار')
            ->assertJsonPath('data.fields.city', 'تهران');

        $storedDraftData = DB::table('ai_form_drafts')
            ->where('public_id', $draftId)
            ->value('draft_data');

        $this->assertIsString($storedDraftData);
        $this->assertStringNotContainsString('شعبه ذخیره خودکار', $storedDraftData);
        $this->assertStringNotContainsString('تهران', $storedDraftData);
        $this->assertSame(0, $workspace->branches()->count());
    }

    public function test_form_preview_api_returns_a_reviewable_action_and_executes_after_approval(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessContext();
        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);
        $this->actingAs($owner)->withSession([
            'current_tenant_id' => $tenant->getKey(),
            'current_workspace_id' => $workspace->getKey(),
        ]);

        $created = $this->postJson('/api/ai/v1/forms/workspace.branch.create/drafts', [
            'idempotency_key' => (string) Str::uuid(),
            'fields' => [
                'name' => 'شعبه فرم API',
            ],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'draft');

        $draftId = $created->json('data.id');
        $previewResponse = $this->postJson('/api/ai/v1/form-drafts/'.$draftId.'/preview', [])
            ->assertOk()
            ->assertJsonPath('data.draft.status', 'previewed')
            ->assertJsonPath('data.action.status', 'pending_approval')
            ->assertJsonPath('data.action.preview.title', 'ایجاد شعبه جدید')
            ->assertJsonPath('data.action.preview.risk', 'medium');

        $actionId = $previewResponse->json('data.action.id');
        $snapshotHash = $previewResponse->json('data.action.snapshot_hash');

        $this->assertIsString($actionId);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $snapshotHash);
        $this->assertSame(0, DB::table('branches')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());

        $replayedPreview = $this->postJson('/api/ai/v1/form-drafts/'.$draftId.'/preview', [])
            ->assertOk()
            ->assertJsonPath('data.action.id', $actionId);
        $this->assertSame($snapshotHash, $replayedPreview->json('data.action.snapshot_hash'));

        $this->postJson('/api/ai/v1/actions/'.$actionId.'/approve', [
            'snapshot_hash' => $snapshotHash,
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertSame(0, DB::table('branches')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());

        $this->postJson('/api/ai/v1/actions/'.$actionId.'/execute', [
            'snapshot_hash' => $snapshotHash,
        ])->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertSame(1, DB::table('branches')->where('tenant_id', $tenant->getKey())->where('workspace_id', $workspace->getKey())->count());
        $this->assertDatabaseHas('branches', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'code' => 'BR-01',
            'name' => 'شعبه فرم API',
        ]);
    }

    public function test_workspace_chat_creates_a_form_draft_and_keeps_it_private_to_its_creator(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessContext();
        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);
        $this->actingAs($owner)->withSession([
            'current_tenant_id' => $tenant->getKey(),
            'current_workspace_id' => $workspace->getKey(),
        ]);

        $runtime = new FakeAiRuntime;
        $runtime->chunks = [
            RuntimeChunk::toolCall('forms.draft.create', [
                'form_key' => 'workspace.branch.create',
                'fields' => ['name' => 'شعبه هوشمند'],
            ]),
        ];
        $this->app->instance(LocalModelRuntime::class, $runtime);

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'ساخت شعبه با دستیار',
        ]);

        $messageContent = 'یک شعبه به نام شعبه هوشمند بساز.';
        $clientRequestId = (string) Str::uuid();
        $messageUrl = '/api/ai/v1/conversations/'.$conversation->getKey().'/messages';

        $response = $this->post(
            $messageUrl,
            [
                'content' => $messageContent,
                'client_request_id' => $clientRequestId,
            ],
            ['Accept' => 'text/event-stream'],
        );
        $stream = $response->streamedContent();

        $response->assertOk();
        $this->assertStringContainsString('event: form.draft_ready', $stream);
        $this->assertStringContainsString('event: message.completed', $stream);
        $this->assertStringContainsString('form_catalog', implode("\n", array_column($runtime->lastMessages, 'content')));

        $draft = AiFormDraft::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('user_id', $owner->getKey())
            ->firstOrFail();

        $this->assertSame('workspace.branch.create', $draft->form_key);
        $this->assertSame('شعبه هوشمند', $draft->draft_data['name']);
        $this->assertSame('draft', $draft->status);
        $this->assertSame(0, $workspace->branches()->count());

        $assistantMessage = $conversation->messages()
            ->where('role', 'assistant')
            ->firstOrFail();
        $storedMetadata = $assistantMessage->metadata;
        $this->assertIsString($storedMetadata['form_draft_encrypted'] ?? null);
        $this->assertArrayNotHasKey('form_draft', $storedMetadata);
        $this->assertStringNotContainsString('شعبه هوشمند', $storedMetadata['form_draft_encrypted']);

        $replayed = $this->post(
            $messageUrl,
            [
                'content' => $messageContent,
                'client_request_id' => $clientRequestId,
            ],
            ['Accept' => 'text/event-stream'],
        );
        $replayedStream = $replayed->streamedContent();

        $replayed->assertOk();
        $this->assertStringContainsString('event: form.draft_ready', $replayedStream);
        $this->assertStringContainsString('event: message.completed', $replayedStream);
        $this->assertSame(1, $runtime->calls);
        $this->assertSame(1, AiFormDraft::query()->count());

        $this->getJson('/api/ai/v1/conversations/'.$conversation->getKey())
            ->assertOk()
            ->assertJsonPath('data.messages.items.1.metadata.form_draft.form_key', 'workspace.branch.create')
            ->assertJsonMissingPath('data.messages.items.1.metadata.form_draft_owner_user_id');

        $otherMember = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $otherMember->getKey(),
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $otherMember->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);
        $this->actingAs($otherMember)->withSession([
            'current_tenant_id' => $tenant->getKey(),
            'current_workspace_id' => $workspace->getKey(),
        ]);

        $this->getJson('/api/ai/v1/conversations/'.$conversation->getKey())
            ->assertOk()
            ->assertJsonMissingPath('data.messages.items.1.metadata.form_draft');
    }

    public function test_workspace_model_tools_and_form_catalog_hide_modules_without_member_permissions(): void
    {
        [, $tenant, $workspace] = $this->createBusinessContext();
        $member = User::factory()->create();

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);
        $this->workspaceContext->set($workspace);
        $context = [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'request_id' => 'test-member-tool-filter',
            'conversation_scope' => 'workspace',
        ];

        $this->assertSame([], app(FormCatalogContextProvider::class)->buildContext($context));
        $this->assertSame([], app(FormsToolProvider::class)->definitions($context));

        $toolKeys = array_column(
            app(ActionsToolProvider::class)->definitions($context),
            'key',
        );

        $this->assertNotContains('workspace.branch.create', $toolKeys);
        $this->assertNotContains('workspace.branch.update', $toolKeys);
        $this->assertNotContains('finance.report.read', $toolKeys);
        $this->assertContains('vertical.report.read', $toolKeys);
    }

    public function test_form_draft_rejects_unknown_fields_and_invalid_values(): void
    {
        [, , , $context] = $this->createBusinessContext();
        $drafts = app(FormDraftService::class);

        try {
            $drafts->create(
                'workspace.branch.create',
                [
                    'name' => 'نام معتبر',
                    'code' => 'INVALID CODE WITH SPACES',
                ],
                'form-idempotency-0002',
                $context,
            );

            $this->fail('A user-supplied branch code must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'این فیلد در فرم تعریف نشده است.',
                $exception->errors()['fields.code'][0],
            );
        }
    }

    public function test_form_registry_only_exposes_forms_for_available_tools(): void
    {
        [, , , $context] = $this->createBusinessContext();

        $forms = app(FormRegistry::class)->availableTo($context);

        $this->assertContains('workspace.branch.create', array_column($forms, 'key'));
        $this->assertContains('workspace.branch.update', array_column($forms, 'key'));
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
        $drafts->update($created->public_id, ['city' => 'تهران'], $context);

        $replayed = $drafts->create(
            'workspace.branch.create',
            ['name' => 'شعبه ثابت'],
            'form-idempotency-0003',
            $context,
        );

        $this->assertSame($created->public_id, $replayed->public_id);
        $this->assertSame('تهران', $replayed->draft_data['city']);
    }

    public function test_form_catalog_context_provider_returns_only_authorized_workspace_forms(): void
    {
        [, , , $context] = $this->createBusinessContext();
        $context['conversation_scope'] = 'workspace';

        $catalog = app(FormCatalogContextProvider::class)->buildContext($context);

        $this->assertArrayHasKey('form_catalog', $catalog);
        $forms = $catalog['form_catalog']['available_forms'];
        $keys = array_column($forms, 'key');

        $this->assertContains('workspace.branch.create', $keys);
        $this->assertContains('workspace.branch.update', $keys);
        $this->assertContains('projects.project.create', $keys);

        foreach ($forms as $form) {
            $this->assertIsString($form['title']);
            $this->assertIsArray($form['fields']);
            foreach ($form['fields'] as $field) {
                $this->assertArrayHasKey('key', $field);
                $this->assertArrayHasKey('label', $field);
                $this->assertArrayHasKey('type', $field);
            }
        }
    }

    public function test_form_registry_localizes_display_metadata_without_changing_form_contracts(): void
    {
        [, , , $context] = $this->createBusinessContext();
        $context['conversation_scope'] = 'workspace';

        $originalLocale = app()->getLocale();
        $schemas = [];
        $fieldContracts = [];
        $expected = [
            'fa' => [
                'projectTitle' => 'ثبت پروژه',
                'projectField' => 'عنوان پروژه',
                'branchCreateTitle' => 'ایجاد شعبه',
                'branchName' => 'نام شعبه',
                'branchNamePlaceholder' => 'مثلاً شعبه مرکزی',
                'status' => 'وضعیت',
                'active' => 'فعال',
                'inactive' => 'غیرفعال',
                'branchUpdateTitle' => 'ویرایش مشخصات شعبه',
                'branchUpdateName' => 'نام شعبه از فهرست مجاز',
            ],
            'en' => [
                'projectTitle' => 'Create project',
                'projectField' => 'Project title',
                'branchCreateTitle' => 'Create branch',
                'branchName' => 'Branch name',
                'branchNamePlaceholder' => 'For example: Central branch',
                'status' => 'Status',
                'active' => 'Active',
                'inactive' => 'Inactive',
                'branchUpdateTitle' => 'Update branch details',
                'branchUpdateName' => 'Branch name from the authorized list',
            ],
            'zh' => [
                'projectTitle' => '创建项目',
                'projectField' => '项目名称',
                'branchCreateTitle' => '创建分支',
                'branchName' => '分支名称',
                'branchNamePlaceholder' => '例如：中央分支',
                'status' => '状态',
                'active' => '启用',
                'inactive' => '停用',
                'branchUpdateTitle' => '更新分支信息',
                'branchUpdateName' => '从授权列表中选择的分支名称',
            ],
            'fr' => [
                'projectTitle' => 'Créer un projet',
                'projectField' => 'Titre du projet',
                'branchCreateTitle' => 'Créer une succursale',
                'branchName' => 'Nom de la succursale',
                'branchNamePlaceholder' => 'Par exemple : succursale centrale',
                'status' => 'Statut',
                'active' => 'Active',
                'inactive' => 'Inactive',
                'branchUpdateTitle' => 'Modifier les informations de la succursale',
                'branchUpdateName' => 'Nom de la succursale dans la liste autorisée',
            ],
            'ru' => [
                'projectTitle' => 'Создать проект',
                'projectField' => 'Название проекта',
                'branchCreateTitle' => 'Создать филиал',
                'branchName' => 'Название филиала',
                'branchNamePlaceholder' => 'Например: центральный филиал',
                'status' => 'Статус',
                'active' => 'Активен',
                'inactive' => 'Неактивен',
                'branchUpdateTitle' => 'Изменить сведения о филиале',
                'branchUpdateName' => 'Название филиала из разрешённого списка',
            ],
        ];

        try {
            foreach ($expected as $locale => $labels) {
                app()->setLocale($locale);

                $project = app(FormRegistry::class)->definition('projects.project.create');
                $branchCreate = app(FormRegistry::class)->definition('workspace.branch.create');
                $branchUpdate = app(FormRegistry::class)->definition('workspace.branch.update');

                $this->assertSame($labels['projectTitle'], $project['title']);
                $this->assertSame($labels['projectField'], $project['fields']['title']['label']);
                $this->assertSame($labels['branchCreateTitle'], $branchCreate['title']);
                $this->assertSame($labels['branchName'], $branchCreate['fields']['name']['label']);
                $this->assertSame($labels['branchNamePlaceholder'], $branchCreate['fields']['name']['placeholder']);
                $this->assertSame($labels['status'], $branchCreate['fields']['status']['label']);
                $this->assertSame($labels['active'], $branchCreate['fields']['status']['options'][0]['label']);
                $this->assertSame($labels['inactive'], $branchCreate['fields']['status']['options'][1]['label']);
                $this->assertSame($labels['branchUpdateTitle'], $branchUpdate['title']);
                $this->assertSame($labels['branchUpdateName'], $branchUpdate['fields']['branch_name']['label']);

                $this->assertSame('IR', $branchCreate['fields']['country_code']['default']);
                $this->assertArrayNotHasKey('label_key', $branchCreate['fields']['name']);
                $this->assertArrayNotHasKey('placeholder_key', $branchCreate['fields']['name']);
                $this->assertArrayNotHasKey('label_key', $branchCreate['fields']['status']['options'][0]);

                $currentSchemas = [
                    'projects.project.create' => $project['input_schema'],
                    'workspace.branch.create' => $branchCreate['input_schema'],
                    'workspace.branch.update' => $branchUpdate['input_schema'],
                ];
                $currentFieldContracts = [];
                foreach ([
                    'projects.project.create' => $project,
                    'workspace.branch.create' => $branchCreate,
                    'workspace.branch.update' => $branchUpdate,
                ] as $formKey => $form) {
                    $currentFieldContracts[$formKey] = [
                        'keys' => array_keys($form['fields']),
                        'metadata' => array_map(
                            static fn (array $field): array => [
                                'type' => $field['type'],
                                'required' => $field['required'],
                                'default' => $field['default'] ?? null,
                                'option_values' => array_column($field['options'] ?? [], 'value'),
                            ],
                            $form['fields'],
                        ),
                    ];
                }

                if ($schemas === []) {
                    $schemas = $currentSchemas;
                    $fieldContracts = $currentFieldContracts;
                } else {
                    $this->assertSame($schemas, $currentSchemas, "Input schemas changed for locale [{$locale}].");
                    $this->assertSame($fieldContracts, $currentFieldContracts, "Field contracts changed for locale [{$locale}].");
                }

                $catalog = app(FormCatalogContextProvider::class)->buildContext($context);
                $availableForms = $catalog['form_catalog']['available_forms'] ?? [];
                $catalogBranch = collect($availableForms)->firstWhere('key', 'workspace.branch.create');

                $this->assertIsArray($catalogBranch);
                $this->assertSame($labels['branchCreateTitle'], $catalogBranch['title']);
                $catalogName = collect($catalogBranch['fields'])->firstWhere('key', 'name');
                $this->assertSame($labels['branchName'], $catalogName['label']);
            }
        } finally {
            app()->setLocale($originalLocale);
        }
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
            [
                'name' => 'فضای کاری فرم AI',
                'workspace_profile' => 'contracting.company',
            ],
            [
                'name' => 'سازمان فرم AI',
                'contracting_type' => 'company',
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
