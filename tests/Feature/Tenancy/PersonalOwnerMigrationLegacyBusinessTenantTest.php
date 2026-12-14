<?php

namespace Tests\Feature\Tenancy;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PersonalOwnerMigrationLegacyBusinessTenantTest extends TestCase
{
    private string $connectionName = 'legacy_personal_owner_migration';

    private ?string $originalDefaultConnection = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDefaultConnection = config('database.default');

        config([
            'database.connections.'.$this->connectionName => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        DB::purge($this->connectionName);
        DB::setDefaultConnection($this->connectionName);

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
        });

        Schema::create('workspaces', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('type');
            $table->string('name');
            $table->string('slug');
            $table->unsignedBigInteger('personal_tenant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('tenant_user', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->string('role');
            $table->timestamps();
        });

        Schema::create('workspace_user', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('user_id');
            $table->string('role');
            $table->string('status');
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        DB::purge($this->connectionName);

        if ($this->originalDefaultConnection !== null) {
            DB::setDefaultConnection($this->originalDefaultConnection);
        }

        parent::tearDown();
    }

    public function test_business_only_and_detached_tenants_are_not_claimed_as_personal_tenants(): void
    {
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Owner One'],
            ['id' => 2, 'name' => 'Owner Two'],
        ]);

        DB::table('tenants')->insert([
            ['id' => 4, 'name' => 'Business Tenant', 'created_by' => 1],
            ['id' => 5, 'name' => 'Detached Tenant', 'created_by' => 1],
            ['id' => 6, 'name' => 'Existing Personal Tenant', 'created_by' => 2],
        ]);

        DB::table('workspaces')->insert([
            [
                'id' => 41,
                'tenant_id' => 4,
                'type' => 'business',
                'name' => 'Existing Business Workspace',
                'slug' => 'existing-business-workspace',
                'personal_tenant_id' => null,
            ],
            [
                'id' => 51,
                'tenant_id' => 5,
                'type' => 'business',
                'name' => 'Detached Business Workspace',
                'slug' => 'detached-business-workspace',
                'personal_tenant_id' => null,
            ],
            [
                'id' => 61,
                'tenant_id' => 6,
                'type' => 'personal',
                'name' => 'Personal Workspace',
                'slug' => 'personal',
                'personal_tenant_id' => 6,
            ],
        ]);

        DB::table('tenant_user')->insert([
            ['tenant_id' => 4, 'user_id' => 1, 'role' => 'owner'],
            ['tenant_id' => 6, 'user_id' => 2, 'role' => 'owner'],
        ]);

        DB::table('workspace_user')->insert([
            [
                'tenant_id' => 4,
                'workspace_id' => 41,
                'user_id' => 1,
                'role' => 'owner',
                'status' => 'active',
            ],
            [
                'tenant_id' => 6,
                'workspace_id' => 61,
                'user_id' => 2,
                'role' => 'owner',
                'status' => 'active',
            ],
        ]);

        $migration = require database_path(
            'migrations/2026_12_13_130000_add_personal_owner_to_tenants.php',
        );

        $migration->up();

        $this->assertTrue(Schema::hasColumn('tenants', 'personal_owner_id'));
        $this->assertNull(
            DB::table('tenants')->where('id', 4)->value('personal_owner_id'),
        );
        $this->assertNull(
            DB::table('tenants')->where('id', 5)->value('personal_owner_id'),
        );
        $this->assertSame(
            2,
            (int) DB::table('tenants')->where('id', 6)->value('personal_owner_id'),
        );
        $this->assertSame(3, DB::table('workspaces')->count());
        $this->assertSame(2, DB::table('workspace_user')->count());

        $migration->down();

        $this->assertFalse(Schema::hasColumn('tenants', 'personal_owner_id'));

        $migration->up();

        $this->assertSame(
            2,
            (int) DB::table('tenants')->where('id', 6)->value('personal_owner_id'),
        );
        $this->assertNull(
            DB::table('tenants')->where('id', 4)->value('personal_owner_id'),
        );
        $this->assertNull(
            DB::table('tenants')->where('id', 5)->value('personal_owner_id'),
        );
    }
}
