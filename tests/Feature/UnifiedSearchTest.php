<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\Plan;
use App\Models\User;
use App\Services\Projects\ProjectAccountingService;
use App\Services\Search\UnifiedSearchService;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UnifiedSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_unified_search_requires_authentication(): void
    {
        $this->getJson('/search?q=secure')->assertUnauthorized();
    }

    public function test_unified_search_returns_only_the_actor_visible_private_conversation_title(): void
    {
        $actor = User::factory()->create();
        $otherUser = User::factory()->create();
        $visible = AiConversation::query()->create([
            'user_id' => $actor->getKey(),
            'scope' => 'private',
            'title' => 'GlobalSearchPrivateConversationMarker',
            'last_message_at' => now(),
        ]);
        AiConversation::query()->create([
            'user_id' => $otherUser->getKey(),
            'scope' => 'private',
            'title' => 'GlobalSearchPrivateConversationMarker',
            'last_message_at' => now(),
        ]);

        $response = $this->actingAs($actor)
            ->getJson('/search?q=GlobalSearchPrivateConversationMarker')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('results.0.type', 'conversation')
            ->assertJsonPath('results.0.title', 'GlobalSearchPrivateConversationMarker')
            ->assertJsonPath(
                'results.0.href',
                '/ai?conversation='.$visible->getKey(),
            );

        $this->assertSame(
            ['type', 'title', 'description', 'href'],
            array_keys($response->json('results.0')),
        );
    }

    public function test_workspace_search_includes_authorized_projects_files_and_members_without_private_paths(): void
    {
        [$owner, $tenant, $workspace] = $this->business('فضای آزمون جست‌وجوی سراسری');
        app(CurrentWorkspace::class)->set($workspace);

        $currency = strtoupper((string) DB::table('organizations')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->value('currency'));
        $projects = app(ProjectAccountingService::class);
        $projectId = $projects->createProject($workspace->getKey(), $owner, [
            'title' => 'GlobalSearchWorkspaceMarker Project',
            'budget_amount' => '0.0000',
            'currency' => $currency,
            'idempotency_key' => 'global-search-marker-project-01',
        ]);

        Storage::fake('local');
        $documentId = $projects->attachDocument(
            $workspace->getKey(),
            $projectId,
            $owner,
            UploadedFile::fake()->createWithContent(
                'GlobalSearchWorkspaceMarker.pdf',
                "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n",
            ),
            'global-search-marker-document-01',
        );

        $member = User::factory()->create([
            'name' => 'GlobalSearchWorkspaceMarker Collaborator',
        ]);
        $tenant->users()->attach($member->getKey(), ['role' => 'member']);
        $workspace->users()->attach($member->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'active',
        ]);

        $inactiveMember = User::factory()->create([
            'name' => 'GlobalSearchWorkspaceMarker Inactive Collaborator',
        ]);
        $tenant->users()->attach($inactiveMember->getKey(), ['role' => 'member']);
        $workspace->users()->attach($inactiveMember->getKey(), [
            'tenant_id' => $tenant->getKey(),
            'role' => 'member',
            'status' => 'inactive',
        ]);

        $results = app(UnifiedSearchService::class)->search(
            $owner,
            'GlobalSearchWorkspaceMarker',
        );

        $this->assertSame(
            ['project', 'file', 'person'],
            array_values(array_unique(array_column($results, 'type'))),
        );
        $this->assertContains(
            '/workspaces/'.$workspace->getKey().'/projects/'.$projectId,
            array_column($results, 'href'),
        );
        $this->assertContains(
            '/workspaces/'.$workspace->getKey().'/projects/documents/'.$documentId,
            array_column($results, 'href'),
        );
        $this->assertContains(
            'GlobalSearchWorkspaceMarker Collaborator',
            array_column($results, 'title'),
        );
        $this->assertNotContains(
            'GlobalSearchWorkspaceMarker Inactive Collaborator',
            array_column($results, 'title'),
        );

        foreach ($results as $result) {
            $this->assertSame(
                ['type', 'title', 'description', 'href'],
                array_keys($result),
            );
            $this->assertArrayNotHasKey('path', $result);
            $this->assertArrayNotHasKey('disk', $result);
            $this->assertArrayNotHasKey('sha256', $result);
        }
    }

    /**
     * @return array{User, \App\Models\Tenant, \App\Models\Workspace}
     */
    private function business(string $name): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->getKey()]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name, 'workspace_profile' => 'contracting.company'],
            ['name' => $name.' سازمان', 'contracting_type' => 'company'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }
}
