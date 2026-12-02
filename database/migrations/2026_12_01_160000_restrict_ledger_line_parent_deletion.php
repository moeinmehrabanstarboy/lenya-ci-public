<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FOREIGN_KEY = 'ledger_lines_entry_fk';

    public function up(): void
    {
        if (Schema::hasForeignKey('ledger_lines', self::FOREIGN_KEY)) {
            Schema::table('ledger_lines', function (Blueprint $table): void {
                $table->dropForeign(self::FOREIGN_KEY);
            });
        }

        if (! Schema::hasForeignKey('ledger_lines', self::FOREIGN_KEY)) {
            Schema::table('ledger_lines', function (Blueprint $table): void {
                $table->foreign(
                    ['tenant_id', 'workspace_id', 'ledger_entry_id'],
                    self::FOREIGN_KEY,
                )
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('ledger_entries')
                    ->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasForeignKey('ledger_lines', self::FOREIGN_KEY)) {
            Schema::table('ledger_lines', function (Blueprint $table): void {
                $table->dropForeign(self::FOREIGN_KEY);
            });
        }

        if (! Schema::hasForeignKey('ledger_lines', self::FOREIGN_KEY)) {
            Schema::table('ledger_lines', function (Blueprint $table): void {
                $table->foreign(
                    ['tenant_id', 'workspace_id', 'ledger_entry_id'],
                    self::FOREIGN_KEY,
                )
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('ledger_entries')
                    ->cascadeOnDelete();
            });
        }
    }
};
