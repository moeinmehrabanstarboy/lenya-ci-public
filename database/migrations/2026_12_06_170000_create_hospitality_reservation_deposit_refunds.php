<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'hosp_deposit_refunds_immutable_update';

    private const DELETE_TRIGGER = 'hosp_deposit_refunds_immutable_delete';

    private function addImmutableTriggers(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared('CREATE TRIGGER '.self::UPDATE_TRIGGER." BEFORE UPDATE ON hospitality_reservation_deposit_refunds FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hospitality deposit refund records are immutable'; END");
            DB::unprepared('CREATE TRIGGER '.self::DELETE_TRIGGER." BEFORE DELETE ON hospitality_reservation_deposit_refunds FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Hospitality deposit refund records are immutable'; END");
        }

        if ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared('CREATE TRIGGER '.self::UPDATE_TRIGGER." BEFORE UPDATE ON hospitality_reservation_deposit_refunds FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Hospitality deposit refund records are immutable'); END");
            DB::unprepared('CREATE TRIGGER '.self::DELETE_TRIGGER." BEFORE DELETE ON hospitality_reservation_deposit_refunds FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Hospitality deposit refund records are immutable'); END");
        }
    }

    private function dropImmutableTriggers(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
    }

    public function up(): void
    {
        Schema::create('hospitality_reservation_deposit_refunds', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('reservation_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('ledger_entry_id');
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('refunded_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'reservation_id'], 'hosp_dep_refunds_reservation_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('hospitality_reservations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'hosp_dep_refunds_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'hosp_dep_refunds_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'hosp_dep_refunds_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'hosp_dep_refunds_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'hosp_dep_refunds_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'reservation_id', 'refunded_at'], 'hosp_dep_refunds_history_index');
        });

        $this->addImmutableTriggers();
    }

    public function down(): void
    {
        if (Schema::hasTable('hospitality_reservation_deposit_refunds')
            && DB::table('hospitality_reservation_deposit_refunds')->exists()) {
            throw new RuntimeException(
                'Hospitality reservation deposit refund history exists; export and reconcile it before rollback.',
            );
        }

        $this->dropImmutableTriggers();
        Schema::dropIfExists('hospitality_reservation_deposit_refunds');
    }
};
