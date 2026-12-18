<?php

namespace Tests\\Feature\\Ai\\Actions;

use App\\Ai\\Actions\\ActionsServiceProvider;
use App\\Ai\\Actions\\Providers\\PersonalFinancePageReadToolProvider;
use App\\Models\\User;
use App\\Services\\Tenancy\\ProvisionPersonalTenant;
use App\\Support\\Tenancy\\CurrentTenant;
use App\\Support\\Workspaces\\CurrentWorkspace;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

final class PersonalFinancePageReadToolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(CurrentTenant::class, new CurrentTenant);
        app()->instance(CurrentWorkspace::class, new CurrentWorkspace);
        app()->register(ActionsServiceProvider::class);
    }

    public function test_calendar_read_is_private_owner_scoped_bounded_and_read_only(): void
    {
        $owner = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($owner);

        app(CurrentTenant::class)->set(null);
        $provider = app(PersonalFinancePageReadToolProvider::class);
        $context = [
            'user' => $owner,
            'conversation_scope' => 'private',
        ];

        $definitions = $provider->definitions($context);
        $calendar = collect($definitions)->firstWhere('key', 'personal.finance.calendar.read');

        $this->assertNotNull($calendar);
        $this->assertSame('read', $calendar['operation']);
        $this->assertFalse($calendar['requires_approval']);

        $result = $provider->preview('personal.finance.calendar.read', [], $context);

        $this->assertSame('personal_finance', $result['module']);
        $this->assertSame('calendar', $result['resource']);
        $this->assertMatchesRegularExpression('/^\\d{4}-(0[1-9]|1[0-2])$/', $result['month']);
        $this->assertSame([], $result['events']);
        $this->assertTrue($result['read_only']);
        $this->assertLessThanOrEqual(300, count($result['events']));
        $this->assertNull(app(CurrentTenant::class)->id());
    }

    public function test_calendar_read_is_not_offered_in_workspace_or_foreign_owner_context(): void
    {
        $owner = User::factory()->create();
        app(ProvisionPersonalTenant::class)->execute($owner);
        $provider = app(PersonalFinancePageReadToolProvider::class);

        $this->assertSame([], $provider->definitions([
            'user' => $owner,
            'conversation_scope' => 'workspace',
        ]));

        $outsider = User::factory()->create();
        $this->assertSame([], $provider->definitions([
            'user' => $outsider,
            'conversation_scope' => 'private',
        ]));
    }
}
