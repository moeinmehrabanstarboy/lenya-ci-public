<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growth_campaign_spend_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_spend_id')
                ->constrained('growth_campaign_spends')
                ->restrictOnDelete();
            $table->string('original_name', 255);
            $table->string('stored_path', 500)->unique();
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('description', 500)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['campaign_spend_id', 'created_at'], 'growth_spend_receipts_spend_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('growth_campaign_spend_receipts');
    }
};
