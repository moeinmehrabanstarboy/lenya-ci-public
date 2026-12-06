<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const EVENTS_UPDATE_TRIGGER = 'tax_invoice_outbox_events_no_update';

    private const EVENTS_DELETE_TRIGGER = 'tax_invoice_outbox_events_no_delete';

    public function up(): void
    {
        Schema::create('tax_invoice_outbox', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('source_type', 48);
            $table->unsignedBigInteger('source_id');
            $table->uuid('invoice_uid');
            $table->string('idempotency_key', 100);
            $table->longText('payload_ciphertext');
            $table->char('payload_hash', 64);
            $table->string('status', 24)->default('awaiting_provider');
            $table->string('provider_key', 40)->default('unconfigured');
            $table->string('provider_tracking_id', 120)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->string('last_error_code', 80)->nullable();
            $table->string('last_error_message', 500)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'tax_outbox_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'tax_outbox_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'tax_outbox_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'invoice_uid'], 'tax_outbox_invoice_uid_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'tax_outbox_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'available_at'], 'tax_outbox_dispatch_index');
            $table->index(['tenant_id', 'workspace_id', 'source_type', 'source_id'], 'tax_outbox_source_index');
        });

        Schema::create('tax_invoice_outbox_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('submission_id');
            $table->string('event_key', 48);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('response_code', 80)->nullable();
            $table->string('response_summary', 500)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'submission_id'], 'tax_outbox_events_submission_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('tax_invoice_outbox')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'submission_id', 'occurred_at'], 'tax_outbox_events_history_index');
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_invoice_outbox_events_no_update
                BEFORE UPDATE ON tax_invoice_outbox_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tax invoice outbox events are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_invoice_outbox_events_no_delete
                BEFORE DELETE ON tax_invoice_outbox_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tax invoice outbox events are append-only';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_invoice_outbox_events_no_update
                BEFORE UPDATE ON tax_invoice_outbox_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Tax invoice outbox events are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_invoice_outbox_events_no_delete
                BEFORE DELETE ON tax_invoice_outbox_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Tax invoice outbox events are append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::EVENTS_UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::EVENTS_DELETE_TRIGGER);
        Schema::dropIfExists('tax_invoice_outbox_events');
        Schema::dropIfExists('tax_invoice_outbox');
    }
};
