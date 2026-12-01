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
                SELECT DISTINCT tables.TABLE_NAME, tables.ENGINE
                FROM information_schema.TABLES AS tables
                INNER JOIN information_schema.COLUMNS AS columns
                    ON columns.TABLE_SCHEMA = tables.TABLE_SCHEMA
                    AND columns.TABLE_NAME = tables.TABLE_NAME
                WHERE tables.TABLE_SCHEMA = DATABASE()
                    AND tables.TABLE_TYPE = 'BASE TABLE'
                    AND columns.COLUMN_NAME = 'tenant_id'
                ORDER BY tables.TABLE_NAME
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
