<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_purchase_return_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('purchase_receipt_item_id')->nullable();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'purchase_receipt_item_id'],
                'ops_purchase_return_receipt_item_fk',
            )->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_purchase_receipt_items')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('operations_purchase_return_items')
            && DB::table('operations_purchase_return_items')->whereNotNull('purchase_receipt_item_id')->exists()) {
            throw new \RuntimeException(
                'Purchase return receipt allocations are immutable reconciliation evidence; retain or export them before rollback.',
            );
        }

        $driver = DB::connection()->getDriverName();

        Schema::table('operations_purchase_return_items', function (Blueprint $table) use ($driver): void {
            if ($driver === 'sqlite') {
                // SQLite resolves foreign-key drops by constrained columns;
                // dropping by the custom constraint name is unsupported.
                $table->dropForeign(['tenant_id', 'workspace_id', 'purchase_receipt_item_id']);
            } elseif ($driver === 'mysql') {
                // MySQL must use the exact custom name registered by up().
                $table->dropForeign('ops_purchase_return_receipt_item_fk');
            } else {
                throw new \\RuntimeException('Purchase return receipt allocation rollback requires MySQL or SQLite.');
            }

            $table->dropColumn('purchase_receipt_item_id');
        });
    }
};
