<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantStorageEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_tables_with_tenant_ownership_columns_use_innodb_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Tenant storage engine guarantees are verified against MySQL 8.4.');
        }

        $tables = DB::select(
            <<<'SQL'
                SELECT DISTINCT t.TABLE_NAME, t.ENGINE
                FROM information_schema.TABLES AS tables
                INNER JOIN information_schema.COLUMNS AS c
                    ON c.TABLE_SCHEMA = t.TABLE_SCHEMA
                    AND c.TABLE_NAME = t.TABLE_NAME
                WHERE t.TABLE_SCHEMA = DATABASE()
                    AND t.TABLE_TYPE = 'BASE TABLE'
                    AND c.COLUMN_NAME = 'tenant_id'
                ORDER BY t.TABLE_NAME
            SQL,
        );

        $this->assertNotEmpty($tables, 'No tenant-owned tables were discovered.');

        foreach ($tables as $table) {
            $this->assertSame(
                'InnoDB',
                strtoupper((string) $table->ENGINE),
                sprintf('Tenant-owned table [%s] must use InnoDB.', $table->TABLE_NAME),
            );
        }
    }
}
