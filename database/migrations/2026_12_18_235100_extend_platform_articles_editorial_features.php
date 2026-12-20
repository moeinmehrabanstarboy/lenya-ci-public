<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('platform_articles', function (Blueprint $table): void {
            $table->foreignId('cover_media_asset_id')
                ->nullable()
                ->after('cover_image_path')
                ->constrained('growth_media_assets')
                ->nullOnDelete();
            $table->string('cover_alt_text', 180)->nullable();
            $table->string('cover_caption', 1000)->nullable();
            $table->string('seo_title', 180)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->string('social_title', 180)->nullable();
            $table->string('social_description', 320)->nullable();
            $table->string('canonical_url', 1000)->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('platform_article_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('article_id')->constrained('platform_articles')->cascadeOnDelete();
            $table->unsignedInteger('revision_number');
            $table->json('snapshot');
            $table->foreignId('editor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['article_id', 'revision_number']);
            $table->index(['article_id', 'created_at']);
        });

        Schema::create('platform_article_revision_media', function (Blueprint $table): void {
            $table->foreignId('revision_id')
                ->constrained('platform_article_revisions')
                ->cascadeOnDelete();
            $table->foreignId('media_asset_id')
                ->constrained('growth_media_assets')
                ->restrictOnDelete();
            $table->primary(['revision_id', 'media_asset_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_article_revision_media');
        Schema::dropIfExists('platform_article_revisions');

        Schema::table('platform_articles', function (Blueprint $table): void {
            $table->dropForeign(['cover_media_asset_id']);
            $table->dropIndex(['status', 'scheduled_at']);
            $table->dropColumn([
                'cover_media_asset_id',
                'cover_alt_text',
                'cover_caption',
                'seo_title',
                'seo_description',
                'social_title',
                'social_description',
                'canonical_url',
                'scheduled_at',
            ]);
        });
    }
};
