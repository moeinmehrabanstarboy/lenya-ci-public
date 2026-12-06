<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TRIGGERS = [
        {
                'table' => "restaurant_inventory_setting_events",
                'update' => "restaurant_inventory_history_1_update",
                'delete' => "restaurant_inventory_history_1_delete"
        },
        {
                'table' => "restaurant_menu_item_recipes",
                'update' => "restaurant_inventory_history_2_update",
                'delete' => "restaurant_inventory_history_2_delete"
        },
        {
                'table' => "restaurant_menu_item_recipe_ingredients",
                'update' => "restaurant_inventory_history_3_update",
                'delete' => "restaurant_inventory_history_3_delete"
        },
        {
                'table' => "restaurant_order_ingredient_reservation_events",
                'update' => "restaurant_inventory_history_4_update",
                'delete' => "restaurant_inventory_history_4_delete"
        }
];

    public function up(): void
    {
        $driver = DB::getDriverName();

        foreach (self::TRIGGERS as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger['update']);
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger['delete']);

            if ($driver === 'mysql') {
                $table = $trigger['table'];
                $update = $trigger['update'];
                $delete = $trigger['delete'];

                DB::unprepared("CREATE TRIGGER {$update} BEFORE UPDATE ON {$table} FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Restaurant inventory history is immutable'; END");
                DB::unprepared("CREATE TRIGGER {$delete} BEFORE DELETE ON {$table} FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Restaurant inventory history is immutable'; END");

                continue;
            }

            if ($driver === 'sqlite') {
                $table = $trigger['table'];
                $update = $trigger['update'];
                $delete = $trigger['delete'];

                DB::unprepared("CREATE TRIGGER {$update} BEFORE UPDATE ON {$table} BEGIN SELECT RAISE(ABORT, 'Restaurant inventory history is immutable'); END");
                DB::unprepared("CREATE TRIGGER {$delete} BEFORE DELETE ON {$table} BEGIN SELECT RAISE(ABORT, 'Restaurant inventory history is immutable'); END");
            }
        }
    }

    public function down(): void
    {
        foreach (self::TRIGGERS as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger['update']);
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger['delete']);
        }
    }
};
