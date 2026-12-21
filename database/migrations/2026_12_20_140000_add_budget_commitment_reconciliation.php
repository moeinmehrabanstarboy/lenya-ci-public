<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_budget_commitments', function (Blueprint $table): void {
            $table->decimal('reconciled_amount', 20, 4)->default(0);
            $table->decimal('reconciliation_variance', 20, 4)->default(0);
            $table->timestamp('reconciled_at')->nullable();
            $table->unsignedBigInteger('reconciled_by')->nullable();
            $table->string('reconciliation_reason', 500)->nullable();

            $table->foreign('reconciled_by', 'procurement_commitments_reconciler_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        Schema::table('procurement_budget_commitments', function (Blueprint $table) use ($driver): void {
            // SQLite rebuilds the table when dropping a foreign key and needs
            // the referenced column list. MySQL can drop the explicit key name.
            if ($driver === 'sqlite') {
                $table->dropForeign(['reconciled_by']);
            } else {
                $table->dropForeign('procurement_commitments_reconciler_fk');
            }

            $table->dropColumn([
                'reconciled_amount',
                'reconciliation_variance',
                'reconciled_at',
                'reconciled_by',
                'reconciliation_reason',
            ]);
        });
    }
};
