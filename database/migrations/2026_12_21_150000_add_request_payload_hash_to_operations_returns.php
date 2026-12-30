<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_purchase_returns', function (Blueprint $table): void {
            $table->char('request_payload_hash', 64)->nullable()->after('idempotency_key');
        });

        Schema::table('operations_sales_returns', function (Blueprint $table): void {
            $table->char('request_payload_hash', 64)->nullable()->after('idempotency_key');
        });
    }

    public function down(): void
    {
        Schema::table('operations_sales_returns', function (Blueprint $table): void {
            $table->dropColumn('request_payload_hash');
        });

        Schema::table('operations_purchase_returns', function (Blueprint $table): void {
            $table->dropColumn('request_payload_hash');
        });
    }
};
