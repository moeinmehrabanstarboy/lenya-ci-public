<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sms_messages', function (Blueprint $table): void {
            $table->timestamp('sending_at')->nullable()->after('sent_at');
        });

        Schema::table('api_webhook_deliveries', function (Blueprint $table): void {
            $table->timestamp('sending_at')->nullable()->after('next_attempt_at');
        });
    }

    public function down(): void
    {
        Schema::table('api_webhook_deliveries', function (Blueprint $table): void {
            $table->dropColumn('sending_at');
        });

        Schema::table('sms_messages', function (Blueprint $table): void {
            $table->dropColumn('sending_at');
        });
    }
};
