<?php

namespace Tests\Feature\Ai\Extensions;

use App\Ai\Core\Extensions\AiExtensionRegistry;
use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBranch;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ToolProviderIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_conversation_exposes_only_the_owner_personal_finance_read_tool(): void
    {
        $owner = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($owner);

        app(CurrentTenant::class)->set(null);
        app(CurrentWorkspace::class)->set(null);

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'scope' => 'private',
            'title' => 'Private tool-provider integration',
        ]);

        $context = [
            'request_id' => (string) Str::uuid(),
            'user_id' => (int) $owner->getKey(),
            'tenant_id' => null,
            'workspace_id' => null,
            'conversation_tenant_id' => null,
            'conversation_workspace_id' => null,
            'conversation_id' => (int) $conversation->getKey(),
            'conversation_scope' => 'private',
            'user' => $owner,
            'tenant' => null,
            'workspace' => null,
            'user_message' => 'گزارش مالی شخصی من را نمایش بده.',
        ];

        $extensions = app(AiExtensionRegistry::class);
        $keys = array_column($extensions->toolDefinitions($context), 'key');

        $this->assertContains('personal.finance.summary.read', $keys);
        $this->assertContains('navigation.open', $keys);
        $this->assertNotContains('hospitality.overview.read', $keys);
        $this->assertNotContains('restaurant.overview.read', $keys);
        $this->assertNotContains('gaming.overview.read', $keys);
        $this->assertNotContains('forms.draft.create', $keys);

        $preview = $extensions->preview(
            'personal.finance.summary.read',
            [],
            $context,
        );

        $this->assertSame('personal_finance', $preview['result']['module']);
        $this->assertTrue($preview['result']['methodology']['read_only']);
        $this->assertNull(app(CurrentTenant::class)->id());
        $this->assertNull(app(CurrentWorkspace::class)->id());
    }

    public function test_workspace_conversation_exposes_only_the_active_vertical_read_tool(): void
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
            ['name' => 'فضای کاری یکپارچه‌سازی هوش مصنوعی'],
            [
                'name' => 'سازمان یکپارچه‌سازی هوش مصنوعی',
                'business_type' => 'hotel',
            ],
        );
        app(CurrentWorkspace::class)->set($workspace);

        app(CreateBranch::class)->execute($workspace, $owner, [
            'name' => 'شعبه اصلی آزمون یکپارچه‌سازی',
            'city' => 'تهران',
            'is_main' => true,
        ]);

        $conversation = AiConversation::query()->create([
            'user_id' => $owner->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Workspace tool-provider integration',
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
            'user_message' => 'وضعیت عملیاتی اقامتگاه را بررسی کن.',
        ];

        $extensions = app(AiExtensionRegistry::class);
        $keys = array_column($extensions->toolDefinitions($context), 'key');

        $this->assertContains('hospitality.overview.read', $keys);
        $this->assertContains('navigation.open', $keys);
        $this->assertContains('forms.draft.create', $keys);
        $this->assertNotContains('restaurant.overview.read', $keys);
        $this->assertNotContains('gaming.overview.read', $keys);
        $this->assertNotContains('personal.finance.summary.read', $keys);

        $preview = $extensions->preview(
            'hospitality.overview.read',
            [],
            $context,
        );

        $this->assertSame('hospitality', $preview['result']['module']);
        $this->assertSame($workspace->name, $preview['result']['workspace_name']);
        $this->assertSame('workspace', $context['conversation_scope']);
    }
}
