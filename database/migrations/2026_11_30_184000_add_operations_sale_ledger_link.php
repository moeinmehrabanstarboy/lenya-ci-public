<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_sales_orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('ledger_entry_id')->nullable();
            $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'ops_sales_orders_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('operations_sales_orders', function (Blueprint $table): void {
            $table->dropForeign('ops_sales_orders_ledger_fk');
            $table->dropColumn('ledger_entry_id');
        });
    }
};
