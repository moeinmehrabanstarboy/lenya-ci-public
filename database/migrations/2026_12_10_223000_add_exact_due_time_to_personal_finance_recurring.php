<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_finance_recurring_rules', function (Blueprint $table): void {
            $table->time('due_time')->default('00:00:00')->after('next_due_date');
            $table->index(
                ['tenant_id', 'workspace_id', 'status', 'next_due_date', 'due_time'],
                'personal_recurring_due_time_index',
            );
        });

        Schema::table('personal_finance_recurring_occurrences', function (Blueprint $table): void {
            $table->time('due_time')->default('00:00:00')->after('due_date');
        });

        Schema::table('personal_finance_recurring_events', function (Blueprint $table): void {
            $table->time('due_time')->nullable()->after('due_date');
        });
    }

    public function down(): void
    {
        Schema::table('personal_finance_recurring_events', function (Blueprint $table): void {
            $table->dropColumn('due_time');
        });

        Schema::table('personal_finance_recurring_occurrences', function (Blueprint $table): void {
            $table->dropColumn('due_time');
        });

        Schema::table('personal_finance_recurring_rules', function (Blueprint $table): void {
            $table->dropIndex('personal_recurring_due_time_index');
            $table->dropColumn('due_time');
        });
    }
};
