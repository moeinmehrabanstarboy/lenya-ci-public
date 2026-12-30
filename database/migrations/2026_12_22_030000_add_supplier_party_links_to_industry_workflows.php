<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('industry_workflow_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('linked_supplier_party_id')->nullable()->after('linked_product_id');
            $table->index(
                ['tenant_id', 'workspace_id', 'linked_supplier_party_id'],
                'industry_workflow_items_supplier_link_index',
            );
            $table->foreign(
                ['tenant_id', 'workspace_id', 'linked_supplier_party_id'],
                'industry_workflow_items_supplier_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('operations_parties')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('industry_workflow_items', function (Blueprint $table): void {
            $table->dropForeign('industry_workflow_items_supplier_fk');
            $table->dropIndex('industry_workflow_items_supplier_link_index');
            $table->dropColumn('linked_supplier_party_id');
        });
    }
};
