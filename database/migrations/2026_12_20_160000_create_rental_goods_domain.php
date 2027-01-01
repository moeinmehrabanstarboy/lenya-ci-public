<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_assets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('created_by');
            $table->string('asset_code', 64);
            $table->string('name', 160);
            $table->string('category', 100);
            $table->string('serial_number', 120)->nullable();
            $table->decimal('daily_rate', 20, 4);
            $table->decimal('late_fee_per_day', 20, 4)->default(0);
            $table->decimal('security_deposit_amount', 20, 4)->default(0);
            $table->char('currency', 3);
            $table->string('status', 20)->default('available');
            $table->string('asset_condition', 24)->default('good');
            $table->string('location', 160)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'rental_assets_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'rental_assets_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('created_by', 'rental_assets_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'rental_assets_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'asset_code'], 'rental_assets_code_unique');
            $table->unique(['tenant_id', 'workspace_id', 'serial_number'], 'rental_assets_serial_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status'], 'rental_assets_branch_status_index');
        });

        Schema::create('rental_bookings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('rental_asset_id');
            $table->unsignedBigInteger('customer_party_id')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->string('customer_name', 180);
            $table->string('customer_phone', 40)->nullable();
            $table->string('customer_email', 190)->nullable();
            $table->date('start_date');
            $table->date('expected_return_date');
            $table->decimal('daily_rate_snapshot', 20, 4);
            $table->decimal('late_fee_per_day_snapshot', 20, 4);
            $table->decimal('security_deposit_snapshot', 20, 4);
            $table->char('currency', 3);
            $table->string('status', 20)->default('confirmed');
            $table->text('notes')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'rental_bookings_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'rental_bookings_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'rental_asset_id'], 'rental_bookings_asset_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('rental_assets')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'customer_party_id'], 'rental_bookings_customer_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign('created_by', 'rental_bookings_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'rental_bookings_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'rental_bookings_idem_unique');
            $table->unique(['tenant_id', 'workspace_id', 'rental_asset_id', 'id'], 'rental_bookings_asset_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'rental_asset_id', 'status', 'start_date', 'expected_return_date'], 'rental_bookings_overlap_index');
        });

        Schema::create('rental_contracts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('rental_asset_id');
            $table->unsignedBigInteger('rental_booking_id');
            $table->unsignedBigInteger('customer_party_id')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->string('contract_number', 64);
            $table->string('customer_name', 180);
            $table->string('customer_phone', 40)->nullable();
            $table->string('customer_email', 190)->nullable();
            $table->date('start_date');
            $table->date('expected_return_date');
            $table->timestamp('handed_over_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->string('handover_condition', 24)->nullable();
            $table->text('handover_notes')->nullable();
            $table->string('return_condition', 24)->nullable();
            $table->text('return_notes')->nullable();
            $table->decimal('daily_rate_snapshot', 20, 4);
            $table->decimal('late_fee_per_day_snapshot', 20, 4);
            $table->decimal('security_deposit_amount', 20, 4);
            $table->decimal('deposit_received_amount', 20, 4)->default(0);
            $table->decimal('deposit_applied_amount', 20, 4)->default(0);
            $table->decimal('deposit_refundable_amount', 20, 4)->default(0);
            $table->unsignedBigInteger('deposit_financial_account_id')->nullable();
            $table->unsignedBigInteger('deposit_ledger_entry_id')->nullable();
            $table->unsignedBigInteger('settlement_ledger_entry_id')->nullable();
            $table->unsignedInteger('rental_days')->default(0);
            $table->unsignedInteger('late_days')->default(0);
            $table->decimal('rent_amount', 20, 4)->default(0);
            $table->decimal('late_fee_amount', 20, 4)->default(0);
            $table->decimal('damage_fee_amount', 20, 4)->default(0);
            $table->decimal('total_charge', 20, 4)->default(0);
            $table->decimal('received_amount', 20, 4)->default(0);
            $table->decimal('outstanding_amount', 20, 4)->default(0);
            $table->char('currency', 3);
            $table->string('status', 20)->default('active');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'rental_contracts_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'rental_contracts_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'rental_asset_id'], 'rental_contracts_asset_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('rental_assets')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'rental_booking_id'], 'rental_contracts_booking_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('rental_bookings')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'customer_party_id'], 'rental_contracts_customer_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign('created_by', 'rental_contracts_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'rental_contracts_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'rental_booking_id'], 'rental_contracts_booking_unique');
            $table->unique(['tenant_id', 'workspace_id', 'contract_number'], 'rental_contracts_number_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'rental_contracts_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'rental_asset_id', 'status', 'start_date', 'expected_return_date'], 'rental_contracts_overlap_index');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status', 'expected_return_date'], 'rental_contracts_branch_status_index');
        });

        Schema::create('rental_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('aggregate_type', 20);
            $table->unsignedBigInteger('aggregate_id');
            $table->unsignedBigInteger('rental_asset_id')->nullable();
            $table->unsignedBigInteger('rental_booking_id')->nullable();
            $table->unsignedBigInteger('rental_contract_id')->nullable();
            $table->unsignedInteger('revision');
            $table->string('event_type', 32);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->json('payload')->nullable();
            $table->char('idempotency_key', 64);
            $table->unsignedBigInteger('actor_id');
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'workspace_id'], 'rental_events_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'rental_events_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'rental_asset_id'], 'rental_events_asset_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('rental_assets')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'rental_booking_id'], 'rental_events_booking_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('rental_bookings')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'rental_contract_id'], 'rental_events_contract_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('rental_contracts')->restrictOnDelete();
            $table->foreign('actor_id', 'rental_events_actor_fk')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'aggregate_type', 'aggregate_id', 'revision'], 'rental_events_revision_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'rental_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'created_at'], 'rental_events_branch_created_index');
        });

        Schema::create('rental_contract_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('rental_contract_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('created_by');
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->text('note')->nullable();
            $table->timestamp('received_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'rental_payments_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'rental_contract_id'], 'rental_payments_contract_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('rental_contracts')->restrictOnDelete();
            $table->foreign('created_by', 'rental_payments_creator_fk')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'rental_payments_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'rental_contract_id', 'received_at'], 'rental_payments_contract_date_index');
        });

        Schema::create('rental_contract_deposit_refunds', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('rental_contract_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('created_by');
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->text('note')->nullable();
            $table->timestamp('refunded_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'rental_refunds_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'rental_contract_id'], 'rental_refunds_contract_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('rental_contracts')->restrictOnDelete();
            $table->foreign('created_by', 'rental_refunds_creator_fk')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'rental_refunds_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'rental_contract_id', 'refunded_at'], 'rental_refunds_contract_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_contract_deposit_refunds');
        Schema::dropIfExists('rental_contract_payments');
        Schema::dropIfExists('rental_events');
        Schema::dropIfExists('rental_contracts');
        Schema::dropIfExists('rental_bookings');
        Schema::dropIfExists('rental_assets');
    }
};
