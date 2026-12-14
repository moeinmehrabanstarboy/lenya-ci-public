<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_knowledge_sources', function (Blueprint $table): void {
            $table->unsignedTinyInteger('processing_attempts')->default(0);
            $table->timestamp('processing_started_at')->nullable();
            $table->string('processing_error_code', 80)->nullable();
            $table->index(
                ['status', 'processing_started_at', 'id'],
                'ai_knowledge_source_processing_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::table('ai_knowledge_sources', function (Blueprint $table): void {
            $table->dropIndex('ai_knowledge_source_processing_idx');
            $table->dropColumn([
                'processing_attempts',
                'processing_started_at',
                'processing_error_code',
            ]);
        });
    }
};
