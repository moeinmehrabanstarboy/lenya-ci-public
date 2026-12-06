<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_invoice_profiles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('scope_key', 32);
            $table->string('seller_legal_name', 180);
            $table->string('taxpayer_identifier', 64);
            $table->string('terminal_id', 64);
            $table->string('economic_code', 64)->nullable();
            $table->string('credential_reference', 160)->nullable();
            $table->string('environment', 16)->default('sandbox');
            $table->string('provider_key', 40)->default('unconfigured');
            $table->string('status', 24)->default('draft');
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'tax_profile_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'tax_profile_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'scope_key'], 'tax_profile_scope_unique');
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'tax_profile_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'status'], 'tax_profile_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_invoice_profiles');
    }
};
