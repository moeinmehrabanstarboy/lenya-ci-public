<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_invoice_submission_attempts', function (Blueprint $table): void {
            $table->timestamp('next_inquiry_at')->nullable()->after('next_retry_at');
            $table->index(['status', 'next_inquiry_at'], 'tax_attempt_inquiry_schedule_index');
        });
    }

    public function down(): void
    {
        Schema::table('tax_invoice_submission_attempts', function (Blueprint $table): void {
            $table->dropIndex('tax_attempt_inquiry_schedule_index');
            $table->dropColumn('next_inquiry_at');
        });
    }
};
