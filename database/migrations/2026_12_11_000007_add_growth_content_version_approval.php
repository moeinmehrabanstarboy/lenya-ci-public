<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('growth_content_versions', function (Blueprint $table): void {
            $table->string('review_status', 24)->default('approved')->index();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->index(['landing_page_id', 'review_status', 'created_at'], 'growth_content_versions_review_idx');
        });
    }

    public function down(): void
    {
        Schema::table('growth_content_versions', function (Blueprint $table): void {
            $table->dropIndex('growth_content_versions_review_idx');
            $table->dropConstrainedForeignId('submitted_by');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn([
                'review_status',
                'submitted_at',
                'reviewed_at',
                'review_note',
            ]);
        });
    }
};
