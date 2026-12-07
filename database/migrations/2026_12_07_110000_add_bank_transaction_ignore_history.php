<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_bank_transactions', function (Blueprint $table): void {
            $table->unsignedBigInteger('last_ignored_by')->nullable()->after('status');
            $table->timestamp('last_ignored_at')->nullable()->after('last_ignored_by');
            $table->string('last_ignore_reason', 500)->nullable()->after('last_ignored_at');
            $table->foreign('last_ignored_by', 'fin_bank_tx_last_ignored_by_fk')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('financial_bank_transactions', function (Blueprint $table): void {
                // SQLite drops foreign keys by their constrained columns during
                // the table-rebuild operation, not by a named constraint.
                $table->dropForeign(['last_ignored_by']);
                $table->dropColumn([
                    'last_ignored_by',
                    'last_ignored_at',
                    'last_ignore_reason',
                ]);
            });

            return;
        }

        Schema::table('financial_bank_transactions', function (Blueprint $table): void {
            $table->dropForeign('fin_bank_tx_last_ignored_by_fk');
            $table->dropColumn([
                'last_ignored_by',
                'last_ignored_at',
                'last_ignore_reason',
            ]);
        });
    }
};
