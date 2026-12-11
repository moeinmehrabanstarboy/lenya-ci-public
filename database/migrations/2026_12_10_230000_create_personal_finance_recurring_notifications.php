<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL commits DDL independently. If a later statement in this
        // migration previously failed, the unique index may already exist
        // even though Laravel did not record the migration as completed.
        if (! Schema::hasIndex(
            'personal_finance_recurring_occurrences',
            'personal_recurring_occurrences_scope_id_unique',
        )) {
            Schema::table('personal_finance_recurring_occurrences', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', 'id'],
                    'personal_recurring_occurrences_scope_id_unique',
                );
            });
        }

        Schema::create('personal_finance_recurring_notifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('recipient_user_id');
            $table->unsignedBigInteger('rule_id');
            $table->unsignedBigInteger('occurrence_id');
            $table->string('event_key', 50);
            $table->string('title', 180);
            $table->string('message', 500);
            $table->string('idempotency_key', 64);
            $table->timestamp('occurred_at');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign(['tenant_id', 'workspace_id'], 'pfr_notifications_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();
            $table->foreign('recipient_user_id', 'pfr_notifications_recipient_fk')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'rule_id'], 'pfr_notifications_rule_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('personal_finance_recurring_rules')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'occurrence_id'], 'pfr_notifications_occurrence_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('personal_finance_recurring_occurrences')
                ->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'idempotency_key'],
                'pfr_notifications_idempotency_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'recipient_user_id', 'read_at', 'occurred_at'],
                'pfr_notifications_inbox_index',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'occurrence_id', 'occurred_at'],
                'pfr_notifications_occurrence_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_finance_recurring_notifications');

        if (Schema::hasTable('personal_finance_recurring_occurrences')
            && Schema::hasIndex(
                'personal_finance_recurring_occurrences',
                'personal_recurring_occurrences_scope_id_unique',
            )) {
            Schema::table('personal_finance_recurring_occurrences', function (Blueprint $table): void {
                $table->dropUnique('personal_recurring_occurrences_scope_id_unique');
            });
        }
    }
};
