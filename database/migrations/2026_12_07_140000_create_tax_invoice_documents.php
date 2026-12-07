<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DOCUMENT_UPDATE_TRIGGER = 'tax_invoice_documents_no_update';
    private const DOCUMENT_DELETE_TRIGGER = 'tax_invoice_documents_no_delete';
    private const DOCUMENT_SCOPE_TRIGGER = 'tax_invoice_documents_scope_check';
    private const OUTBOX_DOCUMENT_SCOPE_TRIGGER = 'tax_outbox_document_scope_check';
    private const OUTBOX_DOCUMENT_IMMUTABLE_TRIGGER = 'tax_outbox_document_link_immutable';

    public function up(): void
    {
        Schema::create('tax_invoice_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('taxpayer_profile_id');
            $table->unsignedBigInteger('fiscal_memory_id');
            $table->string('source_type', 48);
            $table->unsignedBigInteger('source_id');
            $table->unsignedSmallInteger('revision')->default(1);
            $table->uuid('document_uid');
            $table->string('idempotency_key', 120);
            $table->string('document_schema_version', 64);
            $table->string('official_schema_version', 32)->nullable();
            $table->longText('payload_ciphertext');
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'workspace_id'], 'tax_documents_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'tax_documents_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'taxpayer_profile_id'], 'tax_documents_taxpayer_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('taxpayer_profiles')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'fiscal_memory_id'], 'tax_documents_memory_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('tax_fiscal_memories')->restrictOnDelete();
            $table->foreign('created_by', 'tax_documents_created_by_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'tax_documents_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'document_uid'], 'tax_documents_uid_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'tax_documents_idempotency_unique');
            $table->unique(
                ['tenant_id', 'workspace_id', 'source_type', 'source_id', 'revision'],
                'tax_documents_source_revision_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'fiscal_memory_id', 'created_at'],
                'tax_documents_memory_created_idx',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'taxpayer_profile_id', 'created_at'],
                'tax_documents_taxpayer_created_idx',
            );
        });

        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            $table->unsignedBigInteger('tax_invoice_document_id')->nullable()->after('tax_profile_id');
            $table->foreign(
                ['tenant_id', 'workspace_id', 'tax_invoice_document_id'],
                'tax_outbox_document_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('tax_invoice_documents')
                ->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'tax_invoice_document_id'],
                'tax_outbox_document_unique',
            );
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_invoice_documents_scope_check
                BEFORE INSERT ON tax_invoice_documents
                FOR EACH ROW
                BEGIN
                    IF NOT EXISTS (
                        SELECT 1
                        FROM tax_fiscal_memories AS memories
                        WHERE memories.tenant_id = NEW.tenant_id
                          AND memories.workspace_id = NEW.workspace_id
                          AND memories.id = NEW.fiscal_memory_id
                          AND memories.taxpayer_profile_id = NEW.taxpayer_profile_id
                          AND (memories.branch_id IS NULL OR memories.branch_id = NEW.branch_id)
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Tax invoice document fiscal-memory scope is invalid';
                    END IF;
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_invoice_documents_no_update
                BEFORE UPDATE ON tax_invoice_documents
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Tax invoice documents are immutable';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_invoice_documents_no_delete
                BEFORE DELETE ON tax_invoice_documents
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Tax invoice documents are immutable';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_outbox_document_scope_check
                BEFORE INSERT ON tax_invoice_outbox
                FOR EACH ROW
                BEGIN
                    IF NEW.tax_invoice_document_id IS NOT NULL AND NOT EXISTS (
                        SELECT 1
                        FROM tax_invoice_documents AS documents
                        WHERE documents.tenant_id = NEW.tenant_id
                          AND documents.workspace_id = NEW.workspace_id
                          AND documents.id = NEW.tax_invoice_document_id
                          AND documents.source_type = NEW.source_type
                          AND documents.source_id = NEW.source_id
                          AND documents.branch_id <=> NEW.branch_id
                          AND documents.payload_hash = NEW.payload_hash
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Tax outbox document linkage is invalid';
                    END IF;
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_outbox_document_link_immutable
                BEFORE UPDATE ON tax_invoice_outbox
                FOR EACH ROW
                BEGIN
                    IF OLD.tax_invoice_document_id IS NOT NULL
                       AND NOT (OLD.tax_invoice_document_id <=> NEW.tax_invoice_document_id) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Tax outbox document linkage is immutable';
                    END IF;
                    IF NEW.tax_invoice_document_id IS NOT NULL AND NOT EXISTS (
                        SELECT 1
                        FROM tax_invoice_documents AS documents
                        WHERE documents.tenant_id = NEW.tenant_id
                          AND documents.workspace_id = NEW.workspace_id
                          AND documents.id = NEW.tax_invoice_document_id
                          AND documents.source_type = NEW.source_type
                          AND documents.source_id = NEW.source_id
                          AND documents.branch_id <=> NEW.branch_id
                          AND documents.payload_hash = NEW.payload_hash
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Tax outbox document linkage is invalid';
                    END IF;
                END
            SQL);
        } elseif ($driver === 'sqlite') {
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
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_invoice_documents_no_update
                BEFORE UPDATE ON tax_invoice_documents
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Tax invoice documents are immutable');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_invoice_documents_no_delete
                BEFORE DELETE ON tax_invoice_documents
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Tax invoice documents are immutable');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_outbox_document_scope_check
                BEFORE INSERT ON tax_invoice_outbox
                FOR EACH ROW
                WHEN NEW.tax_invoice_document_id IS NOT NULL
                 AND NOT EXISTS (
                    SELECT 1
                    FROM tax_invoice_documents AS documents
                    WHERE documents.tenant_id = NEW.tenant_id
                      AND documents.workspace_id = NEW.workspace_id
                      AND documents.id = NEW.tax_invoice_document_id
                      AND documents.source_type = NEW.source_type
                      AND documents.source_id = NEW.source_id
                      AND documents.branch_id IS NEW.branch_id
                      AND documents.payload_hash = NEW.payload_hash
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Tax outbox document linkage is invalid');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_outbox_document_link_immutable
                BEFORE UPDATE ON tax_invoice_outbox
                FOR EACH ROW
                WHEN (OLD.tax_invoice_document_id IS NOT NULL
                      AND OLD.tax_invoice_document_id IS NOT NEW.tax_invoice_document_id)
                  OR (NEW.tax_invoice_document_id IS NOT NULL
                      AND NOT EXISTS (
                        SELECT 1
                        FROM tax_invoice_documents AS documents
                        WHERE documents.tenant_id = NEW.tenant_id
                          AND documents.workspace_id = NEW.workspace_id
                          AND documents.id = NEW.tax_invoice_document_id
                          AND documents.source_type = NEW.source_type
                          AND documents.source_id = NEW.source_id
                          AND documents.branch_id IS NEW.branch_id
                          AND documents.payload_hash = NEW.payload_hash
                      ))
                BEGIN
                    SELECT RAISE(ABORT, 'Tax outbox document linkage is invalid or immutable');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::OUTBOX_DOCUMENT_IMMUTABLE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::OUTBOX_DOCUMENT_SCOPE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DOCUMENT_DELETE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DOCUMENT_UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DOCUMENT_SCOPE_TRIGGER);

        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            if (DB::getDriverName() === 'sqlite') {
                $table->dropForeign([
                    'tenant_id',
                    'workspace_id',
                    'tax_invoice_document_id',
                ]);
            } else {
                $table->dropForeign('tax_outbox_document_fk');
            }
            $table->dropUnique('tax_outbox_document_unique');
            $table->dropColumn('tax_invoice_document_id');
        });

        Schema::dropIfExists('tax_invoice_documents');
    }
};
