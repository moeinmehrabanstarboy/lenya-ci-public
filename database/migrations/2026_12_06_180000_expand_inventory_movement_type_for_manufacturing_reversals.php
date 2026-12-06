<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite does not enforce VARCHAR length; MySQL does in strict mode.
        if (DB::getDriverName() === 'mysql') {
            Schema::table('operations_inventory_movements', function (Blueprint $table): void {
                $table->string('type', 64)->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // Refuse to truncate persisted movement type identifiers on rollback.
        if (DB::table('operations_inventory_movements')
            ->whereRaw('CHAR_LENGTH(type) > 30')
            ->exists()) {
            throw new RuntimeException('Cannot shorten inventory movement type while extended values exist.');
        }

        Schema::table('operations_inventory_movements', function (Blueprint $table): void {
            $table->string('type', 30)->change();
        });
    }
};
