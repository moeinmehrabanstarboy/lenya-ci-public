<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'legacy_ledger_fx_snapshots_immutable_update';
    private const DELETE_TRIGGER = 'legacy_ledger_fx_snapshots_immutable_delete';

    public function up(): void
    {
        Schema::table('financial_exchange_rates', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'financial_fx_scope_id_unique');
        });

        Schema::create('financial_legacy_ledger_fx_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('ledger_entry_id');
            $table->unsignedBigInteger('source_exchange_rate_id');
            $table->char('base_currency', 3);
            $table->char('quote_currency', 3);
            $table->decimal('exchange_rate', 20, 4);
            $table->decimal('base_amount', 20, 4);
            $table->date('source_effective_on');
            $table->unsignedInteger('source_revision');
            $table->string('source_type', 40);
            $table->string('source_reference', 160)->nullable();
            $table->string('reason', 255);
            $table->char('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('recorded_by');
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'legacy_ledger_fx_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'ledger_entry_id'],
                'legacy_ledger_fx_entry_fk',
            )->references(['tenant_id', 'workspace_id', 'id'])
                ->on('ledger_entries')->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'source_exchange_rate_id'],
                'legacy_ledger_fx_rate_fk',
            )->references(['tenant_id', 'workspace_id', 'id'])
                ->on('financial_exchange_rates')->restrictOnDelete();
            $table->foreign('recorded_by', 'legacy_ledger_fx_recorder_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'legacy_ledger_fx_entry_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'legacy_ledger_fx_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'quote_currency', 'source_effective_on'], 'legacy_ledger_fx_currency_date_index');
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER legacy_ledger_fx_snapshots_immutable_update
                BEFORE UPDATE ON financial_legacy_ledger_fx_snapshots
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Legacy ledger FX snapshots are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER legacy_ledger_fx_snapshots_immutable_delete
                BEFORE DELETE ON financial_legacy_ledger_fx_snapshots
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Legacy ledger FX snapshots are append-only';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER legacy_ledger_fx_snapshots_immutable_update
                BEFORE UPDATE ON financial_legacy_ledger_fx_snapshots
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Legacy ledger FX snapshots are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER legacy_ledger_fx_snapshots_immutable_delete
                BEFORE DELETE ON financial_legacy_ledger_fx_snapshots
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Legacy ledger FX snapshots are append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        Schema::dropIfExists('financial_legacy_ledger_fx_snapshots');
        Schema::table('financial_exchange_rates', function (Blueprint $table): void {
            $table->dropUnique('financial_fx_scope_id_unique');
        });
    }
};
