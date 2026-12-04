<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INSERT_MYSQL = 'ops_receipt_items_snapshot_bi';

    private const UPDATE_MYSQL = 'ops_receipt_items_snapshot_bu';

    private const INSERT_SQLITE = 'ops_receipt_items_snapshot_ai';

    private const UPDATE_SQLITE = 'ops_receipt_items_snapshot_bu';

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
                    $source = DB::table('operations_purchase_receipts as receipts')
                        ->join('operations_purchase_order_items as order_items', function ($join) use ($receiptItem): void {
                            $join->on('order_items.tenant_id', '=', 'receipts.tenant_id')
                                ->on('order_items.workspace_id', '=', 'receipts.workspace_id')
                                ->on('order_items.purchase_order_id', '=', 'receipts.purchase_order_id')
                                ->where('order_items.id', '=', $receiptItem->purchase_order_item_id);
                        })
                        ->join('operations_purchase_orders as orders', function ($join): void {
                            $join->on('orders.id', '=', 'receipts.purchase_order_id')
                                ->on('orders.tenant_id', '=', 'receipts.tenant_id')
                                ->on('orders.workspace_id', '=', 'receipts.workspace_id');
                        })
                        ->where('receipts.id', $receiptItem->receipt_id)
                        ->where('receipts.tenant_id', $receiptItem->tenant_id)
                        ->where('receipts.workspace_id', $receiptItem->workspace_id)
                        ->first(['order_items.unit_price', 'orders.currency']);

                    if (! $source || ! is_string($source->currency)
                        || preg_match('/^[A-Z]{3}$/', $source->currency) !== 1) {
                        continue;
                    }

                    DB::table('operations_purchase_receipt_items')
                        ->where('id', $receiptItem->id)
                        ->where('tenant_id', $receiptItem->tenant_id)
                        ->where('workspace_id', $receiptItem->workspace_id)
                        ->update([
                            'unit_cost_snapshot' => $source->unit_price,
                            'currency' => $source->currency,
                        ]);
                }
            });

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_receipt_items_snapshot_bi
BEFORE INSERT ON operations_purchase_receipt_items
FOR EACH ROW
BEGIN
    DECLARE snapshot_cost DECIMAL(20,4) DEFAULT NULL;
    DECLARE snapshot_currency CHAR(3) DEFAULT NULL;

    SELECT order_items.unit_price, orders.currency
    INTO snapshot_cost, snapshot_currency
    FROM operations_purchase_receipts AS receipts
    INNER JOIN operations_purchase_order_items AS order_items
        ON order_items.tenant_id = receipts.tenant_id
       AND order_items.workspace_id = receipts.workspace_id
       AND order_items.purchase_order_id = receipts.purchase_order_id
    INNER JOIN operations_purchase_orders AS orders
        ON orders.id = receipts.purchase_order_id
       AND orders.tenant_id = receipts.tenant_id
       AND orders.workspace_id = receipts.workspace_id
    WHERE receipts.id = NEW.receipt_id
      AND receipts.tenant_id = NEW.tenant_id
      AND receipts.workspace_id = NEW.workspace_id
      AND order_items.id = NEW.purchase_order_item_id
    LIMIT 1;

    IF snapshot_cost IS NULL OR snapshot_currency IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Purchase receipt item must belong to its receipt purchase order';
    END IF;

    SET NEW.unit_cost_snapshot = snapshot_cost;
    SET NEW.currency = snapshot_currency;
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_receipt_items_snapshot_bu
BEFORE UPDATE ON operations_purchase_receipt_items
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Purchase receipt items are immutable';
END
SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_receipt_items_snapshot_ai
AFTER INSERT ON operations_purchase_receipt_items
FOR EACH ROW
BEGIN
    SELECT CASE WHEN NOT EXISTS (
        SELECT 1
        FROM operations_purchase_receipts AS receipts
        INNER JOIN operations_purchase_order_items AS order_items
            ON order_items.tenant_id = receipts.tenant_id
           AND order_items.workspace_id = receipts.workspace_id
           AND order_items.purchase_order_id = receipts.purchase_order_id
        WHERE receipts.id = NEW.receipt_id
          AND receipts.tenant_id = NEW.tenant_id
          AND receipts.workspace_id = NEW.workspace_id
          AND order_items.id = NEW.purchase_order_item_id
    ) THEN RAISE(ABORT, 'Purchase receipt item must belong to its receipt purchase order') END;

    UPDATE operations_purchase_receipt_items
    SET unit_cost_snapshot = (
            SELECT order_items.unit_price
            FROM operations_purchase_receipts AS receipts
            INNER JOIN operations_purchase_order_items AS order_items
                ON order_items.tenant_id = receipts.tenant_id
               AND order_items.workspace_id = receipts.workspace_id
               AND order_items.purchase_order_id = receipts.purchase_order_id
            WHERE receipts.id = NEW.receipt_id
              AND receipts.tenant_id = NEW.tenant_id
              AND receipts.workspace_id = NEW.workspace_id
              AND order_items.id = NEW.purchase_order_item_id
        ),
        currency = (
            SELECT orders.currency
            FROM operations_purchase_receipts AS receipts
            INNER JOIN operations_purchase_order_items AS order_items
                ON order_items.tenant_id = receipts.tenant_id
               AND order_items.workspace_id = receipts.workspace_id
               AND order_items.purchase_order_id = receipts.purchase_order_id
            INNER JOIN operations_purchase_orders AS orders
                ON orders.id = receipts.purchase_order_id
               AND orders.tenant_id = receipts.tenant_id
               AND orders.workspace_id = receipts.workspace_id
            WHERE receipts.id = NEW.receipt_id
              AND receipts.tenant_id = NEW.tenant_id
              AND receipts.workspace_id = NEW.workspace_id
              AND order_items.id = NEW.purchase_order_item_id
        )
    WHERE id = NEW.id;
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_receipt_items_snapshot_bu
BEFORE UPDATE ON operations_purchase_receipt_items
FOR EACH ROW
WHEN NOT (
    OLD.unit_cost_snapshot IS NULL
    AND OLD.currency IS NULL
    AND NEW.id = OLD.id
    AND NEW.tenant_id = OLD.tenant_id
    AND NEW.workspace_id = OLD.workspace_id
    AND NEW.receipt_id = OLD.receipt_id
    AND NEW.purchase_order_item_id = OLD.purchase_order_item_id
    AND NEW.quantity = OLD.quantity
    AND NEW.created_at = OLD.created_at
    AND NEW.updated_at = OLD.updated_at
    AND NEW.unit_cost_snapshot = (
        SELECT order_items.unit_price
        FROM operations_purchase_receipts AS receipts
        INNER JOIN operations_purchase_order_items AS order_items
            ON order_items.tenant_id = receipts.tenant_id
           AND order_items.workspace_id = receipts.workspace_id
           AND order_items.purchase_order_id = receipts.purchase_order_id
        WHERE receipts.id = OLD.receipt_id
          AND receipts.tenant_id = OLD.tenant_id
          AND receipts.workspace_id = OLD.workspace_id
          AND order_items.id = OLD.purchase_order_item_id
    )
    AND NEW.currency = (
        SELECT orders.currency
        FROM operations_purchase_receipts AS receipts
        INNER JOIN operations_purchase_order_items AS order_items
            ON order_items.tenant_id = receipts.tenant_id
           AND order_items.workspace_id = receipts.workspace_id
           AND order_items.purchase_order_id = receipts.purchase_order_id
        INNER JOIN operations_purchase_orders AS orders
            ON orders.id = receipts.purchase_order_id
           AND orders.tenant_id = receipts.tenant_id
           AND orders.workspace_id = receipts.workspace_id
        WHERE receipts.id = OLD.receipt_id
          AND receipts.tenant_id = OLD.tenant_id
          AND receipts.workspace_id = OLD.workspace_id
          AND order_items.id = OLD.purchase_order_item_id
    )
)
BEGIN
    SELECT RAISE(ABORT, 'Purchase receipt cost snapshots are immutable');
END
SQL);
        } else {
            throw new RuntimeException('Purchase receipt cost snapshots require MySQL or SQLite trigger support.');
        }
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

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::INSERT_MYSQL);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_MYSQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::INSERT_SQLITE);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_SQLITE);
        }

        Schema::table('operations_purchase_receipt_items', function (Blueprint $table): void {
            $table->dropColumn(['unit_cost_snapshot', 'currency']);
        });
    }
};
