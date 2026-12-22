<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_sales_discount_policies', function (Blueprint $table): void {
            $table->decimal('minimum_margin_percent', 5, 2)->default(0)->after('max_discount_percent');
        });

        Schema::table('operations_sales_orders', function (Blueprint $table): void {
            $table->decimal('minimum_margin_percent', 5, 2)->default(0)->after('discount_policy_revision');
        });

        Schema::table('operations_sales_order_items', function (Blueprint $table): void {
            $table->decimal('unit_cost_snapshot', 20, 4)->nullable()->after('discount_amount');
            $table->decimal('gross_margin_percent_snapshot', 7, 4)->nullable()->after('unit_cost_snapshot');
            $table->char('margin_currency', 3)->nullable()->after('gross_margin_percent_snapshot');
        });
    }

    public function down(): void
    {
        $hasConfiguredMargin = DB::table('operations_sales_discount_policies')
            ->where('minimum_margin_percent', '>', 0)
            ->exists();
        $hasOrderSnapshots = DB::table('operations_sales_orders')
            ->where('minimum_margin_percent', '>', 0)
            ->exists();
        $hasLineSnapshots = DB::table('operations_sales_order_items')
            ->whereNotNull('unit_cost_snapshot')
            ->orWhereNotNull('gross_margin_percent_snapshot')
            ->orWhereNotNull('margin_currency')
            ->exists();

        if ($hasConfiguredMargin || $hasOrderSnapshots || $hasLineSnapshots) {
            throw new RuntimeException(
                'Sales margin policies and cost/margin snapshots are retained commercial records; migrate them before rolling back this migration.',
            );
        }

        Schema::table('operations_sales_order_items', function (Blueprint $table): void {
            $table->dropColumn([
                'unit_cost_snapshot',
                'gross_margin_percent_snapshot',
                'margin_currency',
            ]);
        });

        Schema::table('operations_sales_orders', function (Blueprint $table): void {
            $table->dropColumn('minimum_margin_percent');
        });

        Schema::table('operations_sales_discount_policies', function (Blueprint $table): void {
            $table->dropColumn('minimum_margin_percent');
        });
    }
};
