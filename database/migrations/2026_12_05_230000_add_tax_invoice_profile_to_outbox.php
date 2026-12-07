<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            $table->unsignedBigInteger('tax_profile_id')->nullable()->after('branch_id');

            $table->foreign(
                ['tenant_id', 'workspace_id', 'tax_profile_id'],
                'tax_outbox_profile_scope_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('tax_invoice_profiles')
                ->restrictOnDelete();

            $table->index(
                ['tenant_id', 'workspace_id', 'tax_profile_id'],
                'tax_outbox_profile_scope_index',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'tax_profile_id', 'id'],
                'tax_outbox_assignment_profile_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            $table->dropForeign('tax_outbox_profile_scope_fk');
            $table->dropUnique('tax_outbox_assignment_profile_unique');
            $table->dropIndex('tax_outbox_profile_scope_index');
            $table->dropColumn('tax_profile_id');
        });
    }
};
