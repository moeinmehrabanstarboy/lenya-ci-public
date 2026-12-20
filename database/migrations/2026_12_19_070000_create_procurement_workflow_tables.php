<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('financial_budgets', 'financial_budgets_procurement_scope_unique')) {
            Schema::table('financial_budgets', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', 'id'],
                    'financial_budgets_procurement_scope_unique',
                );
            });
        }

        Schema::create('procurement_approval_policies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedInteger('version');
            $table->json('approval_steps');
            $table->boolean('require_budget')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'workspace_id'], 'procurement_policies_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign('created_by', 'procurement_policies_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'version'],
                'procurement_policies_version_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'is_active', 'version'],
                'procurement_policies_active_index',
            );
        });

        Schema::create('procurement_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('budget_id')->nullable();
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('purchase_order_id')->nullable();
            $table->unsignedBigInteger('selected_quote_id')->nullable();
            $table->string('request_number', 72);
            $table->string('status', 24)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('approval_policy_version')->nullable();
            $table->unsignedInteger('approval_round')->default(0);
            $table->date('required_by');
            $table->char('currency', 3);
            $table->string('department', 120)->nullable();
            $table->string('purpose', 180);
            $table->text('justification');
            $table->decimal('estimated_total', 20, 4)->default(0);
            $table->string('idempotency_key', 100)->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'procurement_requests_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'branch_id'],
                'procurement_requests_branch_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'warehouse_id'],
                'procurement_requests_warehouse_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_warehouses')->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'budget_id'],
                'procurement_requests_budget_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_budgets')->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'purchase_order_id'],
                'procurement_requests_purchase_order_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_orders')->restrictOnDelete();
            $table->foreign('requested_by', 'procurement_requests_requester_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'id'],
                'procurement_requests_scope_id_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'request_number'],
                'procurement_requests_number_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'idempotency_key'],
                'procurement_requests_idempotency_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'status', 'created_at'],
                'procurement_requests_status_index',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'branch_id', 'required_by'],
                'procurement_requests_branch_date_index',
            );
        });

        Schema::create('procurement_request_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('procurement_request_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('unit_id');
            $table->decimal('quantity', 20, 4);
            $table->decimal('estimated_unit_price', 20, 4);
            $table->decimal('stock_on_hand_snapshot', 20, 4)->default(0);
            $table->decimal('stock_reserved_snapshot', 20, 4)->default(0);
            $table->timestamp('stock_checked_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'procurement_request_id'],
                'procurement_request_items_request_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('procurement_requests')
                ->cascadeOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'product_id'],
                'procurement_request_items_product_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'unit_id'],
                'procurement_request_items_unit_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_units')->restrictOnDelete();
            $table->index(
                ['tenant_id', 'workspace_id', 'procurement_request_id'],
                'procurement_request_items_request_index',
            );
        });

        Schema::create('procurement_approval_steps', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('procurement_request_id');
            $table->unsignedInteger('approval_round');
            $table->unsignedInteger('sequence');
            $table->string('role_key', 80);
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'procurement_request_id'],
                'procurement_approval_steps_request_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('procurement_requests')
                ->cascadeOnDelete();
            $table->foreign('decided_by', 'procurement_approval_steps_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'procurement_request_id', 'approval_round', 'sequence'],
                'procurement_approval_steps_sequence_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'status', 'role_key'],
                'procurement_approval_steps_pending_index',
            );
        });

        Schema::create('procurement_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('procurement_request_id');
            $table->string('event_type', 40);
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->json('payload')->nullable();
            $table->string('idempotency_key', 100);
            $table->unsignedBigInteger('actor_id');
            $table->timestamp('created_at');

            $table->foreign(
                ['tenant_id', 'workspace_id', 'procurement_request_id'],
                'procurement_events_request_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('procurement_requests')
                ->restrictOnDelete();
            $table->foreign('actor_id', 'procurement_events_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'idempotency_key'],
                'procurement_events_idempotency_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'procurement_request_id', 'created_at'],
                'procurement_events_history_index',
            );
        });

        Schema::create('procurement_supplier_quotes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('procurement_request_id');
            $table->unsignedBigInteger('supplier_party_id');
            $table->string('quote_reference', 100);
            $table->char('currency', 3);
            $table->date('valid_until');
            $table->unsignedSmallInteger('delivery_lead_days')->nullable();
            $table->decimal('total_amount', 20, 4)->default(0);
            $table->decimal('price_score', 5, 2)->nullable();
            $table->decimal('quality_score', 5, 2)->nullable();
            $table->decimal('delivery_score', 5, 2)->nullable();
            $table->string('status', 20)->default('submitted');
            $table->unsignedBigInteger('evaluated_by')->nullable();
            $table->text('evaluation_notes')->nullable();
            $table->string('award_reason', 500)->nullable();
            $table->timestamp('awarded_at')->nullable();
            $table->timestamps();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'procurement_request_id'],
                'procurement_quotes_request_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('procurement_requests')
                ->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'supplier_party_id'],
                'procurement_quotes_supplier_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign('evaluated_by', 'procurement_quotes_evaluator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'id'],
                'procurement_quotes_scope_id_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'procurement_request_id', 'supplier_party_id', 'quote_reference'],
                'procurement_quotes_supplier_reference_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'procurement_request_id', 'status'],
                'procurement_quotes_request_status_index',
            );
        });

        Schema::create('procurement_supplier_quote_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('quote_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('unit_id');
            $table->decimal('quantity', 20, 4);
            $table->decimal('unit_price', 20, 4);
            $table->decimal('line_total', 20, 4);
            $table->timestamps();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'quote_id'],
                'procurement_quote_items_quote_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('procurement_supplier_quotes')
                ->cascadeOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'product_id'],
                'procurement_quote_items_product_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'unit_id'],
                'procurement_quote_items_unit_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_units')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'quote_id', 'product_id'],
                'procurement_quote_items_product_unique',
            );
        });

        Schema::table('procurement_requests', function (Blueprint $table): void {
            $table->foreign(
                ['tenant_id', 'workspace_id', 'selected_quote_id'],
                'procurement_requests_selected_quote_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('procurement_supplier_quotes')
                ->restrictOnDelete();
        });

        Schema::create('procurement_budget_commitments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('procurement_request_id');
            $table->unsignedBigInteger('budget_id');
            $table->unsignedBigInteger('purchase_order_id')->nullable();
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('status', 20)->default('held');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('released_by')->nullable();
            $table->string('release_reason', 500)->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'procurement_request_id'],
                'procurement_commitments_request_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('procurement_requests')
                ->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'budget_id'],
                'procurement_commitments_budget_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_budgets')->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'purchase_order_id'],
                'procurement_commitments_purchase_order_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_orders')->restrictOnDelete();
            $table->foreign('created_by', 'procurement_commitments_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('released_by', 'procurement_commitments_releaser_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'procurement_request_id'],
                'procurement_commitments_request_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'budget_id', 'status'],
                'procurement_commitments_budget_status_index',
            );
        });
    }

    public function down(): void
    {
        // The request and quote tables reference each other. Temporarily disable FK
        // enforcement while rolling back this isolated schema unit on SQLite/MySQL.
        Schema::disableForeignKeyConstraints();

        try {
            Schema::dropIfExists('procurement_budget_commitments');
            Schema::dropIfExists('procurement_supplier_quote_items');
            Schema::dropIfExists('procurement_events');
            Schema::dropIfExists('procurement_approval_steps');
            Schema::dropIfExists('procurement_request_items');
            Schema::dropIfExists('procurement_requests');
            Schema::dropIfExists('procurement_supplier_quotes');
            Schema::dropIfExists('procurement_approval_policies');

            if (Schema::hasIndex('financial_budgets', 'financial_budgets_procurement_scope_unique')) {
                Schema::table('financial_budgets', function (Blueprint $table): void {
                    $table->dropUnique('financial_budgets_procurement_scope_unique');
                });
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};
