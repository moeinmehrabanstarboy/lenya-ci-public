<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_accounting_contract_guarantees', function (Blueprint $table): void {
            $table->unsignedBigInteger('document_id')->nullable()->after('contract_revision_id');
            $table->index(
                ['tenant_id', 'workspace_id', 'document_id'],
                'proj_guarantees_document_index',
            );
            $table->foreign(
                ['tenant_id', 'workspace_id', 'document_id'],
                'proj_guarantees_document_fk',
            )->references(['tenant_id', 'workspace_id', 'id'])
                ->on('project_accounting_documents')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('project_accounting_contract_guarantees', function (Blueprint $table): void {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->dropForeign(['tenant_id', 'workspace_id', 'document_id']);
            } else {
                $table->dropForeign('proj_guarantees_document_fk');
            }
            $table->dropIndex('proj_guarantees_document_index');
            $table->dropColumn('document_id');
        });
    }
};
