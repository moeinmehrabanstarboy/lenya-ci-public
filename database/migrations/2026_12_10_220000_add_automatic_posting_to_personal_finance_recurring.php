<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_finance_recurring_rules', function (Blueprint $table): void {
            $table->boolean('automatic_posting_enabled')->default(false)->after('status');
            $table->timestamp('automatic_posting_consented_at')->nullable()->after('automatic_posting_enabled');
            $table->unsignedBigInteger('automatic_posting_consented_by')->nullable()->after('automatic_posting_consented_at');
            $table->foreign('automatic_posting_consented_by', 'personal_recurring_consent_user_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->index(
                ['tenant_id', 'workspace_id', 'automatic_posting_enabled', 'status', 'next_due_date'],
                'personal_recurring_auto_due_index',
            );
        });

        Schema::table('personal_finance_recurring_occurrences', function (Blueprint $table): void {
            $table->unsignedBigInteger('ledger_entry_id')->nullable()->after('note');
            $table->string('posting_status', 24)->default('not_applicable')->after('ledger_entry_id');
            $table->unsignedSmallInteger('posting_attempts')->default(0)->after('posting_status');
            $table->string('posting_idempotency_key', 64)->nullable()->after('posting_attempts');
            $table->timestamp('next_posting_attempt_at')->nullable()->after('posting_idempotency_key');
            $table->string('last_posting_error', 500)->nullable()->after('next_posting_attempt_at');
            $table->timestamp('posted_at')->nullable()->after('last_posting_error');

            $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'personal_recurring_ledger_entry_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'posting_idempotency_key'],
                'personal_recurring_posting_idem_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'posting_status', 'next_posting_attempt_at'],
                'personal_recurring_posting_retry_index',
            );
        });
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        Schema::table('personal_finance_recurring_occurrences', function (Blueprint $table) use ($driver): void {
            if ($driver === 'sqlite') {
                $table->dropForeign(['tenant_id', 'workspace_id', 'ledger_entry_id']);
            } else {
                $table->dropForeign('personal_recurring_ledger_entry_fk');
            }
            $table->dropUnique('personal_recurring_posting_idem_unique');
            $table->dropIndex('personal_recurring_posting_retry_index');
            $table->dropColumn([
                'ledger_entry_id',
                'posting_status',
                'posting_attempts',
                'posting_idempotency_key',
                'next_posting_attempt_at',
                'last_posting_error',
                'posted_at',
            ]);
        });

        Schema::table('personal_finance_recurring_rules', function (Blueprint $table) use ($driver): void {
            if ($driver === 'sqlite') {
                $table->dropForeign(['automatic_posting_consented_by']);
            } else {
                $table->dropForeign('personal_recurring_consent_user_fk');
            }
            $table->dropIndex('personal_recurring_auto_due_index');
            $table->dropColumn([
                'automatic_posting_enabled',
                'automatic_posting_consented_at',
                'automatic_posting_consented_by',
            ]);
        });
    }
};
