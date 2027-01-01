<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('platform_articles', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 180);
            $table->string('slug', 190)->unique();
            $table->string('excerpt', 320);
            $table->longText('body');
            $table->string('category', 80)->default('عمومی');
            $table->json('tags')->nullable();
            $table->string('cover_image_path')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'published_at']);
            $table->index(['is_featured', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_articles');
    }
};
