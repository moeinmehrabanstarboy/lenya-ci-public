<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_sales_orders', function (Blueprint $table): void {
            $table->decimal('gross_total_amount', 20, 4)->default(0);
            $table->decimal('discount_total_amount', 20, 4)->default(0);
            $table->string('discount_reason', 255)->nullable();
            $table->unsignedInteger('discount_policy_revision')->nullable();
            $table->unsignedTinyInteger('discount_approval_required_level')->default(0);
            $table->unsignedTinyInteger('discount_approval_completed_level')->default(0);
            $table->string('discount_approval_status', 20)->default('not_required');
        });

        DB::table('operations_sales_orders')->update([
            'gross_total_amount' => DB::raw('total_amount'),
        ]);

        Schema::table('operations_sales_order_items', function (Blueprint $table): void {
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('discount_amount', 20, 4)->default(0);
        });

        Schema::table('operations_sales_return_items', function (Blueprint $table): void {
            $table->decimal('discount_amount', 20, 4)->default(0);
        });

        Schema::create('operations_sales_discount_policies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->decimal('max_discount_percent', 5, 2)->default(0);
            $table->decimal('approval_level_1_threshold_percent', 5, 2)->default(0);
            $table->decimal('approval_level_2_threshold_percent', 5, 2)->default(0);
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'ops_sale_discount_policy_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id'],
                'ops_sale_discount_policy_workspace_unique',
            );
        });

        Schema::create('operations_sales_order_discount_approvals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('sale_order_id');
            $table->unsignedTinyInteger('approval_level');
            $table->unsignedBigInteger('approved_by');
            $table->string('reason', 255);
            $table->timestamp('approved_at');
            $table->timestamp('created_at')->useCurrent();

            $table->foreign(['tenant_id', 'workspace_id', 'sale_order_id'], 'ops_sale_discount_approval_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_sales_orders')
                ->restrictOnDelete();
            $table->foreign('approved_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'sale_order_id', 'approval_level'],
                'ops_sale_discount_approval_level_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'approved_by', 'approved_at'],
                'ops_sale_discount_approval_actor_index',
            );
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sale_discount_approvals_no_update
BEFORE UPDATE ON operations_sales_order_discount_approvals
BEGIN
    SELECT RAISE(ABORT, 'sales discount approvals are immutable');
END;
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sale_discount_approvals_no_delete
BEFORE DELETE ON operations_sales_order_discount_approvals
BEGIN
    SELECT RAISE(ABORT, 'sales discount approvals are immutable');
END;
SQL);
        } elseif (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sale_discount_approvals_no_update
BEFORE UPDATE ON operations_sales_order_discount_approvals
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'sales discount approvals are immutable'
SQL);
            DB::unprepared(<<<'SQL'
CREATE TRIGGER ops_sale_discount_approvals_no_delete
BEFORE DELETE ON operations_sales_order_discount_approvals
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'sales discount approvals are immutable'
SQL);
        }
    }

    public function down(): void
    {
        $hasPolicy = DB::table('operations_sales_discount_policies')->exists();
        $hasApprovals = DB::table('operations_sales_order_discount_approvals')->exists();
        $hasDiscountedOrders = DB::table('operations_sales_orders')
            ->where('discount_total_amount', '>', 0)
            ->orWhere('discount_approval_required_level', '>', 0)
            ->exists();
        $hasDiscountedReturns = DB::table('operations_sales_return_items')
            ->where('discount_amount', '>', 0)
            ->exists();

        if ($hasPolicy || $hasApprovals || $hasDiscountedOrders || $hasDiscountedReturns) {
            throw new RuntimeException(
                'Sales discount policies, approvals and financial discount snapshots are retained records; migrate them before rolling back this migration.',
            );
        }

        if (DB::getDriverName() === 'sqlite' || DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS ops_sale_discount_approvals_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS ops_sale_discount_approvals_no_delete');
        }

        Schema::dropIfExists('operations_sales_order_discount_approvals');
        Schema::dropIfExists('operations_sales_discount_policies');

        Schema::table('operations_sales_return_items', function (Blueprint $table): void {
            $table->dropColumn('discount_amount');
        });
        Schema::table('operations_sales_order_items', function (Blueprint $table): void {
            $table->dropColumn(['discount_percent', 'discount_amount']);
        });
        Schema::table('operations_sales_orders', function (Blueprint $table): void {
            $table->dropColumn([
                'gross_total_amount',
                'discount_total_amount',
                'discount_reason',
                'discount_policy_revision',
                'discount_approval_required_level',
                'discount_approval_completed_level',
                'discount_approval_status',
            ]);
        });
    }
};
