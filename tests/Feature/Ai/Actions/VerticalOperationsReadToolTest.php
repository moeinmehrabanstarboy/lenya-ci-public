<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\VerticalOperationsReadToolProvider;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class VerticalOperationsReadToolTest extends TestCase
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

    public function test_vertical_read_tools_are_available_only_for_the_active_profile_and_return_bounded_summaries(): void
    {
        $provider = app(VerticalOperationsReadToolProvider::class);

        $cases = [
            [
                'business_type' => 'hotel',
                'tool_key' => 'hospitality.overview.read',
                'module' => 'hospitality',
                'expected_key' => 'rooms',
                'detail_section' => 'reservations',
            ],
            [
                'business_type' => 'restaurant',
                'tool_key' => 'restaurant.overview.read',
                'module' => 'restaurant',
                'expected_key' => 'orders',
                'detail_section' => 'menu',
            ],
            [
                'business_type' => 'gaming_center',
                'tool_key' => 'gaming.overview.read',
                'module' => 'gaming',
                'expected_key' => 'sessions',
                'detail_section' => 'stations',
            ],
        ];

        foreach ($cases as $case) {
            [$owner, $tenant, $workspace, $branch, $context] = $this->createBusinessContext(
                $case['business_type'],
            );

            $definitions = $provider->definitions($context);
            $keys = array_column($definitions, 'key');

            $this->assertContains($case['tool_key'], $keys);
            $this->assertContains('vertical.records.read', $keys);
            $this->assertCount(2, $definitions, 'Only the current business profile may expose its own summary and detail tools.');

            $detailDefinition = collect($definitions)->firstWhere('key', 'vertical.records.read');
            $this->assertIsArray($detailDefinition);
            $this->assertSame(
                [$case['module']],
                $detailDefinition['parameters']['properties']['module']['enum'],
            );
            $this->assertContains(
                $case['detail_section'],
                $detailDefinition['parameters']['properties']['section']['enum'],
            );

            $before = [
                'branches' => DB::table('branches')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
                'audit_events' => DB::table('audit_events')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
                'actions' => DB::table('ai_action_runs')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
            ];

            $summary = $provider->preview($case['tool_key'], [], $context);

            $this->assertSame($case['module'], $summary['module']);
            $this->assertSame($workspace->name, $summary['workspace_name']);
            $this->assertSame($branch->name, $summary['branch_name']);
            $this->assertArrayHasKey($case['expected_key'], $summary);
            $this->assertArrayHasKey('privacy', $summary);

            $details = $provider->preview('vertical.records.read', [
                'module' => $case['module'],
                'section' => $case['detail_section'],
                'limit' => 7,
            ], $context);
            $this->assertSame($case['module'], $details['module']);
            $this->assertSame($case['detail_section'], $details['section']);
            $this->assertSame(7, $details['requested_limit']);
            $this->assertLessThanOrEqual(7, count($details['records']));
            $this->assertArrayHasKey('source_may_be_truncated', $details);

            $encoded = json_encode([
                'summary' => $summary,
                'details' => $details,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            foreach ([
                'guest_email',
                'guest_phone',
                'guest_name',
                'player_name',
                'unit_price',
                'nightly_rate_snapshot',
                'payment_method',
                'ledger_entry_id',
            ] as $sensitiveField) {
                $this->assertStringNotContainsString($sensitiveField, $encoded);
            }

            $after = [
                'branches' => DB::table('branches')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
                'audit_events' => DB::table('audit_events')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
                'actions' => DB::table('ai_action_runs')
                    ->where('tenant_id', $tenant->getKey())
                    ->where('workspace_id', $workspace->getKey())
                    ->count(),
            ];

            $this->assertSame($before, $after, 'Operational read tools must not write business, audit or action records.');
        }
    }

    public function test_detail_read_rejects_a_section_from_another_vertical_profile(): void
    {
        [, , , , $context] = $this->createBusinessContext('hotel');

        $this->expectException(AuthorizationException::class);
        app(VerticalOperationsReadToolProvider::class)->preview('vertical.records.read', [
            'module' => 'hospitality',
            'section' => 'orders',
        ], $context);
    }

    public function test_vertical_read_tool_rechecks_branch_membership_when_a_branch_is_explicitly_selected(): void
    {
        [$owner, $tenant, $workspace, $firstBranch] = $this->createBusinessContext('hotel');

        $secondBranch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه مجاز دستیار',
            'city' => 'کرج',
        ]);

        $member = User::factory()->create(['name' => 'کاربر شعبه‌ای']);
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        DB::table('branch_memberships')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'branch_id' => $secondBranch->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'employee',
            'status' => 'active',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $context = [
            'user' => $member,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_scope' => 'workspace',
        ];

        $provider = app(VerticalOperationsReadToolProvider::class);
        $definitions = $provider->definitions($context);
        $this->assertContains(
            'hospitality.overview.read',
            array_column($definitions, 'key'),
        );

        $accessibleSummary = $provider->preview('hospitality.overview.read', [], $context);
        $this->assertSame($secondBranch->name, $accessibleSummary['branch_name']);

        $this->expectException(AuthorizationException::class);
        $provider->preview('hospitality.overview.read', [
            'branch_name' => $firstBranch->name,
        ], $context);
    }


    public function test_restaurant_menu_and_floor_reference_sections_are_available_as_bounded_reads(): void
    {
        [, , , , $context] = $this->createBusinessContext('restaurant');
        $provider = app(VerticalOperationsReadToolProvider::class);
        $definitions = $provider->definitions($context);
        $detailDefinition = collect($definitions)->firstWhere('key', 'vertical.records.read');

        $this->assertIsArray($detailDefinition);
        $allowedSections = $detailDefinition['parameters']['properties']['section']['enum'];

        foreach (['menu_categories', 'modifier_groups', 'modifiers', 'areas'] as $section) {
            $this->assertContains($section, $allowedSections);

            $result = $provider->preview('vertical.records.read', [
                'module' => 'restaurant',
                'section' => $section,
                'limit' => 5,
            ], $context);

            $this->assertSame('restaurant', $result['module']);
            $this->assertSame($section, $result['section']);
            $this->assertSame(5, $result['requested_limit']);
            $this->assertSame([], $result['records']);
        }
    }

    /** @return array{0: User, 1: Tenant, 2: Workspace, 3: Branch, 4: array<string, mixed>} */
    private function createBusinessContext(string $businessType): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => $growthPlan->getKey(),
        ]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فضای کاری ابزار '.$businessType],
            [
                'name' => 'سازمان ابزار '.$businessType,
                'business_type' => $businessType,
            ],
        );
        $this->workspaceContext->set($workspace);

        $branch = app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی '.$businessType,
            'city' => 'تهران',
            'is_main' => true,
        ]);

        return [
            $owner,
            $tenant,
            $workspace,
            $branch,
            [
                'user' => $owner,
                'tenant' => $tenant,
                'workspace' => $workspace,
                'tenant_id' => (int) $tenant->getKey(),
                'workspace_id' => (int) $workspace->getKey(),
                'conversation_scope' => 'workspace',
                'request_id' => 'vertical-read-'.$businessType,
            ],
        ];
    }
}
