<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_purchase_receipt_items', function (Blueprint $table): void {
            $table->decimal('unit_cost_snapshot', 20, 4)->nullable()->after('quantity');
            $table->char('currency', 3)->nullable()->after('unit_cost_snapshot');
        });

        DB::table('operations_purchase_receipt_items')
            ->orderBy('id')
            ->chunkById(250, function ($receiptItems): void {
                foreach ($receiptItems as $receiptItem) {
                    $orderItem = DB::table('operations_purchase_order_items')
                        ->where('tenant_id', $receiptItem->tenant_id)
                        ->where('workspace_id', $receiptItem->workspace_id)
                        ->where('id', $receiptItem->purchase_order_item_id)
                        ->first(['purchase_order_id', 'unit_price']);

                    if (! $orderItem) {
                        continue;
                    }

                    $currency = DB::table('operations_purchase_orders')
                        ->where('tenant_id', $receiptItem->tenant_id)
                        ->where('workspace_id', $receiptItem->workspace_id)
                        ->where('id', $orderItem->purchase_order_id)
                        ->value('currency');

                    if (! is_string($currency) || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                        continue;
                    }

                    DB::table('operations_purchase_receipt_items')
                        ->where('id', $receiptItem->id)
                        ->update([
                            'unit_cost_snapshot' => $orderItem->unit_price,
                            'currency' => $currency,
                        ]);
                }
            });
    }

    public function down(): void
    {
        if (DB::table('operations_purchase_receipt_items')
            ->whereNotNull('unit_cost_snapshot')
            ->orWhereNotNull('currency')
            ->exists()) {
            throw new RuntimeException(
                'Purchase receipt cost snapshots exist; export and reconcile them before rollback.',
            );
        }

        Schema::table('operations_purchase_receipt_items', function (Blueprint $table): void {
            $table->dropColumn(['unit_cost_snapshot', 'currency']);
        });
    }
};
