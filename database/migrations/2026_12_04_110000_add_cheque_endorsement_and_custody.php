<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_cheques', function (Blueprint $table): void {
            $table->string('current_holder_name', 180)->nullable();
            $table->string('current_holder_reference', 120)->nullable();
        });

        Schema::create('financial_cheque_transfers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('cheque_id');
            $table->string('transfer_type', 20);
            $table->string('from_holder_name', 180);
            $table->string('to_holder_name', 180);
            $table->string('to_holder_reference', 120)->nullable();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('actor_user_id');
            $table->timestamp('transferred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'cheque_id'], 'fin_cheque_transfers_cheque_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_cheques')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_cheque_transfers_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'cheque_id', 'transferred_at'], 'fin_cheque_transfers_history_index');
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_transfers_no_update
                BEFORE UPDATE ON financial_cheque_transfers
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cheque transfers are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_transfers_no_delete
                BEFORE DELETE ON financial_cheque_transfers
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cheque transfers are append-only';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_transfers_no_update
                BEFORE UPDATE ON financial_cheque_transfers
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Cheque transfers are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_transfers_no_delete
                BEFORE DELETE ON financial_cheque_transfers
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Cheque transfers are append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS financial_cheque_transfers_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS financial_cheque_transfers_no_delete');
        Schema::dropIfExists('financial_cheque_transfers');
        Schema::table('financial_cheques', function (Blueprint $table): void {
            $table->dropColumn(['current_holder_name', 'current_holder_reference']);
        });
    }
};
