<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'tax_outbox_assignment_profile_unique';

    public function up(): void
    {
        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'tax_profile_id', 'id'],
                self::INDEX,
            );
        });
    }

    public function down(): void
    {
        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            $table->dropUnique(self::INDEX);
        });
    }
};
