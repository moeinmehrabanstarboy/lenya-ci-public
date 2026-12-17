<?php

use App\Support\Operations\MeasurementUnitCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tablesToRebuild = [
            'operations_units',
            'operations_purchase_order_items',
            'operations_sales_order_items',
            'operations_purchase_receipt_items',
            'operations_inventory_movements',
            'operations_stocktake_items',
            'operations_inventory_transfers',
        ];
        $sqliteTriggers = $this->suspendSqliteTriggersReferencing($tablesToRebuild);

        try {
            Schema::table('operations_units', function (Blueprint $table): void {
                $table->string('category', 32)->default('custom');
                $table->string('dimension', 32)->default('custom');
                $table->string('symbol', 24)->nullable();
                $table->string('ucum_code', 32)->nullable();
                $table->text('description')->nullable();
                $table->decimal('factor_to_base', 20, 4)->nullable();
                $table->boolean('is_system')->default(false);
                $table->unique(['tenant_id', 'workspace_id', 'category', 'symbol'], 'ops_units_symbol_unique');
                $table->unique(['tenant_id', 'workspace_id', 'ucum_code'], 'ops_units_ucum_unique');
            });

            Schema::create('operations_product_unit_conversions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('from_unit_id');
                $table->unsignedBigInteger('to_unit_id');
                $table->string('purpose', 20)->default('all');
                $table->decimal('factor', 20, 10);
                $table->string('status', 20)->default('active');
                $table->timestamps();

                $table->foreign(['tenant_id', 'workspace_id'], 'ops_uconv_workspace_fk')
                    ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_uconv_product_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'from_unit_id'], 'ops_uconv_from_unit_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_units')->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'to_unit_id'], 'ops_uconv_to_unit_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_units')->restrictOnDelete();
                $table->unique(
                    ['tenant_id', 'workspace_id', 'product_id', 'from_unit_id', 'purpose'],
                    'ops_uconv_product_from_purpose_uq',
                );
                $table->index(['tenant_id', 'workspace_id', 'product_id', 'status'], 'ops_uconv_product_status_idx');
            });

            $snapshots = [
                'operations_purchase_order_items' => 'ops_poi_entered_unit_fk',
                'operations_sales_order_items' => 'ops_soi_entered_unit_fk',
                'operations_purchase_receipt_items' => 'ops_receipt_entered_unit_fk',
                'operations_inventory_movements' => 'ops_move_entered_unit_fk',
                'operations_stocktake_items' => 'ops_stocktake_entered_unit_fk',
                'operations_inventory_transfers' => 'ops_transfer_entered_unit_fk',
            ];

            foreach ($snapshots as $tableName => $foreignName) {
                Schema::table($tableName, function (Blueprint $table) use ($foreignName): void {
                    $table->decimal('entered_quantity', 20, 4)->nullable();
                    $table->unsignedBigInteger('entered_unit_id')->nullable();
                    $table->decimal('unit_conversion_factor', 20, 10)->nullable();
                    $table->foreign(['tenant_id', 'workspace_id', 'entered_unit_id'], $foreignName)
                        ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_units')->restrictOnDelete();
                });
            }

            foreach (['operations_purchase_order_items', 'operations_sales_order_items'] as $tableName) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->decimal('entered_unit_price', 20, 4)->nullable();
                });
            }
        } finally {
            $this->restoreSqliteTriggers($sqliteTriggers);
        }

        DB::table('workspaces')
            ->select(['id', 'tenant_id'])
            ->orderBy('id')
            ->chunkById(100, function ($workspaces): void {
                foreach ($workspaces as $workspace) {
                    foreach (MeasurementUnitCatalog::defaults() as $definition) {
                        $aliases = MeasurementUnitCatalog::legacyNameAliases()[$definition['code']] ?? [];
                        $existing = DB::table('operations_units')
                            ->where('tenant_id', $workspace->tenant_id)
                            ->where('workspace_id', $workspace->id)
                            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($definition['name']))])
                            ->orderBy('id')
                            ->first();

                        $values = [
                            'category' => $definition['category'],
                            'dimension' => $definition['dimension'],
                            'symbol' => $definition['symbol'],
                            'ucum_code' => $definition['ucum_code'],
                            'description' => $definition['description'],
                            'factor_to_base' => $definition['factor_to_base'],
                            'is_system' => true,
                            'updated_at' => now(),
                        ];

                        if ($existing) {
                            DB::table('operations_units')
                                ->where('tenant_id', $workspace->tenant_id)
                                ->where('workspace_id', $workspace->id)
                                ->where('id', $existing->id)
                                ->update([...$values, 'code' => $definition['code']]);
                        } else {
                            DB::table('operations_units')->insertOrIgnore([
                                'tenant_id' => $workspace->tenant_id,
                                'workspace_id' => $workspace->id,
                                'code' => $definition['code'],
                                'name' => $definition['name'],
                                ...$values,
                                'status' => 'active',
                                'created_at' => now(),
                            ]);
                        }

                        // Old aliases retain their IDs for historical references,
                        // but are archived so only canonical standard units are offered.
                        foreach ($aliases as $alias) {
                            DB::table('operations_units')
                                ->where('tenant_id', $workspace->tenant_id)
                                ->where('workspace_id', $workspace->id)
                                ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($alias))])
                                ->update([
                                    'category' => $definition['category'],
                                    'dimension' => $definition['dimension'],
                                    'symbol' => null,
                                    'ucum_code' => null,
                                    'description' => 'واحد قدیمی هم‌معنی؛ برای ثبت جدید از واحد استاندارد استفاده کنید.',
                                    'factor_to_base' => $definition['factor_to_base'],
                                    'is_system' => true,
                                    'status' => 'inactive',
                                    'updated_at' => now(),
                                ]);
                        }

                        if (! DB::table('operations_units')
                            ->where('tenant_id', $workspace->tenant_id)
                            ->where('workspace_id', $workspace->id)
                            ->where('code', $definition['code'])
                            ->exists()) {
                            throw new RuntimeException(
                                'Unable to seed standard unit '.$definition['code'].' for workspace '.$workspace->id.'.',
                            );
                        }
                    }
                }
            });
    }

    public function down(): void
    {
        $tablesToRebuild = [
            'operations_units',
            'operations_purchase_order_items',
            'operations_sales_order_items',
            'operations_purchase_receipt_items',
            'operations_inventory_movements',
            'operations_stocktake_items',
            'operations_inventory_transfers',
        ];
        $sqliteTriggers = $this->suspendSqliteTriggersReferencing($tablesToRebuild);

        try {
            foreach ([
                'operations_inventory_transfers' => 'ops_transfer_entered_unit_fk',
                'operations_stocktake_items' => 'ops_stocktake_entered_unit_fk',
                'operations_inventory_movements' => 'ops_move_entered_unit_fk',
                'operations_purchase_receipt_items' => 'ops_receipt_entered_unit_fk',
                'operations_sales_order_items' => 'ops_soi_entered_unit_fk',
                'operations_purchase_order_items' => 'ops_poi_entered_unit_fk',
            ] as $tableName => $foreignName) {
                Schema::table($tableName, function (Blueprint $table) use ($foreignName, $tableName): void {
                    if (DB::connection()->getDriverName() === 'sqlite') {
                        // SQLite cannot drop a foreign key by its declared name.
                        // Supplying the local columns lets SQLiteGrammar rebuild
                        // the table and remove the matching composite constraint.
                        $table->dropForeign(['tenant_id', 'workspace_id', 'entered_unit_id']);
                    } else {
                        // MySQL uses the explicit names assigned in up().
                        $table->dropForeign($foreignName);
                    }

                    $columns = ['entered_quantity', 'entered_unit_id', 'unit_conversion_factor'];
                    if (in_array($tableName, ['operations_purchase_order_items', 'operations_sales_order_items'], true)) {
                        $columns[] = 'entered_unit_price';
                    }
                    $table->dropColumn($columns);
                });
            }

            Schema::dropIfExists('operations_product_unit_conversions');

            Schema::table('operations_units', function (Blueprint $table): void {
                $table->dropUnique('ops_units_symbol_unique');
                $table->dropUnique('ops_units_ucum_unique');
                $table->dropColumn([
                    'category',
                    'dimension',
                    'symbol',
                    'ucum_code',
                    'description',
                    'factor_to_base',
                    'is_system',
                ]);
            });
        } finally {
            $this->restoreSqliteTriggers($sqliteTriggers);
        }
    }

    /**
     * SQLite rebuilds a table when adding/dropping foreign-key columns. Triggers
     * attached to or referencing any rebuilt table must be removed temporarily:
     * otherwise SQLite can reject the temporary-table rename while validating
     * an external trigger body. Restore their exact stored SQL after the schema
     * changes so receipt immutability and snapshot behavior remain unchanged.
     *
     * @param  array<int, string>  $tableNames
     * @return  array<int, object>
     */
    private function suspendSqliteTriggersReferencing(array $tableNames): array
    {
        if (DB::connection()->getDriverName() !== 'sqlite' || $tableNames === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($tableNames), '?'));
        $references = implode(
            ' OR ',
            array_fill(0, count($tableNames), "INSTR(COALESCE(sql, ''), ?) > 0"),
        );
        $triggers = DB::select(
            "SELECT name, sql FROM sqlite_master WHERE type = ? AND (tbl_name IN ({$placeholders}) OR {$references})",
            ['trigger', ...$tableNames, ...$tableNames],
        );

        foreach ($triggers as $trigger) {
            $name = str_replace('"', '""', (string) $trigger->name);
            DB::unprepared('DROP TRIGGER IF EXISTS "'.$name.'"');
        }

        return $triggers;
    }

    /**
     * @param  array<int, object>  $triggers
     */
    private function restoreSqliteTriggers(array $triggers): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        foreach ($triggers as $trigger) {
            if (is_string($trigger->sql ?? null) && trim($trigger->sql) !== '') {
                DB::unprepared($trigger->sql);
            }
        }
    }
};
