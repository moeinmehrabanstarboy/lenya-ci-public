<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->unsignedBigInteger('reversal_of_id')->nullable();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'reversal_of_id'],
                'ledger_entries_reversal_fk'
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('ledger_entries')
                ->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'reversal_of_id'],
                'ledger_entries_reversal_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->dropForeign('ledger_entries_reversal_fk');
            $table->dropUnique('ledger_entries_reversal_unique');
            $table->dropColumn('reversal_of_id');
        });
    }
};
