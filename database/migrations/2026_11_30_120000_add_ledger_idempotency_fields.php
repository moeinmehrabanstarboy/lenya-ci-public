<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'ledger_entries_tenant_workspace_idempotency_unique';

    public function up(): void
    {
        $missingColumns = [];

        if (! Schema::hasColumn('ledger_entries', 'idempotency_key')) {
            $missingColumns[] = 'idempotency_key';
        }

        if (! Schema::hasColumn('ledger_entries', 'idempotency_hash')) {
            $missingColumns[] = 'idempotency_hash';
        }

        if ($missingColumns !== []) {
            Schema::table('ledger_entries', function (Blueprint $table) use ($missingColumns): void {
                if (in_array('idempotency_key', $missingColumns, true)) {
                    $table->string('idempotency_key', 64)->nullable();
                }

                if (in_array('idempotency_hash', $missingColumns, true)) {
                    $table->char('idempotency_hash', 64)->nullable();
                }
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

        $existingColumns = [];

        foreach (['idempotency_key', 'idempotency_hash'] as $column) {
            if (Schema::hasColumn('ledger_entries', $column)) {
                $existingColumns[] = $column;
            }
        }

        if ($existingColumns !== []) {
            Schema::table('ledger_entries', function (Blueprint $table) use ($existingColumns): void {
                $table->dropColumn($existingColumns);
            });
        }
    }
};
