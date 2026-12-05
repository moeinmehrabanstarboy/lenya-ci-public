<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_accounting_contract_guarantees', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('contract_id');
            $table->unsignedBigInteger('contract_revision_id');
            $table->string('guarantee_type', 24);
            $table->string('instrument_type', 24);
            $table->string('reference_number', 100);
            $table->string('issuer_name', 180);
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->date('issued_on');
            $table->date('expires_on');
            $table->string('status', 20)->default('active');
            $table->timestamp('released_at')->nullable();
            $table->string('release_note', 500)->nullable();
            $table->text('notes')->nullable();
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('released_by')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'proj_guarantees_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'contract_id'], 'proj_guarantees_contract_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_contracts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'contract_revision_id'], 'proj_guarantees_revision_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('project_accounting_contract_revisions')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('released_by')->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'proj_guarantees_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'proj_guarantees_idem_unique');
            $table->unique(
                ['tenant_id', 'workspace_id', 'issuer_name', 'reference_number'],
                'proj_guarantees_reference_unique',
            );
            $table->index(['tenant_id', 'workspace_id', 'contract_revision_id', 'status'], 'proj_guarantees_revision_status_index');
            $table->index(['tenant_id', 'workspace_id', 'contract_id', 'expires_on'], 'proj_guarantees_contract_expiry_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_accounting_contract_guarantees');
    }
};
