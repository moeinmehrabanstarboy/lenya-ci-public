<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_delivery_reports', function (Blueprint $table): void {
            $table->id();
            $table->string('provider_message_id', 120)->unique('sms_delivery_reports_provider_id_unique');
            $table->string('status', 20);
            $table->unsignedSmallInteger('provider_status_code')->nullable();
            $table->timestamp('received_at');
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
            $table->index('received_at', 'sms_delivery_reports_received_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_delivery_reports');
    }
};
