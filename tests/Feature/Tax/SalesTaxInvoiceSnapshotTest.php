<?php

namespace Tests\Feature\Tax;

use App\Models\Plan;
use App\Models\TaxFiscalMemory;
use App\Models\TaxInvoiceDocument;
use App\Models\TaxInvoiceProfile;
use App\Models\TaxpayerProfile;
use App\Models\User;
use App\Services\Operations\SharedOperationsService;
use App\Services\Tax\CreateSalesTaxInvoiceSnapshot;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SalesTaxInvoiceSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private function business(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $plan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $plan->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'Tax snapshot integrity'],
            ['name' => 'Tax snapshot integrity organization', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    public function test_tax_profile_identifiers_are_encrypted_at_rest_and_decrypted_for_authorized_owner(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $response = $this->actingAs($owner)->post(
            route('workspaces.tax-invoices.profiles.store', $workspace),
            [
                'seller_legal_name' => 'شرکت نمونه آزمون',
                'taxpayer_identifier' => '12345678901234',
                'terminal_id' => 'TERM-TEST-001',
                'economic_code' => 'ECONOMIC-TEST-002',
                'credential_reference' => 'certificate.reference.2026',
            ],
        );

        $response->assertRedirect();

        $stored = DB::table('tax_invoice_profiles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('scope_key', 'workspace')
            ->first([
                'id',
                'taxpayer_identifier',
                'terminal_id',
                'economic_code',
                'credential_reference',
            ]);

        $this->assertNotNull($stored);
        $this->assertNotSame('12345678901234', $stored->taxpayer_identifier);
        $this->assertNotSame('TERM-TEST-001', $stored->terminal_id);
        $this->assertNotSame('ECONOMIC-TEST-002', $stored->economic_code);
        $this->assertNotSame('certificate.reference.2026', $stored->credential_reference);

        // HTTP middleware resets request-scoped tenant context after the response.
        app(CurrentTenant::class)->set($tenant);

        $profile = TaxInvoiceProfile::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($stored->id)
            ->firstOrFail();

        $this->assertSame('12345678901234', $profile->taxpayer_identifier);
        $this->assertSame('TERM-TEST-001', $profile->terminal_id);
        $this->assertSame('ECONOMIC-TEST-002', $profile->economic_code);
        $this->assertSame('certificate.reference.2026', $profile->credential_reference);
        $this->assertArrayNotHasKey('taxpayer_identifier', $profile->toArray());

        $this->actingAs($owner)
            ->get(route('workspaces.tax-invoices.index', $workspace))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('workspaces/tax-invoices/index')
                ->where('profiles.0.taxpayerIdentifier', '12345678901234')
                ->where('profiles.0.terminalId', 'TERM-TEST-001')
                ->where('profiles.0.economicCode', 'ECONOMIC-TEST-002')
                ->where('profiles.0.identifiersMasked', false)
            );
    }

    public function test_branch_member_must_select_an_assigned_branch_for_tax_profiles(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $mainBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی مالیاتی',
            'code' => 'TAX-MAIN',
            'is_main' => true,
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه دوم مالیاتی',
            'code' => 'TAX-OTHER',
            'is_main' => false,
        ]);

        $branchManager = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $branchManager->getKey(),
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $branchManager->getKey(),
            'role' => 'manager',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $mainBranch->getKey(),
            'user_id' => $branchManager->getKey(),
            'role' => 'branch_manager',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $profileData = [
            'seller_legal_name' => 'فروشنده شعبه',
            'taxpayer_identifier' => '11122233344455',
            'terminal_id' => 'TAX-BRANCH-001',
            'economic_code' => 'TAX-BRANCH-ECONOMIC',
        ];

        $this->actingAs($branchManager)
            ->post(route('workspaces.tax-invoices.profiles.store', $workspace), $profileData)
            ->assertForbidden();

        $this->actingAs($branchManager)
            ->post(route('workspaces.tax-invoices.profiles.store', $workspace), [
                ...$profileData,
                'branch_id' => $otherBranch->getKey(),
            ])
            ->assertForbidden();

        $this->actingAs($branchManager)
            ->post(route('workspaces.tax-invoices.profiles.store', $workspace), [
                ...$profileData,
                'branch_id' => $mainBranch->getKey(),
            ])
            ->assertRedirect();

        $profile = DB::table('tax_invoice_profiles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('scope_key', 'branch:'.$mainBranch->getKey())
            ->first();

        $this->assertNotNull($profile);
        $this->assertSame((int) $mainBranch->getKey(), (int) $profile->branch_id);
        $this->assertNotSame('11122233344455', $profile->taxpayer_identifier);

        $this->actingAs($branchManager)
            ->post(route('workspaces.tax-invoices.profiles.submit', [$workspace, $profile->id]))
            ->assertRedirect();

        $this->assertDatabaseHas('tax_invoice_profiles', [
            'id' => $profile->id,
            'status' => 'pending_review',
        ]);

        $this->actingAs($owner)
            ->post(route('workspaces.tax-invoices.profiles.store', $workspace), [
                'seller_legal_name' => 'پروفایل عمومی سازمان',
                'taxpayer_identifier' => '99988877766655',
                'terminal_id' => 'TAX-WORKSPACE-001',
                'economic_code' => 'TAX-WORKSPACE-EC',
            ])
            ->assertRedirect();

        $workspaceProfile = DB::table('tax_invoice_profiles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('scope_key', 'workspace')
            ->firstOrFail();

        $this->actingAs($branchManager)
            ->post(route('workspaces.tax-invoices.profiles.submit', [$workspace, $workspaceProfile->id]))
            ->assertForbidden();

        $this->actingAs($branchManager)
            ->get(route('workspaces.tax-invoices.index', $workspace))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('workspaces/tax-invoices/index')
                ->has('profiles', 2)
                ->where('profiles.0.identifiersMasked', false)
                ->where('profiles.0.taxpayerIdentifier', '11122233344455')
                ->where('profiles.1.identifiersMasked', true)
                ->where('profiles.1.taxpayerIdentifier', '••••6655')
                ->where('profiles.1.terminalId', '••••001')
            );
    }

    public function test_tax_profile_sandbox_approval_requires_a_distinct_owner_or_admin_reviewer(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $this->actingAs($owner)
            ->post(route('workspaces.tax-invoices.profiles.store', $workspace), [
                'seller_legal_name' => 'شرکت تفکیک وظایف',
                'taxpayer_identifier' => '55544433322211',
                'terminal_id' => 'TAX-MAKER-CHECKER-001',
                'economic_code' => 'TAX-MAKER-CHECKER-EC',
            ])
            ->assertRedirect();

        $profile = DB::table('tax_invoice_profiles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('scope_key', 'workspace')
            ->firstOrFail();

        $this->actingAs($owner)
            ->post(route('workspaces.tax-invoices.profiles.submit', [$workspace, $profile->id]))
            ->assertRedirect();

        $this->assertDatabaseHas('tax_invoice_profiles', [
            'id' => $profile->id,
            'status' => 'pending_review',
        ]);

        $this->actingAs($owner)
            ->post(route('workspaces.tax-invoices.profiles.approve-sandbox', [$workspace, $profile->id]))
            ->assertSessionHasErrors('profile');

        $this->assertDatabaseHas('tax_invoice_profiles', [
            'id' => $profile->id,
            'status' => 'pending_review',
            'reviewed_by' => null,
        ]);

        $reviewer = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $reviewer->getKey(),
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $reviewer->getKey(),
            'role' => 'admin',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($reviewer)
            ->post(route('workspaces.tax-invoices.profiles.approve-sandbox', [$workspace, $profile->id]))
            ->assertRedirect();

        $this->assertDatabaseHas('tax_invoice_profiles', [
            'id' => $profile->id,
            'status' => 'ready_for_sandbox',
            'reviewed_by' => $reviewer->getKey(),
        ]);
        $this->assertDatabaseHas('tax_invoice_profile_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'profile_id' => $profile->id,
            'event_key' => 'approved_for_sandbox',
            'actor_user_id' => $reviewer->getKey(),
        ]);
    }

    public function test_submission_history_uses_workspace_timezone_and_resolves_event_actor_name(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['timezone' => 'Asia/Tehran']);

        $this->actingAs($owner)
            ->post(route('workspaces.tax-invoices.profiles.store', $workspace), [
                'seller_legal_name' => 'شرکت تاریخچه صورتحساب',
                'taxpayer_identifier' => '12345678901234',
                'terminal_id' => 'TERM-HISTORY-001',
                'economic_code' => 'ECONOMIC-HISTORY-001',
            ])
            ->assertRedirect();

        $profile = DB::table('tax_invoice_profiles')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('scope_key', 'workspace')
            ->firstOrFail();

        $payload = json_encode([
            'snapshot_schema' => 'lenya.tax_invoice_snapshot.v1',
            'official_provider_schema' => false,
            'provenance' => ['external_submission_performed' => false],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $now = now();
        $submissionId = (int) DB::table('tax_invoice_outbox')->insertGetId([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'tax_profile_id' => $profile->id,
            'source_type' => 'sale_order',
            'source_id' => 999001,
            'invoice_uid' => (string) Str::uuid(),
            'idempotency_key' => 'test-tax-history-actor-0001',
            'payload_ciphertext' => Crypt::encryptString($payload),
            'payload_hash' => hash('sha256', $payload),
            'status' => 'awaiting_provider',
            'provider_key' => 'unconfigured',
            'provider_tracking_id' => null,
            'attempts' => 0,
            'created_by' => $owner->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('tax_invoice_outbox_events')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'submission_id' => $submissionId,
            'event_key' => 'snapshot_queued',
            'from_status' => null,
            'to_status' => 'awaiting_provider',
            'response_code' => null,
            'response_summary' => 'Snapshot داخلی ذخیره شد؛ ارسال خارجی انجام نشده است.',
            'actor_user_id' => $owner->getKey(),
            'occurred_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->actingAs($owner)
            ->get(route('workspaces.tax-invoices.submissions.show', [$workspace, $submissionId]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('workspaces/tax-invoices/submissions/show')
                ->where('workspace.timezone', 'Asia/Tehran')
                ->where('events.0.eventKey', 'snapshot_queued')
                ->where('events.0.actorName', $owner->name)
                ->where('events.0.occurredAt', $now->toIso8601String())
                ->missing('events.0.actorUserId')
                ->where('submission.providerKey', 'unconfigured')
                ->where('submission.status', 'awaiting_provider')
            );
    }

    public function test_branch_manager_cannot_view_or_download_an_unassigned_branch_submission(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $assignedBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز مشاهده صورتحساب',
            'code' => 'TAX-SHOW-A',
            'is_main' => true,
        ]);
        $otherBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه غیرمجاز مشاهده صورتحساب',
            'code' => 'TAX-SHOW-B',
            'is_main' => false,
        ]);

        $manager = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'manager',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $assignedBranch->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'branch_manager',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $now = now();
        $createProfile = function ($branch, string $suffix) use ($tenant, $workspace, $owner, $now): TaxInvoiceProfile {
            return TaxInvoiceProfile::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'scope_key' => 'branch:'.$branch->getKey(),
                'seller_legal_name' => 'فروشنده '.$suffix,
                'taxpayer_identifier' => 'TAX-SHOW-'.$suffix,
                'terminal_id' => 'TERM-SHOW-'.$suffix,
                'economic_code' => null,
                'credential_reference' => null,
                'environment' => 'sandbox',
                'provider_key' => 'unconfigured',
                'status' => 'draft',
                'created_by' => $owner->getKey(),
                'updated_by' => $owner->getKey(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        };

        $assignedProfile = $createProfile($assignedBranch, 'ASSIGNED');
        $otherProfile = $createProfile($otherBranch, 'OTHER');

        $createSubmission = function (TaxInvoiceProfile $profile, string $key) use (
            $tenant,
            $workspace,
            $owner,
            $now,
        ): int {
            $payload = json_encode([
                'snapshot_schema' => 'lenya.tax_invoice_snapshot.v1',
                'official_provider_schema' => false,
                'provenance' => ['external_submission_performed' => false],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return (int) DB::table('tax_invoice_outbox')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $profile->branch_id,
                'tax_profile_id' => $profile->getKey(),
                'source_type' => 'sale_order',
                'source_id' => 900_000 + (int) $profile->getKey(),
                'invoice_uid' => (string) Str::uuid(),
                'idempotency_key' => $key,
                'payload_ciphertext' => Crypt::encryptString($payload),
                'payload_hash' => hash('sha256', $payload),
                'status' => 'awaiting_provider',
                'provider_key' => 'unconfigured',
                'provider_tracking_id' => null,
                'attempts' => 0,
                'created_by' => $owner->getKey(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        };

        $assignedSubmission = $createSubmission($assignedProfile, 'tax-show-assigned-0001');
        $otherSubmission = $createSubmission($otherProfile, 'tax-show-other-0001');

        $this->actingAs($manager)
            ->get(route('workspaces.tax-invoices.submissions.show', [$workspace, $assignedSubmission]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('workspaces/tax-invoices/submissions/show')
                ->where('submission.branchId', (int) $assignedBranch->getKey())
            );

        $this->actingAs($manager)
            ->get(route('workspaces.tax-invoices.submissions.show', [$workspace, $otherSubmission]))
            ->assertNotFound();

        $this->actingAs($manager)
            ->get(route('workspaces.tax-invoices.submissions.internal-snapshot', [$workspace, $assignedSubmission]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=utf-8');

        $this->actingAs($manager)
            ->get(route('workspaces.tax-invoices.submissions.internal-snapshot', [$workspace, $otherSubmission]))
            ->assertNotFound();
    }

    public function test_submission_registry_filters_by_branch_status_and_workspace_local_date(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['timezone' => 'Asia/Tehran']);

        $firstBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه فیلتر اول',
            'code' => 'TAX-FILTER-A',
            'is_main' => true,
        ]);
        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه فیلتر دوم',
            'code' => 'TAX-FILTER-B',
            'is_main' => false,
        ]);

        $createProfile = function ($branch, string $suffix) use ($tenant, $workspace, $owner): TaxInvoiceProfile {
            return TaxInvoiceProfile::query()->create([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $branch->getKey(),
                'scope_key' => 'branch:'.$branch->getKey(),
                'seller_legal_name' => 'فروشنده فیلتر '.$suffix,
                'taxpayer_identifier' => 'TAX-FILTER-'.$suffix,
                'terminal_id' => 'TERM-FILTER-'.$suffix,
                'economic_code' => null,
                'credential_reference' => null,
                'environment' => 'sandbox',
                'provider_key' => 'unconfigured',
                'status' => 'draft',
                'created_by' => $owner->getKey(),
                'updated_by' => $owner->getKey(),
            ]);
        };

        $firstProfile = $createProfile($firstBranch, 'A');
        $secondProfile = $createProfile($secondBranch, 'B');

        $localDayEntry = Carbon::parse('2026-12-01 00:30:00', 'Asia/Tehran');
        $previousLocalDayEntry = Carbon::parse('2026-11-30 23:30:00', 'Asia/Tehran');

        $createSubmission = function (
            TaxInvoiceProfile $profile,
            string $status,
            Carbon $createdAt,
            int $sequence,
        ) use ($tenant, $workspace, $owner): int {
            $payload = json_encode([
                'snapshot_schema' => 'lenya.tax_invoice_snapshot.v1',
                'official_provider_schema' => false,
                'provenance' => ['external_submission_performed' => false],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return (int) DB::table('tax_invoice_outbox')->insertGetId([
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'branch_id' => $profile->branch_id,
                'tax_profile_id' => $profile->getKey(),
                'source_type' => 'sale_order',
                'source_id' => 950_000 + $sequence,
                'invoice_uid' => (string) Str::uuid(),
                'idempotency_key' => 'tax-filter-test-key-'.$sequence,
                'payload_ciphertext' => Crypt::encryptString($payload),
                'payload_hash' => hash('sha256', $payload),
                'status' => $status,
                'provider_key' => 'unconfigured',
                'provider_tracking_id' => null,
                'attempts' => 0,
                'created_by' => $owner->getKey(),
                'created_at' => $createdAt->copy()->utc(),
                'updated_at' => $createdAt->copy()->utc(),
            ]);
        };

        $expectedSubmission = $createSubmission(
            $firstProfile,
            'awaiting_provider',
            $localDayEntry,
            1,
        );
        $createSubmission($secondProfile, 'awaiting_provider', $localDayEntry, 2);
        $createSubmission($firstProfile, 'cancelled', $localDayEntry, 3);
        $createSubmission($firstProfile, 'awaiting_provider', $previousLocalDayEntry, 4);

        $url = route('workspaces.tax-invoices.index', $workspace).'?'.http_build_query([
            'branch_id' => $firstBranch->getKey(),
            'status' => 'awaiting_provider',
            'from' => '2026-12-01',
            'to' => '2026-12-01',
        ]);

        $this->actingAs($owner)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('workspaces/tax-invoices/index')
                ->has('submissions', 1)
                ->where('submissions.0.id', $expectedSubmission)
                ->where('submissions.0.branchId', (int) $firstBranch->getKey())
                ->where('submissions.0.status', 'awaiting_provider')
                ->where('submissionFilters.branchId', (string) $firstBranch->getKey())
                ->where('submissionFilters.status', 'awaiting_provider')
                ->where('submissionFilters.from', '2026-12-01')
                ->where('submissionFilters.to', '2026-12-01')
                ->where('workspace.timezone', 'Asia/Tehran')
            );
    }

    public function test_branch_member_cannot_filter_submission_registry_to_an_unassigned_branch(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        $assignedBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه فیلتر مجاز',
            'code' => 'TAX-FILTER-ALLOWED',
            'is_main' => true,
        ]);
        $unassignedBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه فیلتر غیرمجاز',
            'code' => 'TAX-FILTER-DENIED',
            'is_main' => false,
        ]);

        $manager = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'member',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'manager',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $assignedBranch->getKey(),
            'user_id' => $manager->getKey(),
            'role' => 'branch_manager',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $url = route('workspaces.tax-invoices.index', $workspace).'?'.http_build_query([
            'branch_id' => $unassignedBranch->getKey(),
        ]);

        $this->actingAs($manager)
            ->get($url)
            ->assertNotFound();
    }

    public function test_snapshot_rejects_a_sales_order_linked_to_another_sale_ledger_entry(): void
    {
        [$owner, $tenant, $workspace] = $this->business();
        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'tax-snapshot-product-0001',
            'sku' => 'TAX-SNAPSHOT-001',
            'name' => 'محصول آزمایشی',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TAX-SNAPSHOT-WH',
            'name' => 'انبار آزمایش صورتحساب',
        ]);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری آزمایشی',
            'type' => 'customer',
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'idempotency_key' => 'tax-snapshot-stock-0001',
        ]);

        $firstOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'tax-snapshot-sale-0001',
            'items' => [['product_id' => $productId, 'quantity' => '1.0000', 'unit_price' => '4.0000']],
        ]);
        $secondOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'tax-snapshot-sale-0002',
            'items' => [['product_id' => $productId, 'quantity' => '1.0000', 'unit_price' => '6.0000']],
        ]);

        $operations->postSale($workspace->getKey(), $firstOrderId, $owner, []);
        $operations->postSale($workspace->getKey(), $secondOrderId, $owner, []);

        $firstOrder = DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $firstOrderId)
            ->first(['ledger_entry_id']);
        $secondOrder = DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $secondOrderId)
            ->first(['ledger_entry_id']);

        $this->assertNotSame((int) $firstOrder->ledger_entry_id, (int) $secondOrder->ledger_entry_id);

        DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $firstOrderId)
            ->update(['ledger_entry_id' => $secondOrder->ledger_entry_id]);

        try {
            app(CreateSalesTaxInvoiceSnapshot::class)->execute($workspace, $owner, $firstOrderId);
            $this->fail('A sale must not create a tax snapshot from another sale ledger entry.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sale_order', $exception->errors());
        }

        $this->assertDatabaseCount('tax_invoice_outbox', 0);

        DB::table('operations_sales_orders')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $firstOrderId)
            ->update(['ledger_entry_id' => $firstOrder->ledger_entry_id]);

        $taxpayer = TaxpayerProfile::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'seller_legal_name' => 'فروشنده تأییدشده Snapshot',
            'taxpayer_identifier' => 'TAXPAYER-SNAPSHOT-VERIFIED-001',
            'economic_code' => 'ECONOMIC-SNAPSHOT-VERIFIED-001',
            'status' => 'active',
            'verified_by' => $owner->getKey(),
            'verified_at' => now(),
            'created_by' => $owner->getKey(),
        ]);

        TaxFiscalMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'taxpayer_profile_id' => $taxpayer->getKey(),
            'branch_id' => null,
            'fiscal_memory_identifier' => 'FISCAL-MEMORY-SNAPSHOT-VERIFIED-001',
            'label' => 'حافظه تأییدشده Snapshot',
            'status' => 'active',
            'verified_by' => $owner->getKey(),
            'verified_at' => now(),
            'created_by' => $owner->getKey(),
        ]);

        DB::table('tax_invoice_profiles')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => null,
            'scope_key' => 'workspace',
            'seller_legal_name' => 'شرکت فروشنده آزمایش',
            'taxpayer_identifier' => Crypt::encryptString('12345678901234'),
            'terminal_id' => Crypt::encryptString('TERM-SNAPSHOT-001'),
            'economic_code' => Crypt::encryptString('ECONOMIC-SNAPSHOT-002'),
            'credential_reference' => Crypt::encryptString('certificate.snapshot.2026'),
            'environment' => 'sandbox',
            'provider_key' => 'unconfigured',
            'status' => 'ready_for_sandbox',
            'reviewed_at' => now(),
            'reviewed_by' => $owner->getKey(),
            'created_by' => $owner->getKey(),
            'updated_by' => $owner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $submissionId = app(CreateSalesTaxInvoiceSnapshot::class)->execute(
            $workspace,
            $owner,
            $firstOrderId,
        );
        $outbox = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->first(['payload_ciphertext', 'payload_hash']);

        $this->assertNotNull($outbox);
        $snapshotJson = Crypt::decryptString((string) $outbox->payload_ciphertext);
        $snapshot = json_decode($snapshotJson, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('TAXPAYER-SNAPSHOT-VERIFIED-001', $snapshot['seller']['taxpayer_identifier']);
        $this->assertSame('ECONOMIC-SNAPSHOT-VERIFIED-001', $snapshot['seller']['economic_code']);
        $this->assertSame('FISCAL-MEMORY-SNAPSHOT-VERIFIED-001', $snapshot['seller']['fiscal_memory_identifier']);
        $this->assertArrayNotHasKey('terminal_id', $snapshot['seller']);
        $this->assertNotSame(
            DB::table('tax_invoice_profiles')->where('scope_key', 'workspace')->value('taxpayer_identifier'),
            $snapshot['seller']['taxpayer_identifier'],
        );
        $this->assertSame(hash('sha256', $snapshotJson), $outbox->payload_hash);
        $this->assertSame('unconfigured', $snapshot['provider_key']);
        $this->assertFalse($snapshot['provenance']['external_submission_performed']);
    }

    public function test_sale_snapshot_links_an_immutable_internal_document_to_the_selected_fiscal_memory(): void
    {
        [$owner, $tenant, $workspace] = $this->business();

        DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->update(['currency' => 'USD', 'currency_precision' => 2]);

        $operations = app(SharedOperationsService::class);
        $productId = $operations->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'tax-memory-product-0001',
            'sku' => 'TAX-MEMORY-001',
            'name' => 'محصول آزمایشی حافظه',
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
        ]);
        $warehouseId = $operations->storeWarehouse($workspace->getKey(), $owner, [
            'code' => 'TAX-MEMORY-WH',
            'name' => 'انبار حافظه مالیاتی',
        ]);
        $partyId = $operations->storeParty($workspace->getKey(), $owner, [
            'name' => 'مشتری حافظه مالیاتی',
            'type' => 'customer',
        ]);
        $operations->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '5.0000',
            'idempotency_key' => 'tax-memory-stock-0001',
        ]);
        $saleOrderId = $operations->createSale($workspace->getKey(), $owner, [
            'party_id' => $partyId,
            'warehouse_id' => $warehouseId,
            'currency' => 'USD',
            'idempotency_key' => 'tax-memory-sale-0001',
            'items' => [[
                'product_id' => $productId,
                'quantity' => '1.0000',
                'unit_price' => '12.0000',
            ]],
        ]);
        $operations->postSale($workspace->getKey(), $saleOrderId, $owner, []);

        $taxpayer = TaxpayerProfile::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'seller_legal_name' => 'فروشنده حافظه مالیاتی',
            'taxpayer_identifier' => 'TAXPAYER-INTERNAL-DOC-001',
            'economic_code' => 'ECONOMIC-INTERNAL-DOC-001',
            'status' => 'active',
            'verified_by' => $owner->getKey(),
            'verified_at' => now(),
            'created_by' => $owner->getKey(),
        ]);
        $memory = TaxFiscalMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'taxpayer_profile_id' => $taxpayer->getKey(),
            'branch_id' => null,
            'fiscal_memory_identifier' => 'FISCAL-MEMORY-INTERNAL-DOC-001',
            'label' => 'حافظه آزمایشی فروش',
            'status' => 'active',
            'verified_by' => $owner->getKey(),
            'verified_at' => now(),
            'created_by' => $owner->getKey(),
        ]);

        $otherMemory = TaxFiscalMemory::query()->create([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'taxpayer_profile_id' => $taxpayer->getKey(),
            'branch_id' => null,
            'fiscal_memory_identifier' => 'FISCAL-MEMORY-INTERNAL-DOC-002',
            'label' => 'حافظه دوم',
            'status' => 'active',
            'verified_by' => $owner->getKey(),
            'verified_at' => now(),
            'created_by' => $owner->getKey(),
        ]);

        try {
            app(CreateSalesTaxInvoiceSnapshot::class)->execute(
                $workspace,
                $owner,
                $saleOrderId,
            );
            $this->fail('Automatic fiscal-memory selection must reject ambiguous workspace-level memories.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('fiscal_memory_id', $exception->errors());
        }

        $this->assertDatabaseCount('tax_invoice_outbox', 0);

        $submissionId = app(CreateSalesTaxInvoiceSnapshot::class)->execute(
            $workspace,
            $owner,
            $saleOrderId,
            (int) $memory->getKey(),
        );

        $outbox = DB::table('tax_invoice_outbox')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $submissionId)
            ->first([
                'tax_profile_id',
                'tax_invoice_document_id',
                'invoice_uid',
                'payload_ciphertext',
                'payload_hash',
                'provider_key',
                'status',
            ]);

        $this->assertNotNull($outbox);
        $this->assertNull($outbox->tax_profile_id);
        $this->assertNotNull($outbox->tax_invoice_document_id);
        $this->assertSame('unconfigured', $outbox->provider_key);
        $this->assertSame('awaiting_provider', $outbox->status);

        $document = TaxInvoiceDocument::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->whereKey($outbox->tax_invoice_document_id)
            ->firstOrFail();

        $this->assertSame($document->document_uid, $outbox->invoice_uid);
        $this->assertSame($document->payload_hash, $outbox->payload_hash);
        $this->assertSame(
            $document->getRawOriginal('payload_ciphertext'),
            $outbox->payload_ciphertext,
        );

        $storedCiphertext = DB::table('tax_invoice_documents')
            ->where('id', $document->getKey())
            ->value('payload_ciphertext');
        $this->assertNotSame(
            (string) $document->payload_ciphertext,
            (string) $storedCiphertext,
        );
        $this->assertStringNotContainsString(
            'TAXPAYER-INTERNAL-DOC-001',
            (string) $storedCiphertext,
        );

        $snapshotJson = Crypt::decryptString((string) $outbox->payload_ciphertext);
        $snapshot = json_decode($snapshotJson, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('lenya.tax_invoice_snapshot.v2', $snapshot['snapshot_schema']);
        $this->assertSame('TAXPAYER-INTERNAL-DOC-001', $snapshot['seller']['taxpayer_identifier']);
        $this->assertSame(
            'FISCAL-MEMORY-INTERNAL-DOC-001',
            $snapshot['seller']['fiscal_memory_identifier'],
        );
        $this->assertSame(
            (int) $memory->getKey(),
            $snapshot['internal_document']['fiscal_memory_id'],
        );

        $this->actingAs($owner)
            ->get(route('workspaces.tax-invoices.submissions.show', [$workspace, $submissionId]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('workspaces/tax-invoices/submissions/show')
                ->where('submission.internalDocument.revision', 1)
                ->where('submission.internalDocument.taxpayerLegalName', 'فروشنده حافظه مالیاتی')
                ->where('submission.internalDocument.fiscalMemoryIdentifierMasked', '••••-001')
                ->where('submission.internalDocument.officialSchemaVersion', null)
            );

        $this->assertNull($snapshot['internal_document']['official_schema_version']);
        $this->assertNull($snapshot['internal_document']['official_tax_invoice_number']);
        $this->assertFalse($snapshot['provenance']['external_submission_performed']);

        // The HTTP middleware intentionally clears tenant context after each request.
        app(CurrentTenant::class)->set($tenant);

        $replayedSubmissionId = app(CreateSalesTaxInvoiceSnapshot::class)->execute(
            $workspace,
            $owner,
            $saleOrderId,
            (int) $memory->getKey(),
        );

        $this->assertSame($submissionId, $replayedSubmissionId);
        $this->assertDatabaseCount('tax_invoice_documents', 1);
        $this->assertDatabaseCount('tax_invoice_outbox', 1);

        try {
            app(CreateSalesTaxInvoiceSnapshot::class)->execute(
                $workspace,
                $owner,
                $saleOrderId,
                (int) $otherMemory->getKey(),
            );
            $this->fail('A posted sale with an existing immutable document must not switch fiscal memory.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('fiscal_memory_id', $exception->errors());
        }
    }
}
