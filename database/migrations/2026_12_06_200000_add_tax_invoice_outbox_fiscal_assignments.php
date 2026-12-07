<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'tax_outbox_assignments_no_update';

    private const DELETE_TRIGGER = 'tax_outbox_assignments_no_delete';

    public function up(): void
    {
        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'tax_profile_id', 'id'],
                'tax_outbox_assignment_profile_unique',
            );
        });

        Schema::table('tax_fiscal_memories', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'tax_profile_id', 'id'],
                'tax_memory_assignment_profile_unique',
            );
        });

        Schema::table('tax_credentials', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'tax_fiscal_memory_id', 'id'],
                'tax_credential_assignment_memory_unique',
            );
        });

        Schema::create('tax_invoice_outbox_fiscal_assignments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('submission_id');
            $table->unsignedBigInteger('tax_profile_id');
            $table->unsignedBigInteger('tax_fiscal_memory_id');
            $table->unsignedBigInteger('tax_credential_id');
            $table->unsignedBigInteger('created_by');
            $table->timestamp('created_at');

            $table->foreign(
                ['tenant_id', 'workspace_id', 'tax_profile_id', 'submission_id'],
                'tax_outbox_assignment_submission_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'tax_profile_id', 'id'])
                ->on('tax_invoice_outbox')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'tax_profile_id', 'tax_fiscal_memory_id'],
                'tax_outbox_assignment_memory_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'tax_profile_id', 'id'])
                ->on('tax_fiscal_memories')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'tax_fiscal_memory_id', 'tax_credential_id'],
                'tax_outbox_assignment_credential_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'tax_fiscal_memory_id', 'id'])
                ->on('tax_credentials')
                ->restrictOnDelete();

            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'submission_id'],
                'tax_outbox_assignment_submission_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'tax_fiscal_memory_id'],
                'tax_outbox_assignment_memory_index',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'tax_credential_id'],
                'tax_outbox_assignment_credential_index',
            );
        });

        $this->createAppendOnlyTriggers();
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);

        if (DB::getDriverName() === 'mysql' && Schema::hasTable('tax_invoice_outbox_fiscal_assignments')) {
            DB::statement('ALTER TABLE tax_invoice_outbox_fiscal_assignments DROP FOREIGN KEY tax_outbox_assignment_submission_fk');
            DB::statement('ALTER TABLE tax_invoice_outbox_fiscal_assignments DROP FOREIGN KEY tax_outbox_assignment_memory_fk');
            DB::statement('ALTER TABLE tax_invoice_outbox_fiscal_assignments DROP FOREIGN KEY tax_outbox_assignment_credential_fk');
        }

        Schema::dropIfExists('tax_invoice_outbox_fiscal_assignments');

        Schema::table('tax_credentials', function (Blueprint $table): void {
            $table->dropUnique('tax_credential_assignment_memory_unique');
        });

        Schema::table('tax_fiscal_memories', function (Blueprint $table): void {
            $table->dropUnique('tax_memory_assignment_profile_unique');
        });

        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            $table->dropUnique('tax_outbox_assignment_profile_unique');
        });
    }

    private function createAppendOnlyTriggers(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_outbox_assignments_no_update
                BEFORE UPDATE ON tax_invoice_outbox_fiscal_assignments
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tax invoice outbox fiscal assignments are immutable';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_outbox_assignments_no_delete
                BEFORE DELETE ON tax_invoice_outbox_fiscal_assignments
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tax invoice outbox fiscal assignments are immutable';
                END
            SQL);

            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_outbox_assignments_no_update
                BEFORE UPDATE ON tax_invoice_outbox_fiscal_assignments
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Tax invoice outbox fiscal assignments are immutable');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_outbox_assignments_no_delete
                BEFORE DELETE ON tax_invoice_outbox_fiscal_assignments
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Tax invoice outbox fiscal assignments are immutable');
                END
            SQL);
        }
    }
};
