<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_accounting_period_closures', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->date('period_start');
            $table->date('period_end');
            $table->json('currency_totals');
            $table->unsignedBigInteger('entry_count')->default(0);
            $table->unsignedBigInteger('line_count')->default(0);
            $table->char('snapshot_hash', 64);
            $table->char('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('closed_by');
            $table->timestamp('closed_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'financial_period_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign('closed_by', 'financial_period_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'financial_period_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'financial_period_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'period_start', 'period_end'], 'financial_period_range_index');
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_accounting_period_closures_no_update
BEFORE UPDATE ON financial_accounting_period_closures
BEGIN
    SELECT RAISE(ABORT, 'financial accounting period closures are immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_accounting_period_closures_no_delete
BEFORE DELETE ON financial_accounting_period_closures
BEGIN
    SELECT RAISE(ABORT, 'financial accounting period closures are immutable');
END;
SQL);
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_accounting_period_closures_no_update
BEFORE UPDATE ON financial_accounting_period_closures
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'financial accounting period closures are immutable'
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER financial_accounting_period_closures_no_delete
BEFORE DELETE ON financial_accounting_period_closures
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'financial accounting period closures are immutable'
SQL);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('financial_accounting_period_closures')
            && DB::table('financial_accounting_period_closures')->exists()) {
            throw new RuntimeException(
                'Financial accounting period closures are immutable evidence; retain/export them before rollback.',
            );
        }

        if (DB::getDriverName() === 'sqlite' || DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS financial_accounting_period_closures_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS financial_accounting_period_closures_no_delete');
        }

        Schema::dropIfExists('financial_accounting_period_closures');
    }
};
