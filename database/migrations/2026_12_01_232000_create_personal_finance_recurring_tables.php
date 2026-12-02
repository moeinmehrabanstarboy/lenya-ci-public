<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_finance_recurring_rules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('title', 180);
            $table->string('type', 20);
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('cadence', 20);
            $table->date('start_date');
            $table->date('next_due_date');
            $table->date('end_date')->nullable();
            $table->string('timezone', 64);
            $table->unsignedBigInteger('financial_account_id')->nullable();
            $table->unsignedBigInteger('destination_account_id')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('description', 255)->nullable();
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('revision')->default(1);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'personal_recurring_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'personal_recurring_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'destination_account_id'], 'personal_recurring_destination_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'category_id'], 'personal_recurring_category_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_categories')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'personal_recurring_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'personal_recurring_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'next_due_date'], 'personal_recurring_due_index');
        });

        Schema::create('personal_finance_recurring_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('rule_id');
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('event_key', 40);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->date('due_date')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'rule_id'], 'personal_recurring_events_rule_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('personal_finance_recurring_rules')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'personal_recurring_events_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'rule_id', 'occurred_at'], 'personal_recurring_events_timeline_index');
        });

        Schema::create('personal_finance_recurring_occurrences', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('rule_id');
            $table->date('due_date');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('revision')->default(1);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'rule_id'], 'personal_recurring_occurrences_rule_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('personal_finance_recurring_rules')->restrictOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'rule_id', 'due_date'], 'personal_recurring_occurrence_date_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'personal_recurring_occurrence_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'due_date'], 'personal_recurring_occurrence_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_finance_recurring_occurrences');
        Schema::dropIfExists('personal_finance_recurring_events');
        Schema::dropIfExists('personal_finance_recurring_rules');
    }
};
