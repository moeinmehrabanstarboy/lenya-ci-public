<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_return_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('membership_id');
            $table->unsignedBigInteger('sale_order_id');
            $table->unsignedBigInteger('return_id');
            $table->decimal('returned_amount', 20, 4);
            $table->decimal('net_spend_reduced', 20, 4)->default('0.0000');
            $table->unsignedBigInteger('points_reversed')->default(0);
            $table->unsignedBigInteger('points_restored')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('adjusted_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'loyalty_return_adjustments_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'membership_id'], 'loyalty_return_adjustments_membership_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('loyalty_memberships')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'sale_order_id'], 'loyalty_return_adjustments_sale_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_sales_orders')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'return_id'], 'loyalty_return_adjustments_return_unique');
            $table->index(['tenant_id', 'workspace_id', 'membership_id', 'adjusted_at'], 'loyalty_return_adjustments_history_index');
        });

        Schema::table('sms_messages', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'workspace_id', 'provider_message_id'], 'sms_provider_message_unique');
        });

        Schema::table('api_webhook_endpoints', function (Blueprint $table): void {
            $table->unsignedSmallInteger('max_attempts')->default(6)->after('is_active');
            $table->unsignedSmallInteger('timeout_seconds')->default(10)->after('max_attempts');
        });
    }

    public function down(): void
    {
        Schema::table('api_webhook_endpoints', function (Blueprint $table): void {
            $table->dropColumn(['max_attempts', 'timeout_seconds']);
        });

        Schema::table('sms_messages', function (Blueprint $table): void {
            $table->dropUnique('sms_provider_message_unique');
        });

        Schema::dropIfExists('loyalty_return_adjustments');
    }
};
