<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'ledger_entries_tenant_workspace_idempotency_unique';

    public function up(): void
    {
        if (! Schema::hasColumn('ledger_entries', 'idempotency_key')) {
            Schema::table('ledger_entries', function (Blueprint $table): void {
                $table->string('idempotency_key', 64)->nullable();
                $table->char('idempotency_hash', 64)->nullable();
            });
        } elseif (! Schema::hasColumn('ledger_entries', 'idempotency_hash')) {
            Schema::table('ledger_entries', function (Blueprint $table): void {
                $table->char('idempotency_hash', 64)->nullable();
            });
        }

        if (! Schema::hasIndex('ledger_entries', self::INDEX)) {
            Schema::table('ledger_entries', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', 'idempotency_key'],
                    self::INDEX,
                );
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('ledger_entries', self::INDEX)) {
            Schema::table('ledger_entries', function (Blueprint $table): void {
                $table->dropUnique(self::INDEX);
            });
        }

        if (Schema::hasColumn('ledger_entries', 'idempotency_key')) {
            Schema::table('ledger_entries', function (Blueprint $table): void {
                $table->dropColumn(['idempotency_key', 'idempotency_hash']);
            });
        }
    }
};
