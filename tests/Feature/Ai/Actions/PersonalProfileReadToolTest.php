<?php

namespace Tests\Feature\Ai\Actions;

use App\Ai\Actions\ActionsServiceProvider;
use App\Ai\Actions\Providers\PersonalProfileReadToolProvider;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Workspaces\CurrentWorkspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PersonalProfileReadToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_private_profile_read_returns_only_the_owners_display_name_and_verification_state(): void
    {
        $owner = User::factory()->create([
            'name' => 'حساب شخصی آزمایشی',
            'email' => 'private-profile@example.test',
            'email_verified_at' => null,
        ]);
        $provider = app(PersonalProfileReadToolProvider::class);
        $context = [
            'user' => $owner,
            'conversation_scope' => 'private',
        ];

        $definition = collect($provider->definitions($context))
            ->firstWhere('key', 'personal.profile.summary.read');

        $this->assertNotNull($definition);
        $this->assertSame('read', $definition['operation']);
        $this->assertFalse($definition['requires_approval']);

        $result = $provider->preview('personal.profile.summary.read', [], $context);

        $this->assertSame([
            'module',
            'resource',
            'profile_name',
            'email_verified',
            'read_only',
        ], array_keys($result));
        $this->assertSame('personal_account', $result['module']);
        $this->assertSame('profile', $result['resource']);
        $this->assertSame('حساب شخصی آزمایشی', $result['profile_name']);
        $this->assertFalse($result['email_verified']);
        $this->assertTrue($result['read_only']);
        $this->assertStringNotContainsString($owner->email, json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertArrayNotHasKey('email', $result);
        $this->assertArrayNotHasKey('password', $result);
        $this->assertArrayNotHasKey('user_id', $result);

        $owner->forceFill(['email_verified_at' => now()])->save();
        $verified = $provider->preview('personal.profile.summary.read', [], $context);
        $this->assertTrue($verified['email_verified']);
    }

    public function test_profile_read_is_hidden_and_rejected_outside_the_private_owner_context(): void
    {
        $owner = User::factory()->create();
        $provider = app(PersonalProfileReadToolProvider::class);

        $workspaceContext = [
            'user' => $owner,
            'conversation_scope' => 'workspace',
            'tenant_id' => 10,
            'workspace_id' => 20,
            'conversation_tenant_id' => 10,
            'conversation_workspace_id' => 20,
        ];

        $this->assertSame([], $provider->definitions($workspaceContext));
        $this->expectException(AuthorizationException::class);
        $provider->preview('personal.profile.summary.read', [], $workspaceContext);
    }

    public function test_profile_read_rejects_tenant_markers_and_any_custom_arguments(): void
    {
        $owner = User::factory()->create();
        $provider = app(PersonalProfileReadToolProvider::class);
        $privateContext = [
            'user' => $owner,
            'conversation_scope' => 'private',
        ];

        $this->assertSame([], $provider->definitions([
            ...$privateContext,
            'conversation_workspace_id' => 20,
        ]));

        $this->expectException(AuthorizationException::class);
        $provider->preview('personal.profile.summary.read', [], [
            ...$privateContext,
            'tenant_id' => 10,
        ]);
    }

    public function test_profile_read_rejects_unexpected_arguments(): void
    {
        $owner = User::factory()->create();
        $provider = app(PersonalProfileReadToolProvider::class);
        $this->expectException(ValidationException::class);
        $provider->preview('personal.profile.summary.read', ['include_email' => true], [
            'user' => $owner,
            'conversation_scope' => 'private',
        ]);
    }

    public function test_private_profile_read_rejects_a_disabled_account_even_with_a_stale_trusted_user_model(): void
    {
        $owner = User::factory()->create(['name' => 'Disabled profile owner']);
        $staleOwner = User::query()->findOrFail($owner->getKey());
        $provider = app(PersonalProfileReadToolProvider::class);
        $context = [
            'user' => $staleOwner,
            'user_id' => (int) $staleOwner->getKey(),
            'conversation_scope' => 'private',
        ];

        DB::table('users')
            ->where('id', $owner->getKey())
            ->update(['disabled_at' => now()]);

        $this->assertSame([], $provider->definitions($context));

        $this->expectException(AuthorizationException::class);
        $provider->preview('personal.profile.summary.read', [], $context);
    }


}
