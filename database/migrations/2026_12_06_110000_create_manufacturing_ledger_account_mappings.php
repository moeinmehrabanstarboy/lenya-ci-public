<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'mfg_ledger_mappings_immutable_update';

    private const DELETE_TRIGGER = 'mfg_ledger_mappings_immutable_delete';

    private function addImmutableTriggers(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared('CREATE TRIGGER '.self::UPDATE_TRIGGER." BEFORE UPDATE ON manufacturing_ledger_account_mappings FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Manufacturing ledger account mappings are immutable'; END");
            DB::unprepared('CREATE TRIGGER '.self::DELETE_TRIGGER." BEFORE DELETE ON manufacturing_ledger_account_mappings FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Manufacturing ledger account mappings are immutable'; END");
        }

        if ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared('CREATE TRIGGER '.self::UPDATE_TRIGGER." BEFORE UPDATE ON manufacturing_ledger_account_mappings FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Manufacturing ledger account mappings are immutable'); END");
            DB::unprepared('CREATE TRIGGER '.self::DELETE_TRIGGER." BEFORE DELETE ON manufacturing_ledger_account_mappings FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Manufacturing ledger account mappings are immutable'); END");
        }
    }

    public function up(): void
    {
        Schema::create('manufacturing_ledger_account_mappings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('mapping_role', 40);
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('chart_account_id');
            $table->string('reason', 255);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('mapped_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'mfg_ledger_map_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'chart_account_id'], 'mfg_ledger_map_chart_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_chart_accounts')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'mfg_ledger_map_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'mapping_role', 'revision'], 'mfg_ledger_map_revision_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'mfg_ledger_map_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'mapping_role', 'revision'], 'mfg_ledger_map_current_index');
            $table->index(['tenant_id', 'workspace_id', 'chart_account_id'], 'mfg_ledger_map_chart_index');
        });

        $this->addImmutableTriggers();
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        }

        Schema::dropIfExists('manufacturing_ledger_account_mappings');
    }
};
