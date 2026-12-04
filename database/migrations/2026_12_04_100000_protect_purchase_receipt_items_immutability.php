<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER operations_purchase_receipt_items_immutable_before_update
BEFORE UPDATE ON operations_purchase_receipt_items
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Historical purchase receipt items are immutable.';
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER operations_purchase_receipt_items_immutable_before_delete
BEFORE DELETE ON operations_purchase_receipt_items
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Historical purchase receipt items are immutable.';
END
SQL);

            return;
        }

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER operations_purchase_receipt_items_immutable_before_update
BEFORE UPDATE ON operations_purchase_receipt_items
FOR EACH ROW
BEGIN
    SELECT RAISE(ABORT, 'Historical purchase receipt items are immutable.');
END
SQL);

            DB::unprepared(<<<'SQL'
CREATE TRIGGER operations_purchase_receipt_items_immutable_before_delete
BEFORE DELETE ON operations_purchase_receipt_items
FOR EACH ROW
BEGIN
    SELECT RAISE(ABORT, 'Historical purchase receipt items are immutable.');
END
SQL);

            return;
        }

        throw new RuntimeException('Purchase receipt immutability requires MySQL or SQLite trigger support.');
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql' || $driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS operations_purchase_receipt_items_immutable_before_update');
            DB::unprepared('DROP TRIGGER IF EXISTS operations_purchase_receipt_items_immutable_before_delete');
        }
    }
};
