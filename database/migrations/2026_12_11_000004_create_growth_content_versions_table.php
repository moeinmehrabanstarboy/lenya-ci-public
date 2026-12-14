<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growth_content_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('landing_page_id')->constrained('growth_landing_pages')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->json('snapshot');
            $table->foreignId('editor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('change_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['landing_page_id', 'version_number']);
            $table->index(['landing_page_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('growth_content_versions');
    }
};
