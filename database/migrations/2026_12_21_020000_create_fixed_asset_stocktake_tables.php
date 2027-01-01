<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_asset_stocktakes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('created_by');
            $table->string('title', 160);
            $table->string('status', 20)->default('in_progress');
            $table->unsignedInteger('asset_count')->default(0);
            $table->unsignedInteger('counted_count')->default(0);
            $table->unsignedInteger('found_count')->default(0);
            $table->unsignedInteger('missing_count')->default(0);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fixed_asset_stocktakes_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fixed_asset_stocktakes_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('created_by', 'fixed_asset_stocktakes_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fixed_asset_stocktakes_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status'], 'fixed_asset_stocktakes_branch_status_index');
            $table->index(['tenant_id', 'workspace_id', 'started_at'], 'fixed_asset_stocktakes_started_index');
        });

        Schema::create('fixed_asset_stocktake_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('stocktake_id');
            $table->unsignedBigInteger('fixed_asset_id');
            $table->string('asset_code_snapshot', 64);
            $table->string('asset_name_snapshot', 160);
            $table->string('recorded_status_snapshot', 20);
            $table->string('result', 16)->default('pending');
            $table->string('observed_condition', 20)->nullable();
            $table->string('observed_location', 160)->nullable();
            $table->unsignedBigInteger('observed_custodian_user_id')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('counted_by')->nullable();
            $table->timestamp('counted_at')->nullable();
            $table->string('resolution_status', 16)->default('not_required');
            $table->string('resolution_action', 48)->nullable();
            $table->string('resolution_reference', 150)->nullable();
            $table->text('resolution_note')->nullable();
            $table->unsignedInteger('resolution_revision')->default(0);
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'stocktake_id'], 'fixed_asset_stocktake_items_session_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('fixed_asset_stocktakes')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'fixed_asset_id'], 'fixed_asset_stocktake_items_asset_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('fixed_assets')->restrictOnDelete();
            $table->foreign('observed_custodian_user_id', 'fixed_asset_stocktake_items_custodian_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('counted_by', 'fixed_asset_stocktake_items_counter_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('resolved_by', 'fixed_asset_stocktake_items_resolver_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'stocktake_id', 'fixed_asset_id'], 'fixed_asset_stocktake_item_asset_unique');
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fixed_asset_stocktake_items_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'stocktake_id', 'result'], 'fixed_asset_stocktake_items_result_index');
        });

        Schema::create('fixed_asset_stocktake_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('stocktake_id');
            $table->unsignedInteger('revision');
            $table->string('event_type', 32);
            $table->json('payload')->nullable();
            $table->char('idempotency_key', 64);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'workspace_id', 'stocktake_id'], 'fixed_asset_stocktake_events_session_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('fixed_asset_stocktakes')->restrictOnDelete();
            $table->foreign('actor_id', 'fixed_asset_stocktake_events_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'stocktake_id', 'revision'], 'fixed_asset_stocktake_events_revision_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'fixed_asset_stocktake_events_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'stocktake_id', 'created_at'], 'fixed_asset_stocktake_events_session_date_index');
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER fixed_asset_stocktake_events_no_update BEFORE UPDATE ON fixed_asset_stocktake_events BEGIN SELECT RAISE(ABORT, 'Fixed asset stocktake events are immutable'); END");
            DB::unprepared("CREATE TRIGGER fixed_asset_stocktake_events_no_delete BEFORE DELETE ON fixed_asset_stocktake_events BEGIN SELECT RAISE(ABORT, 'Fixed asset stocktake events are immutable'); END");
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER fixed_asset_stocktake_events_no_update BEFORE UPDATE ON fixed_asset_stocktake_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Fixed asset stocktake events are immutable'");
            DB::unprepared("CREATE TRIGGER fixed_asset_stocktake_events_no_delete BEFORE DELETE ON fixed_asset_stocktake_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Fixed asset stocktake events are immutable'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite' || DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS fixed_asset_stocktake_events_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS fixed_asset_stocktake_events_no_delete');
        }

        Schema::dropIfExists('fixed_asset_stocktake_events');
        Schema::dropIfExists('fixed_asset_stocktake_items');
        Schema::dropIfExists('fixed_asset_stocktakes');
    }
};
