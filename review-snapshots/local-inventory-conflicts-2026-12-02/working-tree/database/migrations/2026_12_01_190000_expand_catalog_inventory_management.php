<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    private const IMMUTABLE_TRIGGERS = [
        'ops_inventory_movements_immutable_update',
        'ops_inventory_movements_immutable_delete',
        'ops_inventory_transfers_immutable_update',
        'ops_inventory_transfers_immutable_delete',
        'ops_stocktakes_immutable_update',
        'ops_stocktakes_immutable_delete',
        'ops_stocktake_items_immutable_update',
        'ops_stocktake_items_immutable_delete',
    ];

    private function addImmutableTriggers(): void
    {
        $driver = DB::getDriverName();

        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            return;
        }

        foreach (self::IMMUTABLE_TRIGGERS as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }

        foreach ([
            'operations_inventory_movements' => 'Inventory movements are immutable',
            'operations_inventory_transfers' => 'Inventory transfers are immutable',
            'operations_stocktakes' => 'Stocktakes are immutable',
            'operations_stocktake_items' => 'Stocktake records are immutable',
        ] as $table => $message) {
            $updateTrigger = match ($table) {
                'operations_inventory_movements' => 'ops_inventory_movements_immutable_update',
                'operations_inventory_transfers' => 'ops_inventory_transfers_immutable_update',
                'operations_stocktakes' => 'ops_stocktakes_immutable_update',
                default => 'ops_stocktake_items_immutable_update',
            };
            $deleteTrigger = match ($table) {
                'operations_inventory_movements' => 'ops_inventory_movements_immutable_delete',
                'operations_inventory_transfers' => 'ops_inventory_transfers_immutable_delete',
                'operations_stocktakes' => 'ops_stocktakes_immutable_delete',
                default => 'ops_stocktake_items_immutable_delete',
            };

            if ($driver === 'mysql') {
                DB::unprepared("CREATE TRIGGER {$updateTrigger} BEFORE UPDATE ON {$table} FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'; END");
                DB::unprepared("CREATE TRIGGER {$deleteTrigger} BEFORE DELETE ON {$table} FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'; END");
            } else {
                DB::unprepared("CREATE TRIGGER {$updateTrigger} BEFORE UPDATE ON {$table} FOR EACH ROW BEGIN SELECT RAISE(ABORT, '{$message}'); END");
                DB::unprepared("CREATE TRIGGER {$deleteTrigger} BEFORE DELETE ON {$table} FOR EACH ROW BEGIN SELECT RAISE(ABORT, '{$message}'); END");
            }
        }
    }

    private function dropImmutableTriggers(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            return;
        }

        foreach (self::IMMUTABLE_TRIGGERS as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }
    }

    public function up(): void
    {
        Schema::create('operations_units', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('code', 32);
            $table->string('name', 80);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'ops_units_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_units_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'code'], 'ops_units_code_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'name'], 'ops_units_status_name_index');
        });

        Schema::table('operations_products', function (Blueprint $table): void {
            // Keep the readable unit name in the legacy column for existing consumers.
            $table->string('unit', 80)->change();
            $table->unsignedBigInteger('unit_id')->nullable()->after('unit');
            $table->string('barcode', 100)->nullable()->after('sku');
            $table->text('description')->nullable()->after('name');
            $table->json('attributes')->nullable()->after('description');

            $table->foreign(['tenant_id', 'workspace_id', 'unit_id'], 'ops_products_unit_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_units')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'barcode'], 'ops_products_barcode_unique');
        });

        DB::table('operations_products')
            ->whereNull('unit_id')
            ->orderBy('id')
            ->chunkById(500, function ($products): void {
                foreach ($products as $product) {
                    $name = trim((string) $product->unit);
                    $label = $name !== '' ? $name : 'نامشخص';
                    $code = 'legacy-'.substr(hash('sha256', $label), 0, 24);

                    DB::table('operations_units')->insertOrIgnore([
                        'tenant_id' => $product->tenant_id,
                        'workspace_id' => $product->workspace_id,
                        'code' => $code,
                        'name' => $label,
                        'status' => 'active',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $unitId = DB::table('operations_units')
                        ->where('tenant_id', $product->tenant_id)
                        ->where('workspace_id', $product->workspace_id)
                        ->where('code', $code)
                        ->value('id');

                    if ($unitId) {
                        DB::table('operations_products')
                            ->where('tenant_id', $product->tenant_id)
                            ->where('workspace_id', $product->workspace_id)
                            ->where('id', $product->id)
                            ->whereNull('unit_id')
                            ->update(['unit_id' => $unitId]);
                    }
                }
            });

        Schema::table('operations_inventory_movements', function (Blueprint $table): void {
            $table->string('reason', 255)->nullable()->after('type');
            $table->index(
                ['tenant_id', 'workspace_id', 'reference_type', 'reference_id'],
                'ops_movements_reference_index',
            );
        });

        Schema::create('operations_inventory_transfers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('from_warehouse_id');
            $table->unsignedBigInteger('to_warehouse_id');
            $table->decimal('quantity', 20, 4);
            $table->string('reason', 255)->nullable();
            $table->string('idempotency_key', 100);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'ops_inventory_transfers_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_inventory_transfers_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'from_warehouse_id'], 'ops_inventory_transfers_from_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'to_warehouse_id'], 'ops_inventory_transfers_to_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_inventory_transfers_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_inventory_transfers_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'created_at'], 'ops_inventory_transfers_history_index');
        });

        Schema::create('operations_stocktakes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->string('reason', 255);
            $table->string('idempotency_key', 100);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'ops_stocktakes_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'ops_stocktakes_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_stocktakes_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_stocktakes_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'recorded_at'], 'ops_stocktakes_history_index');
        });

        Schema::create('operations_stocktake_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('stocktake_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('system_quantity', 20, 4);
            $table->decimal('counted_quantity', 20, 4);
            $table->decimal('difference_quantity', 20, 4);
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'ops_stocktake_items_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'stocktake_id'], 'ops_stocktake_items_stocktake_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_stocktakes')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_stocktake_items_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'stocktake_id', 'product_id'], 'ops_stocktake_items_product_unique');
            $table->index(['tenant_id', 'workspace_id', 'product_id'], 'ops_stocktake_items_product_index');
        });

        $this->addImmutableTriggers();
    }

    public function down(): void
    {
        $this->dropImmutableTriggers();

        Schema::dropIfExists('operations_stocktake_items');
        Schema::dropIfExists('operations_stocktakes');
        Schema::dropIfExists('operations_inventory_transfers');

        Schema::table('operations_inventory_movements', function (Blueprint $table): void {
            $table->dropIndex('ops_movements_reference_index');
            $table->dropColumn('reason');
        });

        // Keep the wider legacy label column to avoid truncating unit names
        // created while the catalog extension was installed.
        Schema::table('operations_products', function (Blueprint $table): void {
            $table->dropForeign('ops_products_unit_fk');
            $table->dropUnique('ops_products_barcode_unique');
            $table->dropColumn(['unit_id', 'barcode', 'description', 'attributes']);
        });

        Schema::dropIfExists('operations_units');
    }
};
