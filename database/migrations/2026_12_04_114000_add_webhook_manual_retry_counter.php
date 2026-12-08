<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_webhook_deliveries', function (Blueprint $table): void {
            $table->unsignedSmallInteger('manual_retry_count')->default(0)->after('attempts');
        });
    }

    public function down(): void
    {
        Schema::table('api_webhook_deliveries', function (Blueprint $table): void {
            $table->dropColumn('manual_retry_count');
        });
    }
};
