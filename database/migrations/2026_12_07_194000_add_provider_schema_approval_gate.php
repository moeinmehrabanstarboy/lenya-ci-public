<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            $table->timestamp('provider_schema_verified_at')->nullable()->after('provider_confirmation_reference_id');
            $table->index(['status', 'provider_schema_verified_at'], 'tax_outbox_provider_schema_ready_index');
        });
    }

    public function down(): void
    {
        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            $table->dropIndex('tax_outbox_provider_schema_ready_index');
            $table->dropColumn('provider_schema_verified_at');
        });
    }
};
