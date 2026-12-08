<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            $table->char('provider_tax_id', 22)->nullable()->after('provider_schema_verified_at');
            $table->unique(['tenant_id', 'provider_tax_id'], 'tax_outbox_provider_tax_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            $table->dropUnique('tax_outbox_provider_tax_id_unique');
            $table->dropColumn('provider_tax_id');
        });
    }
};
