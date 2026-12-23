<?php

namespace Tests\Feature\Ai;

use App\Http\Controllers\Ai\Core\AiRequestController;
use App\Models\AiConversation;
use App\Models\AiRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Tenancy\ManageTenantMembers;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AiRequestIdentityAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_suspended_tenant_member_cannot_read_or_cancel_existing_workspace_ai_request(): void
    {
        [$user, $tenant, $workspace, $requestId, $tenantOwner] = $this->workspaceRequest();

        app(ManageTenantMembers::class)->updateStatus($tenantOwner, $user, 'inactive');

        $this->assertDatabaseHas('workspace_user', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $user->getKey(),
            'status' => 'active',
        ]);

        $request = Request::create('/api/ai/v1/requests/'.$requestId, 'GET');
        $request->setUserResolver(fn (): User => $user);

        try {
            app(AiRequestController::class)->show($request, $requestId);
            $this->fail('A suspended Tenant member must not inspect a Workspace AI request.');
        } catch (ModelNotFoundException) {
            $this->assertDatabaseHas('ai_requests', [
                'id' => $requestId,
                'status' => 'processing',
            ]);
        }

        $cancelRequest = Request::create('/api/ai/v1/requests/'.$requestId.'/cancel', 'POST');
        $cancelRequest->setUserResolver(fn (): User => $user);

        try {
            app(AiRequestController::class)->cancel($cancelRequest, $requestId);
            $this->fail('A suspended Tenant member must not cancel a Workspace AI request.');
        } catch (ModelNotFoundException) {
            $this->assertDatabaseHas('ai_requests', [
                'id' => $requestId,
                'status' => 'processing',
            ]);
        }
    }

    public function test_disabled_account_cannot_inspect_an_existing_private_ai_request(): void
    {
        $user = User::factory()->create();
        $conversation = AiConversation::query()->create([
            'user_id' => $user->getKey(),
            'scope' => 'private',
            'title' => 'Private conversation',
        ]);
        $request = AiRequest::query()->create([
            'conversation_id' => $conversation->getKey(),
            'user_id' => $user->getKey(),
            'client_request_id' => (string) Str::uuid(),
            'status' => 'processing',
            'started_at' => now(),
        ]);

        DB::table('users')
            ->where('id', $user->getKey())
            ->update(['disabled_at' => now()]);

        $httpRequest = Request::create('/api/ai/v1/requests/'.$request->getKey(), 'GET');
        $httpRequest->setUserResolver(fn (): User => $user);

        $this->expectException(ModelNotFoundException::class);
        app(AiRequestController::class)->show($httpRequest, (string) $request->getKey());
    }

    /**
     * @return array{User, Tenant, Workspace, string, User}
     */
    private function workspaceRequest(): array
    {
        $user = User::factory()->create();
        $tenant = Tenant::query()->create([
            'name' => 'AI request identity tenant',
            'created_by' => $user->getKey(),
        ]);

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $user->getKey(),
            'role' => 'owner',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentTenant::class)->set($tenant);

        $workspace = Workspace::query()->create([
            'tenant_id' => $tenant->getKey(),
            'type' => 'business',
            'name' => 'AI request identity workspace',
            'slug' => 'ai-request-identity-workspace',
            'personal_tenant_id' => null,
        ]);

        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $user->getKey(),
            'role' => 'owner',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $member = User::factory()->create();
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'member',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('workspace_user')->insert([
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'user_id' => $member->getKey(),
            'role' => 'manager',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(CurrentWorkspace::class)->set($workspace);

        $conversation = AiConversation::query()->create([
            'user_id' => $member->getKey(),
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'scope' => 'workspace',
            'title' => 'Workspace conversation',
        ]);

        $request = AiRequest::query()->create([
            'conversation_id' => $conversation->getKey(),
            'user_id' => $member->getKey(),
            'client_request_id' => (string) Str::uuid(),
            'status' => 'processing',
            'started_at' => now(),
        ]);

        return [$member, $tenant, $workspace, (string) $request->getKey(), $user];
    }
}
