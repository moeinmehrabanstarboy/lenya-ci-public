<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('operations_products')) {
            throw new RuntimeException('The operations_products table must exist before traceability settings are added.');
        }

        $addTrackingMode = ! Schema::hasColumn('operations_products', 'tracking_mode');
        $addRequiresExpiryDate = ! Schema::hasColumn('operations_products', 'requires_expiry_date');

        if (! $addTrackingMode && ! $addRequiresExpiryDate) {
            return;
        }

        Schema::table('operations_products', function (Blueprint $table) use (
            $addTrackingMode,
            $addRequiresExpiryDate,
        ): void {
            if ($addTrackingMode) {
                $table->string('tracking_mode', 12)->default('none');
            }

            if ($addRequiresExpiryDate) {
                $table->boolean('requires_expiry_date')->default(false);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('operations_products')) {
            return;
        }

        $hasTrackingMode = Schema::hasColumn('operations_products', 'tracking_mode');
        $hasRequiresExpiryDate = Schema::hasColumn('operations_products', 'requires_expiry_date');
        if (! $hasTrackingMode && ! $hasRequiresExpiryDate) {
            return;
        }

        $configuredProducts = DB::table('operations_products');
        if ($hasTrackingMode) {
            $configuredProducts->where('tracking_mode', '!=', 'none');
        }
        if ($hasRequiresExpiryDate) {
            if ($hasTrackingMode) {
                $configuredProducts->orWhere('requires_expiry_date', true);
            } else {
                $configuredProducts->where('requires_expiry_date', true);
            }
        }

        if ($configuredProducts->exists()) {
            throw new RuntimeException(
                'Traceability settings are in use and cannot be dropped while configured products exist.',
            );
        }

        Schema::table('operations_products', function (Blueprint $table) use (
            $hasTrackingMode,
            $hasRequiresExpiryDate,
        ): void {
            $columns = [];
            if ($hasTrackingMode) {
                $columns[] = 'tracking_mode';
            }
            if ($hasRequiresExpiryDate) {
                $columns[] = 'requires_expiry_date';
            }
            $table->dropColumn($columns);
        });
    }
};
