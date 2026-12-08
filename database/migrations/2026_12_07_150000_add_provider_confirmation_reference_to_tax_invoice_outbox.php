<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'tax_outbox_confirmation_reference_index';

    public function up(): void
    {
        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            $table->uuid('provider_confirmation_reference_id')
                ->nullable()
                ->after('provider_tracking_id');

            $table->index(
                ['tenant_id', 'workspace_id', 'provider_confirmation_reference_id'],
                self::INDEX,
            );
        });
    }

    public function down(): void
    {
        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            $table->dropIndex(self::INDEX);
            $table->dropColumn('provider_confirmation_reference_id');
        });
    }
};
