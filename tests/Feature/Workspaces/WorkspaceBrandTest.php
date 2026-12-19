<?php

namespace Tests\Feature\Workspaces;

use App\Models\Plan;
use App\Models\User;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Services\Workspaces\UpdateWorkspaceBrand;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class WorkspaceBrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_brand_updates_are_workspace_scoped_and_audited(): void
    {
        [$owner, $tenant, $workspace] = $this->createBusinessWorkspace();

        $brand = app(UpdateWorkspaceBrand::class)->execute($workspace, $owner, [
            'display_name' => 'فروشگاه آفتاب',
            'slogan' => 'کیفیت در انتخاب',
            'description' => 'معرفی کوتاه فروشگاه',
        ]);

        $this->assertSame('فروشگاه آفتاب', $brand->display_name);
        $this->assertSame('کیفیت در انتخاب', $brand->slogan);
        $this->assertSame(1, (int) $brand->revision);

        $this->assertDatabaseHas('audit_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'event_key' => 'workspace.brand.updated',
            'subject_type' => 'workspace_brand',
            'subject_id' => $brand->getKey(),
        ]);

        $this->assertDatabaseHas('organizations', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'name' => 'سازمان برند',
        ]);
    }

    public function test_user_from_another_tenant_cannot_change_workspace_brand(): void
    {
        [, , $workspace] = $this->createBusinessWorkspace();

        $otherOwner = User::factory()->create();
        $otherTenant = app(ProvisionPersonalTenant::class)->execute($otherOwner);
        app(CurrentTenant::class)->set($otherTenant);

        $this->expectException(AuthorizationException::class);

        app(UpdateWorkspaceBrand::class)->execute($workspace, $otherOwner, [
            'display_name' => 'غیرمجاز',
            'slogan' => null,
            'description' => null,
        ]);
    }

    private function createBusinessWorkspace(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        app(CurrentTenant::class)->set($tenant);

        $growthPlan = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growthPlan->getKey()]);

        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => 'فروشگاه برند', 'workspace_profile' => 'commercial.retail'],
            ['name' => 'سازمان برند', 'business_type' => 'retail'],
        );

        return [$owner, $tenant, $workspace];
    }
}
