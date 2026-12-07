<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxpayer_profiles', function (Blueprint $table): void {
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreign('verified_by', 'taxpayer_profiles_verified_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });

        // SQLite rebuilds this table for ALTER TABLE. The immutable
        // invoice scope trigger references tax_fiscal_memories and would
        // otherwise block the temporary-table rename during that rebuild.
        $this->dropTaxInvoiceMemoryScopeTriggerForSqlite();

        Schema::table('tax_fiscal_memories', function (Blueprint $table): void {
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreign('verified_by', 'tax_fiscal_memories_verified_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });

        $this->recreateTaxInvoiceMemoryScopeTriggerForSqlite();

        Schema::table('tax_credentials', function (Blueprint $table): void {
            $table->unsignedBigInteger('activated_by')->nullable();
            $table->foreign('activated_by', 'tax_credentials_activated_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tax_credentials', function (Blueprint $table): void {
            $this->dropForeignKey($table, 'tax_credentials_activated_by_fk', ['activated_by']);
            $table->dropColumn('activated_by');
        });

        // Keep SQLite rollback safe for the same table-rebuild reason as up().
        $this->dropTaxInvoiceMemoryScopeTriggerForSqlite();

        Schema::table('tax_fiscal_memories', function (Blueprint $table): void {
            $this->dropForeignKey($table, 'tax_fiscal_memories_verified_by_fk', ['verified_by']);
            $table->dropColumn(['verified_by', 'verified_at']);
        });

        $this->recreateTaxInvoiceMemoryScopeTriggerForSqlite();

        Schema::table('taxpayer_profiles', function (Blueprint $table): void {
            $this->dropForeignKey($table, 'taxpayer_profiles_verified_by_fk', ['verified_by']);
            $table->dropColumn(['verified_by', 'verified_at']);
        });
    }

    private function dropTaxInvoiceMemoryScopeTriggerForSqlite(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS tax_invoice_documents_scope_check');
        }
    }

    private function recreateTaxInvoiceMemoryScopeTriggerForSqlite(): void
    {
        if (DB::getDriverName() !== 'sqlite' || ! Schema::hasTable('tax_invoice_documents')) {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER tax_invoice_documents_scope_check
            BEFORE INSERT ON tax_invoice_documents
            FOR EACH ROW
            WHEN NOT EXISTS (
                SELECT 1
                FROM tax_fiscal_memories AS memories
                WHERE memories.tenant_id = NEW.tenant_id
                  AND memories.workspace_id = NEW.workspace_id
                  AND memories.id = NEW.fiscal_memory_id
                  AND memories.taxpayer_profile_id = NEW.taxpayer_profile_id
                  AND (memories.branch_id IS NULL OR memories.branch_id = NEW.branch_id)
            )
            BEGIN
                SELECT RAISE(ABORT, 'Tax invoice document fiscal-memory scope is invalid');
            END
        SQL);
    }


    private function dropForeignKey(Blueprint $table, string $constraintName, array $columns): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $table->dropForeign($columns);

            return;
        }

        $table->dropForeign($constraintName);
    }

};
