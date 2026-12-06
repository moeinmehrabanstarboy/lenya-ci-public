<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_accounting_documents', function (Blueprint $table): void {
            $table->string('idempotency_key', 100)->nullable();
            $table->char('payload_hash', 64)->nullable();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'proj_documents_idem_unique');
        });
    }

    public function down(): void
    {
        Schema::table('project_accounting_documents', function (Blueprint $table): void {
            $table->dropUnique('proj_documents_idem_unique');
            $table->dropColumn(['idempotency_key', 'payload_hash']);
        });
    }
};
