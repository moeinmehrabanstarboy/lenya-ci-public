<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('docs_article_feedback', function (Blueprint $table): void {
            $table->id();
            $table->string('article_slug', 120);
            $table->char('session_fingerprint', 64);
            $table->boolean('helpful');
            $table->timestamps();

            $table->unique(
                ['article_slug', 'session_fingerprint'],
                'docs_feedback_article_session_unique',
            );
            $table->index(['article_slug', 'helpful'], 'docs_feedback_article_vote_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('docs_article_feedback');
    }
};
