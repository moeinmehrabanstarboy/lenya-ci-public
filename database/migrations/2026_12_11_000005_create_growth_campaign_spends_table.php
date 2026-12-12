<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growth_campaign_spends', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained('growth_campaigns')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->timestamp('spent_at')->index();
            $table->string('description', 500)->nullable();
            $table->string('reference', 160)->nullable();
            $table->uuid('idempotency_key')->unique();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['campaign_id', 'spent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('growth_campaign_spends');
    }
};
