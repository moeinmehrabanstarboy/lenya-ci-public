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

    private function scopedId(Blueprint $table, string $name): void
    {
        $table->unique(['tenant_id', 'workspace_id', 'id'], $name);
    }

    public function up(): void
    {
        Schema::create('manufacturing_work_centers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('code', 64);
            $table->string('name', 160);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_work_centers_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'mfg_work_centers_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $this->scopedId($table, 'mfg_work_centers_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'code'], 'mfg_work_centers_code_unique');
            $table->index(['tenant_id', 'workspace_id', 'status'], 'mfg_work_centers_status_index');
        });

        Schema::create('manufacturing_work_stations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('work_center_id');
            $table->string('code', 64);
            $table->string('name', 160);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_work_stations_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'work_center_id'], 'mfg_work_stations_center_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_work_centers')->restrictOnDelete();
            $this->scopedId($table, 'mfg_work_stations_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'work_center_id', 'code'], 'mfg_work_stations_code_unique');
        });

        Schema::create('manufacturing_boms', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('version');
            $table->string('status', 20)->default('draft');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->decimal('output_quantity', 20, 4)->default(1);
            $table->decimal('yield_percent', 7, 4)->default(100);
            $table->decimal('allowed_scrap_percent', 7, 4)->default(0);
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_boms_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'mfg_boms_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('approved_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'mfg_boms_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'product_id', 'version'], 'mfg_boms_product_version_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_boms_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'product_id', 'status'], 'mfg_boms_product_status_index');
            $table->index(['tenant_id', 'workspace_id', 'valid_from', 'valid_until'], 'mfg_boms_validity_index');
        });

        Schema::create('manufacturing_bom_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('bom_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->unsignedInteger('line_number');
            $table->decimal('quantity', 20, 4);
            $table->decimal('scrap_percent', 7, 4)->default(0);
            $table->string('supply_mode', 16)->default('stock');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_bom_items_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'bom_id'], 'mfg_bom_items_bom_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_boms')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'mfg_bom_items_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'unit_id'], 'mfg_bom_items_unit_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_units')->restrictOnDelete();
            $this->scopedId($table, 'mfg_bom_items_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'bom_id', 'line_number'], 'mfg_bom_items_line_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_bom_items_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'product_id'], 'mfg_bom_items_product_index');
        });

        Schema::create('manufacturing_bom_item_alternatives', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('bom_item_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity_factor', 20, 4)->default(1);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_bom_alternatives_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'bom_item_id'], 'mfg_bom_alternatives_item_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_bom_items')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'mfg_bom_alternatives_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $this->scopedId($table, 'mfg_bom_alternatives_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'bom_item_id', 'product_id'], 'mfg_bom_alternatives_unique');
        });

        Schema::create('manufacturing_bom_operations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('bom_id');
            $table->unsignedBigInteger('work_center_id');
            $table->unsignedBigInteger('work_station_id')->nullable();
            $table->unsignedInteger('sequence');
            $table->string('name', 160);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->decimal('standard_minutes', 12, 4)->default(0);
            $table->decimal('labor_rate', 20, 4)->default(0);
            $table->decimal('overhead_rate', 20, 4)->default(0);
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_bom_ops_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'bom_id'], 'mfg_bom_ops_bom_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_boms')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'work_center_id'], 'mfg_bom_ops_center_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_work_centers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'work_station_id'], 'mfg_bom_ops_station_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_work_stations')->restrictOnDelete();
            $this->scopedId($table, 'mfg_bom_ops_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'bom_id', 'sequence'], 'mfg_bom_ops_sequence_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_bom_ops_idem_unique');
        });

        Schema::create('manufacturing_production_orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('bom_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('work_center_id')->nullable();
            $table->string('order_number', 64);
            $table->decimal('planned_quantity', 20, 4);
            $table->decimal('allowed_scrap_percent', 7, 4)->default(0);
            $table->decimal('produced_quantity', 20, 4)->default(0);
            $table->string('status', 20)->default('planned');
            $table->date('planned_start_on')->nullable();
            $table->date('planned_finish_on')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->string('notes', 500)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_orders_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'mfg_orders_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'mfg_orders_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'bom_id'], 'mfg_orders_bom_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_boms')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'mfg_orders_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'work_center_id'], 'mfg_orders_center_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_work_centers')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'mfg_orders_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'order_number'], 'mfg_orders_number_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_orders_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'planned_start_on'], 'mfg_orders_schedule_index');
        });

        Schema::create('manufacturing_production_order_materials', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('production_order_id');
            $table->unsignedBigInteger('bom_item_id')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedSmallInteger('bom_level')->default(1);
            $table->decimal('required_quantity', 20, 4);
            $table->decimal('allowed_scrap_quantity', 20, 4)->default(0);
            $table->decimal('reserved_quantity', 20, 4)->default(0);
            $table->decimal('consumed_quantity', 20, 4)->default(0);
            $table->decimal('scrap_quantity', 20, 4)->default(0);
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_order_materials_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'production_order_id'], 'mfg_order_materials_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_production_orders')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'bom_item_id'], 'mfg_order_materials_bom_item_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_bom_items')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'mfg_order_materials_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'mfg_order_materials_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $this->scopedId($table, 'mfg_order_materials_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'production_order_id', 'product_id'], 'mfg_order_materials_order_product_index');
        });

        Schema::create('manufacturing_production_order_operations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('production_order_id');
            $table->unsignedBigInteger('bom_operation_id')->nullable();
            $table->unsignedBigInteger('work_center_id');
            $table->unsignedBigInteger('work_station_id')->nullable();
            $table->unsignedInteger('sequence');
            $table->string('name', 160);
            $table->string('status', 20)->default('planned');
            $table->decimal('planned_minutes', 12, 4)->default(0);
            $table->decimal('actual_minutes', 12, 4)->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_order_ops_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'production_order_id'], 'mfg_order_ops_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_production_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'bom_operation_id'], 'mfg_order_ops_bom_op_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_bom_operations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'work_center_id'], 'mfg_order_ops_center_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_work_centers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'work_station_id'], 'mfg_order_ops_station_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_work_stations')->restrictOnDelete();
            $this->scopedId($table, 'mfg_order_ops_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'production_order_id', 'sequence'], 'mfg_order_ops_sequence_unique');
        });

        Schema::create('manufacturing_operation_time_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('operation_id');
            $table->unsignedBigInteger('operator_user_id');
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->decimal('minutes', 12, 4)->default(0);
            $table->string('note', 255)->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_time_logs_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'operation_id'], 'mfg_time_logs_operation_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_production_order_operations')->restrictOnDelete();
            $table->foreign('operator_user_id')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'mfg_time_logs_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_time_logs_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'operation_id', 'started_at'], 'mfg_time_logs_operation_time_index');
        });

        Schema::create('manufacturing_material_reservations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('production_order_id');
            $table->unsignedBigInteger('order_material_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->decimal('quantity', 20, 4);
            $table->string('status', 20)->default('reserved');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('released_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_reservations_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'production_order_id'], 'mfg_reservations_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_production_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'order_material_id'], 'mfg_reservations_material_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_production_order_materials')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'mfg_reservations_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'mfg_reservations_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'mfg_reservations_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_reservations_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'production_order_id', 'status'], 'mfg_reservations_order_status_index');
        });

        Schema::create('manufacturing_material_issues', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('production_order_id');
            $table->unsignedBigInteger('order_material_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->decimal('quantity', 20, 4);
            $table->unsignedBigInteger('inventory_movement_id');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_issues_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'production_order_id'], 'mfg_issues_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_production_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'order_material_id'], 'mfg_issues_material_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_production_order_materials')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'mfg_issues_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'mfg_issues_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'mfg_issues_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_issues_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'production_order_id'], 'mfg_issues_order_index');
        });

        Schema::create('manufacturing_production_outputs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('production_order_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->decimal('quantity', 20, 4);
            $table->decimal('scrap_quantity', 20, 4)->default(0);
            $table->unsignedBigInteger('inventory_movement_id');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_outputs_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'production_order_id'], 'mfg_outputs_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_production_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'mfg_outputs_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'warehouse_id'], 'mfg_outputs_warehouse_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'mfg_outputs_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_outputs_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'production_order_id'], 'mfg_outputs_order_index');
        });

        Schema::create('manufacturing_order_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('production_order_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('event_key', 40);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->json('metadata')->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_order_events_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'production_order_id'], 'mfg_order_events_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_production_orders')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_order_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'production_order_id', 'occurred_at'], 'mfg_order_events_timeline_index');
        });

        Schema::create('manufacturing_costing_policies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('inventory_valuation_method', 24)->default('unselected');
            $table->timestamp('selected_at')->nullable();
            $table->unsignedBigInteger('selected_by')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_cost_policies_workspace_fk');
            $table->unique(['tenant_id', 'workspace_id'], 'mfg_cost_policies_workspace_unique');
            $table->foreign('selected_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('manufacturing_production_cost_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('production_order_id');
            $table->unsignedBigInteger('ledger_entry_id');
            $table->string('cost_type', 20);
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 100);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $this->workspaceForeign($table, 'mfg_cost_entries_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'production_order_id'], 'mfg_cost_entries_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_production_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'mfg_cost_entries_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_cost_entries_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'production_order_id', 'cost_type'], 'mfg_cost_entries_order_type_index');
        });

        Schema::create('project_accounting_projects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('client_party_id')->nullable();
            $table->unsignedBigInteger('contractor_party_id')->nullable();
            $table->unsignedBigInteger('cost_center_id')->nullable();
            $table->string('code', 64);
            $table->string('title', 180);
            $table->string('location', 255)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->decimal('budget_amount', 20, 4)->default(0);
            $table->char('currency', 3);
            $table->string('status', 20)->default('active');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $this->workspaceForeign($table, 'proj_projects_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'proj_projects_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'client_party_id'], 'proj_projects_client_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'contractor_party_id'], 'proj_projects_contractor_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'cost_center_id'], 'proj_projects_cost_center_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('cost_centers')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'proj_projects_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'code'], 'proj_projects_code_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'proj_projects_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'ends_on'], 'proj_projects_status_end_index');
        });

        Schema::create('project_accounting_contracts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('counterparty_party_id')->nullable();
            $table->string('contract_number', 80);
            $table->string('contract_type', 24)->default('main');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $this->workspaceForeign($table, 'proj_contracts_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'project_id'], 'proj_contracts_project_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_projects')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'counterparty_party_id'], 'proj_contracts_party_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'proj_contracts_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'contract_number'], 'proj_contracts_number_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'proj_contracts_idem_unique');
        });

        Schema::create('project_accounting_contract_revisions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('contract_id');
            $table->unsignedInteger('revision_number');
            $table->decimal('contract_amount', 20, 4);
            $table->char('currency', 3);
            $table->decimal('advance_percent', 7, 4)->default(0);
            $table->decimal('retention_percent', 7, 4)->default(0);
            $table->decimal('guarantee_amount', 20, 4)->default(0);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->text('terms')->nullable();
            $table->string('change_summary', 500)->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'proj_contract_revs_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'contract_id'], 'proj_contract_revs_contract_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_contracts')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('approved_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'proj_contract_revs_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'contract_id', 'revision_number'], 'proj_contract_revs_number_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'proj_contract_revs_idem_unique');
        });

        Schema::create('project_accounting_contract_milestones', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('contract_revision_id');
            $table->unsignedInteger('sequence');
            $table->string('title', 180);
            $table->decimal('amount', 20, 4);
            $table->date('planned_on')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'proj_contract_miles_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'contract_revision_id'], 'proj_contract_miles_revision_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_contract_revisions')->restrictOnDelete();
            $this->scopedId($table, 'proj_contract_miles_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'contract_revision_id', 'sequence'], 'proj_contract_miles_sequence_unique');
        });

        Schema::create('project_accounting_stages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('parent_stage_id')->nullable();
            $table->string('code', 64);
            $table->string('title', 180);
            $table->decimal('weight_percent', 7, 4)->default(0);
            $table->decimal('budget_amount', 20, 4)->default(0);
            $table->date('planned_start_on')->nullable();
            $table->date('planned_finish_on')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->timestamps();
            $this->workspaceForeign($table, 'proj_stages_workspace_fk');
            // MySQL requires the referenced composite key to exist before creating a self-referencing FK.
            $this->scopedId($table, 'proj_stages_scope_id_unique');
            $table->foreign(['tenant_id', 'workspace_id', 'project_id'], 'proj_stages_project_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_projects')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'parent_stage_id'], 'proj_stages_parent_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_stages')->restrictOnDelete();
            $table->foreign('approved_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'project_id', 'code'], 'proj_stages_code_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'proj_stages_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'project_id', 'parent_stage_id', 'sort_order'], 'proj_stages_tree_index');
        });

        Schema::create('project_accounting_progress_reports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('project_id');
            $table->string('report_number', 64);
            $table->date('period_start');
            $table->date('period_end');
            $table->text('summary')->nullable();
            $table->string('status', 20)->default('submitted');
            $table->decimal('weighted_physical_progress', 7, 4)->nullable();
            $table->decimal('weighted_financial_progress', 7, 4)->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('submitted_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->unsignedBigInteger('rejected_by')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->string('rejection_reason', 1000)->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'proj_progress_reports_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'project_id'], 'proj_progress_reports_project_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_projects')->restrictOnDelete();
            $table->foreign('submitted_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('approved_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('rejected_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'proj_progress_reports_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'report_number'], 'proj_progress_reports_number_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'proj_progress_reports_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'project_id', 'status', 'period_end'], 'proj_progress_reports_project_status_index');
        });

        Schema::create('project_accounting_progress_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('progress_report_id');
            $table->unsignedBigInteger('stage_id');
            $table->decimal('physical_progress_percent', 7, 4);
            $table->decimal('financial_progress_percent', 7, 4)->default(0);
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'proj_progress_items_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'progress_report_id'], 'proj_progress_items_report_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_progress_reports')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'stage_id'], 'proj_progress_items_stage_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_stages')->restrictOnDelete();
            $this->scopedId($table, 'proj_progress_items_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'progress_report_id', 'stage_id'], 'proj_progress_items_stage_unique');
        });

        Schema::create('project_accounting_daily_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('stage_id')->nullable();
            $table->date('log_date');
            $table->text('work_description');
            $table->text('issues')->nullable();
            $table->string('weather', 100)->nullable();
            $table->unsignedInteger('workforce_count')->default(0);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $this->workspaceForeign($table, 'proj_daily_logs_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'project_id'], 'proj_daily_logs_project_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_projects')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'stage_id'], 'proj_daily_logs_stage_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_stages')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'proj_daily_logs_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'proj_daily_logs_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'project_id', 'log_date'], 'proj_daily_logs_project_date_index');
        });

        Schema::create('project_accounting_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('progress_report_id')->nullable();
            $table->string('disk', 32);
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->unsignedBigInteger('uploaded_by');
            $table->timestamps();
            $this->workspaceForeign($table, 'proj_documents_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'project_id'], 'proj_documents_project_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_projects')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'progress_report_id'], 'proj_documents_report_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_progress_reports')->restrictOnDelete();
            $table->foreign('uploaded_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'proj_documents_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'project_id', 'created_at'], 'proj_documents_project_date_index');
        });

        Schema::create('project_accounting_valuations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('contract_revision_id');
            $table->unsignedBigInteger('correction_of_id')->nullable();
            $table->unsignedBigInteger('cancelled_correction_of_id')->nullable();
            $table->string('valuation_number', 64);
            $table->string('valuation_type', 20)->default('interim');
            $table->date('period_start');
            $table->date('period_end');
            $table->char('currency', 3);
            $table->decimal('gross_amount', 20, 4);
            $table->decimal('advance_recovery', 20, 4)->default(0);
            $table->decimal('retention_amount', 20, 4)->default(0);
            $table->decimal('deductions_amount', 20, 4)->default(0);
            $table->decimal('net_amount', 20, 4);
            $table->string('status', 20)->default('draft');
            $table->decimal('received_amount', 20, 4)->default(0);
            $table->date('due_on')->nullable();
            $table->unsignedBigInteger('journal_entry_id')->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'proj_valuations_workspace_fk');
            // MySQL needs the tenant/workspace scoped key before the self-referencing correction FK; keep this before every valuation FK.
            $this->scopedId($table, 'proj_valuations_scope_id_unique');
            $table->foreign(['tenant_id', 'workspace_id', 'project_id'], 'proj_valuations_project_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_projects')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'contract_id'], 'proj_valuations_contract_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_contracts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'contract_revision_id'], 'proj_valuations_revision_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_contract_revisions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'journal_entry_id'], 'proj_valuations_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'correction_of_id'], 'proj_valuations_correction_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_valuations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'cancelled_correction_of_id'], 'proj_valuations_cancelled_correction_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_valuations')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'journal_entry_id'], 'proj_valuations_ledger_unique');
            $table->unique(['tenant_id', 'workspace_id', 'correction_of_id'], 'proj_valuations_correction_unique');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('approved_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'valuation_number'], 'proj_valuations_number_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'proj_valuations_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'project_id', 'status', 'period_end'], 'proj_valuations_project_status_index');
        });

        Schema::create('project_accounting_valuation_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('valuation_id');
            $table->unsignedBigInteger('stage_id')->nullable();
            $table->string('description', 255);
            $table->decimal('quantity', 20, 4)->default(1);
            $table->decimal('unit_rate', 20, 4)->default(0);
            $table->decimal('amount', 20, 4);
            $table->timestamps();
            $this->workspaceForeign($table, 'proj_valuation_items_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'valuation_id'], 'proj_valuation_items_valuation_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_valuations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'stage_id'], 'proj_valuation_items_stage_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_stages')->restrictOnDelete();
            $this->scopedId($table, 'proj_valuation_items_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'valuation_id'], 'proj_valuation_items_parent_index');
        });

        Schema::create('project_accounting_valuation_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('valuation_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('ledger_entry_id');
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('received_by');
            $table->timestamp('received_at');
            $table->timestamps();
            $this->workspaceForeign($table, 'proj_valuation_payments_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'valuation_id'], 'proj_valuation_payments_valuation_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_valuations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'proj_valuation_payments_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'proj_valuation_payments_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('received_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'proj_valuation_payments_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'proj_valuation_payments_idem_unique');
            $table->unique(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'proj_valuation_payments_ledger_unique');
            $table->index(['tenant_id', 'workspace_id', 'valuation_id', 'received_at'], 'proj_valuation_payments_date_index');
        });

        Schema::create('project_accounting_ledger_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('ledger_entry_id');
            $table->unsignedBigInteger('reverses_allocation_id')->nullable();
            $table->string('allocation_type', 12);
            $table->decimal('allocated_amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $this->workspaceForeign($table, 'proj_ledger_allocations_workspace_fk');
            // MySQL requires the scoped composite key before a self-referencing reversal FK.
            $this->scopedId($table, 'proj_ledger_allocations_scope_id_unique');
            $table->foreign(['tenant_id', 'workspace_id', 'project_id'], 'proj_ledger_allocations_project_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_projects')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'proj_ledger_allocations_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'reverses_allocation_id'], 'proj_ledger_allocations_reversal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_ledger_allocations')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'proj_ledger_allocations_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'project_id', 'allocation_type'], 'proj_ledger_allocations_project_type_index');
        });

        Schema::create('project_accounting_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('event_key', 40);
            $table->json('metadata')->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();
            $this->workspaceForeign($table, 'proj_events_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'project_id'], 'proj_events_project_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_projects')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'proj_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'project_id', 'occurred_at'], 'proj_events_timeline_index');
        });
    }

    public function down(): void
    {
        foreach ([
            'project_accounting_events',
            'project_accounting_ledger_allocations',
            'project_accounting_valuation_payments',
            'project_accounting_valuation_items',
            'project_accounting_valuations',
            'project_accounting_documents',
            'project_accounting_daily_logs',
            'project_accounting_progress_items',
            'project_accounting_progress_reports',
            'project_accounting_stages',
            'project_accounting_contract_milestones',
            'project_accounting_contract_revisions',
            'project_accounting_contracts',
            'project_accounting_projects',
            'manufacturing_production_cost_entries',
            'manufacturing_costing_policies',
            'manufacturing_order_events',
            'manufacturing_operation_time_logs',
            'manufacturing_production_order_operations',
            'manufacturing_production_outputs',
            'manufacturing_material_issues',
            'manufacturing_material_reservations',
            'manufacturing_production_order_materials',
            'manufacturing_production_orders',
            'manufacturing_bom_operations',
            'manufacturing_bom_item_alternatives',
            'manufacturing_bom_items',
            'manufacturing_boms',
            'manufacturing_work_stations',
            'manufacturing_work_centers',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
