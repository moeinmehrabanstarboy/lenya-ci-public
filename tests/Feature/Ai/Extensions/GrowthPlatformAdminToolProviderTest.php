<?php

namespace Tests\Feature\Ai\Extensions;

use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Ai\Providers\GrowthPlatformAdminToolProvider;
use App\Models\AiConversation;
use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthCampaignSpend;
use App\Models\Growth\GrowthConversion;
use App\Models\Growth\GrowthIndustry;
use App\Models\Growth\GrowthLead;
use App\Models\Growth\GrowthTrackingEvent;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class GrowthPlatformAdminToolProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_allowlisted_platform_admin_can_read_only_aggregate_growth_metrics_in_private_conversation(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);
        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $context = $this->privateContext($admin, 'Summarize Growth platform performance.');

        $industry = GrowthIndustry::query()->create([
            'slug' => 'ai-retail',
            'name' => 'AI Retail',
            'name_fa' => 'خرده‌فروشی هوشمند',
            'status' => 'active',
        ]);
        $campaign = GrowthCampaign::query()->create([
            'industry_id' => $industry->getKey(),
            'name' => 'کمپین رشد هوشمند',
            'slug' => 'growth-ai-campaign',
            'objective' => 'lead_generation',
            'channel' => 'social',
            'status' => 'active',
            'currency' => 'IRR',
        ]);
        $lead = GrowthLead::query()->create([
            'industry_id' => $industry->getKey(),
            'campaign_id' => $campaign->getKey(),
            'name' => 'سرنخ محرمانه آزمون',
            'source' => 'landing_page',
            'stage' => 'new',
            'status' => 'open',
        ]);
        GrowthConversion::query()->create([
            'lead_id' => $lead->getKey(),
            'campaign_id' => $campaign->getKey(),
            'conversion_type' => 'paid',
            'value_minor' => 125000,
            'currency' => 'IRR',
            'converted_at' => now(),
        ]);
        GrowthCampaignSpend::query()->create([
            'campaign_id' => $campaign->getKey(),
            'amount_minor' => 50000,
            'currency' => 'IRR',
            'spent_at' => now(),
            'idempotency_key' => (string) Str::uuid(),
        ]);
        GrowthTrackingEvent::query()->create([
            'event_name' => 'page_view',
            'visitor_key' => hash('sha256', 'growth-platform-admin-visitor'),
            'industry_id' => $industry->getKey(),
            'campaign_id' => $campaign->getKey(),
            'page_path' => '/solutions/retail',
            'occurred_at' => now(),
        ]);

        $extensions = app(AiExtensionRegistry::class);
        $keys = array_column($extensions->toolDefinitions($context), 'key');
        $this->assertCount(count(array_unique($keys)), $keys);
        $this->assertSame(
            1,
            count(array_filter(
                $keys,
                static fn (string $key): bool => $key === 'growth.dashboard.summary.read',
            )),
        );
        $this->assertContains('growth.dashboard.summary.read', $keys);

        $preview = $extensions->preview('growth.dashboard.summary.read', [
            'from' => today()->subDays(7)->toDateString(),
            'to' => today()->toDateString(),
        ], $context);
        $result = $preview['result'];

        $this->assertSame(today()->subDays(7)->toDateString(), $result['from']);
        $this->assertSame(today()->toDateString(), $result['to']);
        $this->assertSame(1, $result['visitors']);
        $this->assertSame(1, $result['leads']);
        $this->assertSame(1, $result['paid_conversions']);
        $this->assertSame([
            ['currency' => 'IRR', 'amount_minor' => '125000'],
        ], $result['revenue_by_currency']);
        $this->assertSame([
            ['currency' => 'IRR', 'amount_minor' => '50000'],
        ], $result['cac_by_currency']);
        $this->assertSame('خرده‌فروشی هوشمند', $result['industry_performance'][0]['industry']);
        $this->assertSame('کمپین رشد هوشمند', $result['campaign_performance'][0]['campaign']);
        $this->assertSame(1, $result['campaign_performance'][0]['paid_conversions']);
        $this->assertLessThanOrEqual(93, count($result['daily_trend']));

        $encoded = json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([
            'سرنخ محرمانه آزمون',
            'growth-platform-admin-visitor',
            'visitor_key',
            'lead_id',
            'campaign_id',
            'industry_id',
            'conversion_id',
            'growth_conversion_id',
            'phone',
            'email',
            'user_id',
            'contact',
            'notes',
            'receipt',
        ] as $forbidden) {
            $this->assertStringNotContainsString(mb_strtolower($forbidden), mb_strtolower($encoded));
        }

        $this->assertNull(app(CurrentTenant::class)->id());
        $this->assertNull(app(CurrentWorkspace::class)->id());
    }


    public function test_disabled_allowlisted_account_cannot_use_growth_ai_tool_with_stale_user_context(): void
    {
        $admin = User::factory()->create();
        $staleAdmin = User::query()->findOrFail($admin->getKey());
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);
        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);
        $context = $this->privateContext($staleAdmin, 'Show Growth platform metrics.');
        $provider = app(GrowthPlatformAdminToolProvider::class);

        DB::table('users')
            ->where('id', $admin->getKey())
            ->update(['disabled_at' => now()]);

        $this->assertSame([], $provider->definitions($context));

        $this->expectException(AuthorizationException::class);
        $provider->preview('growth.dashboard.summary.read', [], $context);
    }

    public function test_growth_tool_is_not_exposed_to_non_allowlisted_private_users(): void
    {
        $admin = User::factory()->create();
        $ordinaryUser = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);
        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $context = $this->privateContext($ordinaryUser, 'Show Growth platform metrics.');
        $provider = app(GrowthPlatformAdminToolProvider::class);

        $this->assertSame([], $provider->definitions($context));

        $this->expectException(AuthorizationException::class);
        $provider->preview('growth.dashboard.summary.read', [], $context);
    }

    public function test_growth_tool_is_never_exposed_in_workspace_conversations_even_to_platform_admins(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);
        $tenant = app(ProvisionPersonalTenant::class)->execute($admin);
        app(CurrentTenant::class)->set($tenant);
        $tenant->subscription()->firstOrFail()->update([
            'plan_id' => Plan::query()->where('code', 'growth')->value('id'),
        ]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $admin,
            ['name' => 'Workspace Platform Admin Test'],
            ['name' => 'Platform Admin Test Organization', 'business_type' => 'retail'],
        );
        app(CurrentWorkspace::class)->set($workspace);
        $conversation = AiConversation::query()->create([
            'user_id' => $admin->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Workspace conversation',
        ]);

        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $admin->getKey(),
            'tenant_id' => (int) $tenant->getKey(),
            'workspace_id' => (int) $workspace->getKey(),
            'conversation_tenant_id' => (int) $tenant->getKey(),
            'conversation_workspace_id' => (int) $workspace->getKey(),
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'workspace',
            'user' => $admin,
            'tenant' => $tenant,
            'workspace' => $workspace,
            'user_message' => 'Show Growth platform metrics.',
        ];

        $keys = array_column(app(AiExtensionRegistry::class)->toolDefinitions($context), 'key');
        $this->assertNotContains('growth.dashboard.summary.read', $keys);
    }

    public function test_growth_report_date_window_is_strict_and_limited_to_93_days(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);
        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);
        $context = $this->privateContext($admin, 'Validate Growth report window.');
        $provider = app(GrowthPlatformAdminToolProvider::class);

        foreach ([
            ['from' => today()->toDateString(), 'to' => today()->subDay()->toDateString()],
            ['from' => '2026-2-01', 'to' => today()->toDateString()],
            ['from' => today()->subDays(93)->toDateString(), 'to' => today()->toDateString()],
        ] as $arguments) {
            try {
                $provider->preview('growth.dashboard.summary.read', $arguments, $context);
                $this->fail('Invalid or overlong Growth report dates must be rejected.');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }

    private function privateContext(User $user, string $message): array
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $user->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'scope' => 'private',
            'title' => 'Private Growth platform report',
        ]);

        return [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $user->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'conversation_tenant_id' => null,
            'conversation_workspace_id' => null,
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'private',
            'user' => $user,
            'tenant' => null,
            'workspace' => null,
            'user_message' => $message,
        ];
    }
}
