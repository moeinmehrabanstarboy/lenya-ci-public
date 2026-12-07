<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_fiscal_memories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('tax_profile_id');
            $table->string('label', 100);
            $table->longText('fiscal_memory_identifier');
            $table->char('identifier_fingerprint', 64);
            $table->string('environment', 16)->default('sandbox');
            $table->string('status', 24)->default('draft');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'tax_memory_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'tax_profile_id'], 'tax_memory_profile_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('tax_invoice_profiles')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'tax_memory_scope_id_unique');
            $table->unique(
                ['tenant_id', 'workspace_id', 'tax_profile_id', 'id'],
                'tax_memory_assignment_profile_unique',
            );
            $table->unique(['tenant_id', 'workspace_id', 'identifier_fingerprint'], 'tax_memory_identifier_unique');
            $table->index(['tenant_id', 'workspace_id', 'environment', 'status'], 'tax_memory_status_index');
        });

        Schema::create('tax_fiscal_memory_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('tax_fiscal_memory_id');
            $table->string('event_key', 48);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('summary', 500)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'workspace_id', 'tax_fiscal_memory_id'], 'tax_memory_events_parent_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('tax_fiscal_memories')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'tax_fiscal_memory_id', 'occurred_at'], 'tax_memory_events_history_index');
        });

        Schema::create('tax_credentials', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('tax_fiscal_memory_id');
            $table->unsignedInteger('version');
            $table->string('provider_key', 40);
            $table->longText('key_reference');
            $table->longText('certificate_pem');
            $table->char('certificate_fingerprint', 64);
            $table->string('certificate_serial', 128)->nullable();
            $table->timestamp('certificate_valid_from');
            $table->timestamp('certificate_valid_until');
            $table->string('status', 24)->default('pending_review');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'tax_fiscal_memory_id'], 'tax_credential_memory_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('tax_fiscal_memories')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'tax_fiscal_memory_id', 'version'], 'tax_credential_version_unique');
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'tax_credential_scope_id_unique');
            $table->unique(
                ['tenant_id', 'workspace_id', 'tax_fiscal_memory_id', 'id'],
                'tax_credential_assignment_memory_unique',
            );
            $table->index(['tenant_id', 'workspace_id', 'status', 'certificate_valid_until'], 'tax_credential_status_expiry_index');
        });

        Schema::create('tax_credential_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('tax_credential_id');
            $table->string('event_key', 48);
            $table->string('summary', 500)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'workspace_id', 'tax_credential_id'], 'tax_credential_events_parent_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('tax_credentials')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'tax_credential_id', 'occurred_at'], 'tax_credential_events_history_index');
        });

        $this->createAppendOnlyTriggers();
    }

    public function down(): void
    {
        $this->dropAppendOnlyTriggers();

        Schema::dropIfExists('tax_credential_events');
        Schema::dropIfExists('tax_credentials');
        Schema::dropIfExists('tax_fiscal_memory_events');
        Schema::dropIfExists('tax_fiscal_memories');
    }

    private function createAppendOnlyTriggers(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_fiscal_memory_events_no_update
                BEFORE UPDATE ON tax_fiscal_memory_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tax fiscal memory events are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_fiscal_memory_events_no_delete
                BEFORE DELETE ON tax_fiscal_memory_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tax fiscal memory events are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_credential_events_no_update
                BEFORE UPDATE ON tax_credential_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tax credential events are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_credential_events_no_delete
                BEFORE DELETE ON tax_credential_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tax credential events are append-only';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_fiscal_memory_events_no_update
                BEFORE UPDATE ON tax_fiscal_memory_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Tax fiscal memory events are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_fiscal_memory_events_no_delete
                BEFORE DELETE ON tax_fiscal_memory_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Tax fiscal memory events are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_credential_events_no_update
                BEFORE UPDATE ON tax_credential_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Tax credential events are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_credential_events_no_delete
                BEFORE DELETE ON tax_credential_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Tax credential events are append-only');
                END
            SQL);
        }
    }

    private function dropAppendOnlyTriggers(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS tax_fiscal_memory_events_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS tax_fiscal_memory_events_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS tax_credential_events_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS tax_credential_events_no_delete');
    }
};
