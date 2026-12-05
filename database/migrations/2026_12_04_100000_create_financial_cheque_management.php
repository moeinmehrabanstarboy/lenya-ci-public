<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_cheque_books', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('financial_account_id');
            $table->string('bank_name', 120);
            $table->string('account_reference', 80);
            $table->string('series', 40)->nullable();
            $table->unsignedBigInteger('first_number');
            $table->unsignedBigInteger('last_number');
            $table->unsignedBigInteger('next_number');
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_cheque_books_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_cheque_books_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_cheque_books_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_cheque_books_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'financial_account_id', 'account_reference'], 'fin_cheque_books_account_ref_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status'], 'fin_cheque_books_scope_status_index');
        });

        Schema::create('financial_cheques', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('cheque_book_id')->nullable();
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('payable_id')->nullable();
            $table->unsignedBigInteger('receivable_id')->nullable();
            $table->string('direction', 12);
            $table->string('cheque_number', 80);
            $table->string('bank_name', 120);
            $table->string('party_name', 180);
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->decimal('exchange_rate', 20, 4)->nullable();
            $table->date('issue_date')->nullable();
            $table->date('due_date');
            $table->string('status', 24)->default('registered');
            $table->string('reference', 120)->nullable();
            $table->string('note', 255)->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_cheques_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_cheques_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'cheque_book_id'], 'fin_cheques_book_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_cheque_books')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_cheques_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'payable_id'], 'fin_cheques_payable_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_payables')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'receivable_id'], 'fin_cheques_receivable_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_receivables')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_cheques_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'direction', 'cheque_number'], 'fin_cheques_number_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fin_cheques_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status', 'due_date'], 'fin_cheques_due_index');
        });

        Schema::create('financial_cheque_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('cheque_id');
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('event_key', 48);
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('actor_user_id');
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'cheque_id'], 'fin_cheque_events_cheque_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_cheques')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'cheque_id', 'occurred_at'], 'fin_cheque_events_history_index');
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_events_no_update
                BEFORE UPDATE ON financial_cheque_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cheque events are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_events_no_delete
                BEFORE DELETE ON financial_cheque_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cheque events are append-only';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_events_no_update
                BEFORE UPDATE ON financial_cheque_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Cheque events are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_cheque_events_no_delete
                BEFORE DELETE ON financial_cheque_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Cheque events are append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS financial_cheque_events_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS financial_cheque_events_no_delete');
        Schema::dropIfExists('financial_cheque_events');
        Schema::dropIfExists('financial_cheques');
        Schema::dropIfExists('financial_cheque_books');
    }
};
