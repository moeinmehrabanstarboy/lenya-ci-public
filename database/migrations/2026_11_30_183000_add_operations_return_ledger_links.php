<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['operations_purchase_returns', 'operations_sales_returns'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->unsignedBigInteger('ledger_entry_id')->nullable();
                $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], $tableName.'_ledger_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['operations_purchase_returns', 'operations_sales_returns'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->dropForeign($tableName.'_ledger_fk');
                $table->dropColumn('ledger_entry_id');
            });
        }
    }
};
