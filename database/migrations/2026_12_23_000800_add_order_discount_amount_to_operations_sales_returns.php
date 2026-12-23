<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('operations_sales_returns', 'order_discount_amount')) {
            Schema::table('operations_sales_returns', function (Blueprint $table): void {
                $table->decimal('order_discount_amount', 20, 4)
                    ->default('0.0000')
                    ->after('reason');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('operations_sales_returns', 'order_discount_amount')
            && DB::table('operations_sales_returns')
                ->where('order_discount_amount', '>', '0')
                ->exists()) {
            throw new RuntimeException(
                'Allocated order-level discounts are part of immutable return evidence; retain or migrate them before rollback.',
            );
        }

        if (Schema::hasColumn('operations_sales_returns', 'order_discount_amount')) {
            Schema::table('operations_sales_returns', function (Blueprint $table): void {
                $table->dropColumn('order_discount_amount');
            });
        }
    }
};
