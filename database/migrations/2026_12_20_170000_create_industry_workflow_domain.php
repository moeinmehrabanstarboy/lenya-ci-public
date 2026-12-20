<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('industry_workflow_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('domain_key', 64);
            $table->string('record_type', 64);
            $table->string('reference', 40);
            $table->string('title', 180);
            $table->string('contact_name', 180)->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->date('due_on')->nullable();
            $table->decimal('quantity', 20, 4)->nullable();
            $table->string('unit', 24)->nullable();
            $table->decimal('amount', 20, 4)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('status', 32);
            $table->json('details')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'industry_workflow_items_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'industry_workflow_items_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('created_by', 'industry_workflow_items_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by', 'industry_workflow_items_updater_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'industry_workflow_items_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'industry_workflow_items_idempotency_unique');
            $table->unique(['tenant_id', 'workspace_id', 'domain_key', 'record_type', 'reference'], 'industry_workflow_items_reference_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'domain_key', 'status'], 'industry_workflow_items_branch_status_index');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'domain_key', 'updated_at'], 'industry_workflow_items_branch_updated_index');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'domain_key', 'record_type', 'scheduled_at', 'status'], 'industry_workflow_items_schedule_index');
        });

        Schema::create('industry_workflow_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('item_id');
            $table->unsignedInteger('revision');
            $table->string('event_type', 32);
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->unsignedBigInteger('actor_id');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'item_id'], 'industry_workflow_events_item_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('industry_workflow_items')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'industry_workflow_events_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('actor_id', 'industry_workflow_events_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'item_id', 'revision'], 'industry_workflow_events_revision_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'industry_workflow_events_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'created_at'], 'industry_workflow_events_branch_created_index');
        });

        $this->createImmutableEventTriggers();
    }

    public function down(): void
    {
        $this->dropImmutableEventTriggers();

        Schema::dropIfExists('industry_workflow_events');
        Schema::dropIfExists('industry_workflow_items');
    }

    private function createImmutableEventTriggers(): void
    {
        $this->dropImmutableEventTriggers();

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER industry_workflow_events_immutable_update
                BEFORE UPDATE ON industry_workflow_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Industry workflow events are immutable';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER industry_workflow_events_immutable_delete
                BEFORE DELETE ON industry_workflow_events
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Industry workflow events cannot be deleted';
                END
            SQL);
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER industry_workflow_events_immutable_update
                BEFORE UPDATE ON industry_workflow_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Industry workflow events are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER industry_workflow_events_immutable_delete
                BEFORE DELETE ON industry_workflow_events
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Industry workflow events cannot be deleted');
                END
            SQL);
        }
    }

    private function dropImmutableEventTriggers(): void
    {
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS industry_workflow_events_immutable_update');
            DB::unprepared('DROP TRIGGER IF EXISTS industry_workflow_events_immutable_delete');
        }
    }
};
