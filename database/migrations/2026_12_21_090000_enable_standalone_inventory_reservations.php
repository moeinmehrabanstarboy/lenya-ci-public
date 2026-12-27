<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SALE_FOREIGN_KEY = 'ops_stock_reservations_sale_fk';

    private const MANUAL_SCOPE_INDEX = 'ops_stock_reservations_manual_scope_index';

    private function hasSaleForeignKey(): bool
    {
        return collect(Schema::getForeignKeys('operations_stock_reservations'))
            ->contains(fn (array $foreignKey): bool => ($foreignKey['name'] ?? null) === self::SALE_FOREIGN_KEY);
    }

    public function up(): void
    {
        // MySQL DDL is not transactional. Make each step safe to retry when a
        // previous attempt persisted only part of this migration.
        if ($this->hasSaleForeignKey()) {
            Schema::table('operations_stock_reservations', function (Blueprint $table): void {
                $table->dropForeign(self::SALE_FOREIGN_KEY);
            });
        }

        // Re-applying NULLABLE is harmless and repairs the state where MySQL
        // committed the column alteration before a later DDL statement failed.
        Schema::table('operations_stock_reservations', function (Blueprint $table): void {
            $table->unsignedBigInteger('sale_order_id')->nullable()->change();
        });

        $addReference = ! Schema::hasColumn('operations_stock_reservations', 'reference');
        $addReason = ! Schema::hasColumn('operations_stock_reservations', 'reason');

        if ($addReference || $addReason) {
            Schema::table('operations_stock_reservations', function (Blueprint $table) use (
                $addReference,
                $addReason,
            ): void {
                if ($addReference) {
                    $table->string('reference', 100)->nullable()->after('sale_order_id');
                }

                if ($addReason) {
                    $table->string('reason', 255)->nullable()->after('reference');
                }
            });
        }

        if (! $this->hasSaleForeignKey()) {
            Schema::table('operations_stock_reservations', function (Blueprint $table): void {
                $table->foreign(['tenant_id', 'workspace_id', 'sale_order_id'], self::SALE_FOREIGN_KEY)
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_sales_orders')
                    ->restrictOnDelete();
            });
        }

        if (! Schema::hasIndex('operations_stock_reservations', self::MANUAL_SCOPE_INDEX)) {
            Schema::table('operations_stock_reservations', function (Blueprint $table): void {
                $table->index(
                    ['tenant_id', 'workspace_id', 'sale_order_id', 'status', 'warehouse_id'],
                    self::MANUAL_SCOPE_INDEX,
                );
            });
        }
    }

    public function down(): void
    {
        if (DB::table('operations_stock_reservations')->whereNull('sale_order_id')->exists()) {
            throw new RuntimeException('Standalone inventory reservations must be released or removed through the application before this migration can be rolled back.');
        }

        // Keep rollback retry-safe as well: a failed MySQL rollback may have
        // already removed the index, FK, or one of the nullable columns.
        if (Schema::hasIndex('operations_stock_reservations', self::MANUAL_SCOPE_INDEX)) {
            Schema::table('operations_stock_reservations', function (Blueprint $table): void {
                $table->dropIndex(self::MANUAL_SCOPE_INDEX);
            });
        }

        if ($this->hasSaleForeignKey()) {
            Schema::table('operations_stock_reservations', function (Blueprint $table): void {
                $table->dropForeign(self::SALE_FOREIGN_KEY);
            });
        }

        $dropReference = Schema::hasColumn('operations_stock_reservations', 'reference');
        $dropReason = Schema::hasColumn('operations_stock_reservations', 'reason');

        if ($dropReference || $dropReason) {
            Schema::table('operations_stock_reservations', function (Blueprint $table) use (
                $dropReference,
                $dropReason,
            ): void {
                $columns = [];

                if ($dropReference) {
                    $columns[] = 'reference';
                }

                if ($dropReason) {
                    $columns[] = 'reason';
                }

                $table->dropColumn($columns);
            });
        }

        Schema::table('operations_stock_reservations', function (Blueprint $table): void {
            $table->unsignedBigInteger('sale_order_id')->nullable(false)->change();
        });

        if (! $this->hasSaleForeignKey()) {
            Schema::table('operations_stock_reservations', function (Blueprint $table): void {
                $table->foreign(['tenant_id', 'workspace_id', 'sale_order_id'], self::SALE_FOREIGN_KEY)
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('operations_sales_orders')
                    ->restrictOnDelete();
            });
        }
    }
};
