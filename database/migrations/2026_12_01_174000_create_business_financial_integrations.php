<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations_purchase_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('purchase_order_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('ledger_entry_id');
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamp('paid_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'purchase_order_id'], 'ops_purchase_payments_order_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_purchase_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'ops_purchase_payments_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'category_id'], 'ops_purchase_payments_category_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_categories')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'ops_purchase_payments_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_purchase_payments_idempotency_unique');
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'ops_purchase_payments_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'purchase_order_id', 'paid_at'], 'ops_purchase_payments_order_date_index');
        });

        Schema::create('restaurant_order_settlements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('ledger_entry_id');
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('settled_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'order_id'], 'restaurant_settlements_order_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('restaurant_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'restaurant_settlements_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'category_id'], 'restaurant_settlements_category_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_categories')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'restaurant_settlements_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'order_id'], 'restaurant_settlements_order_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'restaurant_settlements_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'settled_at'], 'restaurant_settlements_branch_date_index');
        });

        Schema::create('gaming_tariffs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->string('device_type', 40);
            $table->decimal('rate_amount', 20, 4);
            $table->char('currency', 3);
            $table->unsignedSmallInteger('billing_unit_minutes');
            $table->unsignedSmallInteger('minimum_units')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'gaming_tariffs_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'gaming_tariffs_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'gaming_tariffs_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'code'], 'gaming_tariffs_code_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'device_type', 'is_active'], 'gaming_tariffs_lookup_index');
        });

        Schema::table('gaming_sessions', function (Blueprint $table): void {
            $table->unsignedBigInteger('tariff_id')->nullable()->after('station_id');
            $table->decimal('rate_snapshot', 20, 4)->nullable();
            $table->char('currency_snapshot', 3)->nullable();
            $table->unsignedSmallInteger('billing_unit_minutes_snapshot')->nullable();
            $table->unsignedSmallInteger('minimum_units_snapshot')->nullable();
            $table->decimal('charge_amount', 20, 4)->nullable();
            $table->foreign(['tenant_id', 'workspace_id', 'tariff_id'], 'gaming_sessions_tariff_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('gaming_tariffs')->restrictOnDelete();
        });

        Schema::create('gaming_session_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('session_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('ledger_entry_id');
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('paid_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'session_id'], 'gaming_session_payments_session_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_sessions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'gaming_session_payments_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'category_id'], 'gaming_session_payments_category_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_categories')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'gaming_session_payments_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'session_id'], 'gaming_session_payments_session_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'gaming_session_payments_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gaming_session_payments');
        Schema::table('gaming_sessions', function (Blueprint $table): void {
            $table->dropForeign('gaming_sessions_tariff_fk');
            $table->dropColumn([
                'tariff_id',
                'rate_snapshot',
                'currency_snapshot',
                'billing_unit_minutes_snapshot',
                'minimum_units_snapshot',
                'charge_amount',
            ]);
        });
        Schema::dropIfExists('gaming_tariffs');
        Schema::dropIfExists('restaurant_order_settlements');
        Schema::dropIfExists('operations_purchase_payments');
    }
};
