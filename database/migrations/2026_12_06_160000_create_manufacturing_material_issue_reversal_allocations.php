<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'mfg_issue_reverse_allocs_immutable_update';

    private const DELETE_TRIGGER = 'mfg_issue_reverse_allocs_immutable_delete';

    private function addImmutableTriggers(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared('CREATE TRIGGER '.self::UPDATE_TRIGGER." BEFORE UPDATE ON manufacturing_material_issue_reversal_allocations FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Manufacturing issue reversal allocations are immutable'; END");
            DB::unprepared('CREATE TRIGGER '.self::DELETE_TRIGGER." BEFORE DELETE ON manufacturing_material_issue_reversal_allocations FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Manufacturing issue reversal allocations are immutable'; END");
        }

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
            DB::unprepared('CREATE TRIGGER '.self::UPDATE_TRIGGER." BEFORE UPDATE ON manufacturing_material_issue_reversal_allocations FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Manufacturing issue reversal allocations are immutable'); END");
            DB::unprepared('CREATE TRIGGER '.self::DELETE_TRIGGER." BEFORE DELETE ON manufacturing_material_issue_reversal_allocations FOR EACH ROW BEGIN SELECT RAISE(ABORT, 'Manufacturing issue reversal allocations are immutable'); END");
        }
    }

    public function up(): void
    {
        Schema::create('manufacturing_material_issue_reversal_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('wip_reversal_id');
            $table->unsignedBigInteger('source_allocation_id');
            $table->unsignedBigInteger('reservation_id');
            $table->decimal('quantity', 20, 4);
            $table->decimal('scrap_quantity', 20, 4)->default('0.0000');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'mfg_issue_rev_alloc_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'wip_reversal_id'], 'mfg_issue_rev_alloc_reversal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_wip_reversals')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'source_allocation_id'], 'mfg_issue_rev_alloc_source_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_material_issue_reservation_allocations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'reservation_id'], 'mfg_issue_rev_alloc_reservation_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('manufacturing_material_reservations')->restrictOnDelete();
            $table->foreign('created_by', 'mfg_issue_rev_alloc_created_by_fk')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'mfg_issue_rev_alloc_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'wip_reversal_id', 'source_allocation_id'], 'mfg_issue_rev_alloc_source_unique');
            $table->index(['tenant_id', 'workspace_id', 'reservation_id'], 'mfg_issue_rev_alloc_reservation_index');
        });

        $this->addImmutableTriggers();
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
            DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        }

        Schema::dropIfExists('manufacturing_material_issue_reversal_allocations');
    }
};
