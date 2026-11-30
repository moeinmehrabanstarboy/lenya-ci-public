<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function workspaceForeign(Blueprint $table, string $name): void
    {
        $table->foreign(['tenant_id', 'workspace_id'], $name)
            ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
    }

    private function entityUnique(Blueprint $table, string $name): void
    {
        $table->unique(['tenant_id', 'workspace_id', 'id'], $name);
    }

    public function up(): void
    {
        Schema::create('operations_parties', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('code', 64)->nullable();
            $table->string('name', 180);
            $table->string('type', 20);
            $table->string('phone', 40)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $this->workspaceForeign($table, 'ops_parties_workspace_fk');
            $this->entityUnique($table, 'ops_parties_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'code'], 'ops_parties_code_unique');
            $table->unique(['tenant_id', 'workspace_id', 'name'], 'ops_parties_name_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'name'], 'ops_parties_search_index');
        });

        Schema::create('operations_categories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('name', 120);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $this->workspaceForeign($table, 'ops_categories_workspace_fk');
            $this->entityUnique($table, 'ops_categories_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'name'], 'ops_categories_name_unique');
        });

        Schema::create('operations_products', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('sku', 80);
            $table->string('name', 180);
            $table->string('type', 20);
            $table->string('unit', 32);
            $table->boolean('track_inventory')->default(true);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $this->workspaceForeign($table, 'ops_products_workspace_fk');
            $this->entityUnique($table, 'ops_products_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'sku'], 'ops_products_sku_unique');
            $table->foreign(['tenant_id', 'workspace_id', 'category_id'], 'ops_products_category_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_categories')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'status', 'name'], 'ops_products_search_index');
        });

        Schema::create('operations_warehouses', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $this->workspaceForeign($table, 'ops_warehouses_workspace_fk');
            $this->entityUnique($table, 'ops_warehouses_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'code'], 'ops_warehouses_code_unique');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'ops_warehouses_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'status'], 'ops_warehouses_status_index');
        });

        Schema::create('operations_stock_balances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 20, 4)->default(0);
            $table->timestamps();
            $this->workspaceForeign($table, 'ops_balances_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'ops_balances_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_balances_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'warehouse_id', 'product_id'], 'ops_balances_item_unique');
        });

        Schema::create('operations_inventory_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->string('type', 30);
            $table->decimal('quantity', 20, 4);
            $table->string('reference_type', 40)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('idempotency_key', 100);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $this->workspaceForeign($table, 'ops_movements_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'ops_movements_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_movements_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_movements_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'product_id', 'created_at'], 'ops_movements_history_index');
        });

        foreach (['purchase', 'sale'] as $kind) {
            $tableName = $kind === 'purchase' ? 'operations_purchase_orders' : 'operations_sales_orders';
            $itemTable = $kind === 'purchase' ? 'operations_purchase_order_items' : 'operations_sales_order_items';
            Schema::create($tableName, function (Blueprint $table) use ($kind): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('party_id')->nullable();
                $table->unsignedBigInteger('warehouse_id');
                $table->string('number', 64);
                $table->string('status', 20)->default('draft');
                $table->decimal('total_amount', 20, 4)->default(0);
                $table->char('currency', 3);
                $table->unsignedBigInteger('created_by');
                $table->timestamp('posted_at')->nullable();
                $table->timestamps();
                $this->workspaceForeign($table, 'ops_'.($kind === 'purchase' ? 'purchases' : 'sales').'_workspace_fk');
                $table->foreign(['tenant_id', 'workspace_id', 'party_id'], 'ops_'.($kind === 'purchase' ? 'purchases' : 'sales').'_party_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'ops_'.($kind === 'purchase' ? 'purchases' : 'sales').'_warehouse_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
                $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
                $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_'.($kind === 'purchase' ? 'purchases' : 'sales').'_scope_id_unique');
                $table->unique(['tenant_id', 'workspace_id', 'number'], 'ops_'.($kind === 'purchase' ? 'purchases' : 'sales').'_number_unique');
                $table->index(['tenant_id', 'workspace_id', 'status', 'created_at'], 'ops_'.($kind === 'purchase' ? 'purchases' : 'sales').'_list_index');
            });
            Schema::create($itemTable, function (Blueprint $table) use ($kind, $tableName): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger($kind.'_order_id');
                $table->unsignedBigInteger('product_id');
                $table->decimal('quantity', 20, 4);
                $table->decimal('unit_price', 20, 4);
                $table->decimal('returned_quantity', 20, 4)->default(0);
                $table->timestamps();
                $this->workspaceForeign($table, 'ops_'.($kind === 'purchase' ? 'purchase_items' : 'sale_items').'_workspace_fk');
                $table->foreign(['tenant_id', 'workspace_id', $kind.'_order_id'], 'ops_'.($kind === 'purchase' ? 'purchase_items' : 'sale_items').'_order_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])->on($tableName)->cascadeOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_'.($kind === 'purchase' ? 'purchase_items' : 'sale_items').'_product_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            });
        }

        Schema::create('operations_cash_shifts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('opened_by');
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->decimal('opening_amount', 20, 4);
            $table->decimal('closing_amount', 20, 4)->nullable();
            $table->string('status', 20)->default('open');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'ops_shifts_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'ops_shifts_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'ops_shifts_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign('opened_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('closed_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_shifts_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'status'], 'ops_shifts_status_index');
        });

        Schema::create('operations_cash_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('shift_id');
            $table->unsignedBigInteger('ledger_entry_id')->nullable();
            $table->string('direction', 10);
            $table->decimal('amount', 20, 4);
            $table->string('reason', 180)->nullable();
            $table->string('idempotency_key', 100);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $this->workspaceForeign($table, 'ops_cash_movements_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'shift_id'], 'ops_cash_movements_shift_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_cash_shifts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'ops_cash_movements_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_cash_movements_idempotency_unique');
        });
    }

    public function down(): void
    {
        foreach ([
            'operations_cash_movements', 'operations_cash_shifts',
            'operations_sales_order_items', 'operations_sales_orders',
            'operations_purchase_order_items', 'operations_purchase_orders',
            'operations_inventory_movements', 'operations_stock_balances',
            'operations_warehouses', 'operations_products',
            'operations_categories', 'operations_parties',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
