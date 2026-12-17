<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_units', function (Blueprint $table): void {
            $table->string('category', 32)->default('custom');
            $table->string('dimension', 32)->default('custom');
            $table->string('symbol', 24)->nullable();
            $table->string('ucum_code', 32)->nullable();
            $table->text('description')->nullable();
            $table->decimal('factor_to_base', 20, 4)->nullable();
            $table->boolean('is_system')->default(false);
            $table->index(['tenant_id', 'workspace_id', 'category', 'status'], 'ops_units_category_status_idx');
        });

        Schema::create('operations_product_unit_conversions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('from_unit_id');
            $table->unsignedBigInteger('to_unit_id');
            $table->string('purpose', 20)->default('all');
            $table->decimal('factor', 20, 4);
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

        foreach (['operations_purchase_order_items', 'operations_sales_order_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $prefix = $tableName === 'operations_purchase_order_items' ? 'ops_poi' : 'ops_soi';
                $table->decimal('entered_quantity', 20, 4)->nullable();
                $table->unsignedBigInteger('entered_unit_id')->nullable();
                $table->decimal('unit_conversion_factor', 20, 4)->nullable();
                $table->foreign(['tenant_id', 'workspace_id', 'entered_unit_id'], $prefix.'_entered_unit_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_units')->restrictOnDelete();
            });
        }

        Schema::table('operations_purchase_receipt_items', function (Blueprint $table): void {
            $table->decimal('entered_quantity', 20, 4)->nullable();
            $table->unsignedBigInteger('entered_unit_id')->nullable();
            $table->decimal('unit_conversion_factor', 20, 4)->nullable();
            $table->foreign(['tenant_id', 'workspace_id', 'entered_unit_id'], 'ops_receipt_entered_unit_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_units')->restrictOnDelete();
        });

        Schema::table('operations_inventory_movements', function (Blueprint $table): void {
            $table->decimal('entered_quantity', 20, 4)->nullable();
            $table->unsignedBigInteger('entered_unit_id')->nullable();
            $table->decimal('unit_conversion_factor', 20, 4)->nullable();
            $table->foreign(['tenant_id', 'workspace_id', 'entered_unit_id'], 'ops_move_entered_unit_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_units')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('operations_inventory_movements', function (Blueprint $table): void {
            $table->dropForeign('ops_move_entered_unit_fk');
            $table->dropColumn(['entered_quantity', 'entered_unit_id', 'unit_conversion_factor']);
        });

        Schema::table('operations_purchase_receipt_items', function (Blueprint $table): void {
            $table->dropForeign('ops_receipt_entered_unit_fk');
            $table->dropColumn(['entered_quantity', 'entered_unit_id', 'unit_conversion_factor']);
        });

        foreach (['operations_sales_order_items', 'operations_purchase_order_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $prefix = $tableName === 'operations_purchase_order_items' ? 'ops_poi' : 'ops_soi';
                $table->dropForeign($prefix.'_entered_unit_fk');
                $table->dropColumn(['entered_quantity', 'entered_unit_id', 'unit_conversion_factor']);
            });
        }

        Schema::dropIfExists('operations_product_unit_conversions');

        Schema::table('operations_units', function (Blueprint $table): void {
            $table->dropIndex('ops_units_category_status_idx');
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
    }
};
