<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taxpayer_profiles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('seller_legal_name', 180);
            $table->longText('taxpayer_identifier');
            $table->longText('economic_code')->nullable();
            $table->string('status', 24)->default('draft');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'taxpayer_profiles_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign('created_by', 'taxpayer_profiles_created_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by', 'taxpayer_profiles_updated_by_fk')
                ->references('id')->on('users')->nullOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'taxpayer_profiles_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'status'], 'taxpayer_profiles_status_idx');
        });

        Schema::create('tax_fiscal_memories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('taxpayer_profile_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->longText('fiscal_memory_identifier');
            $table->string('label', 120)->nullable();
            $table->string('status', 24)->default('draft');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'tax_fiscal_memories_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'taxpayer_profile_id'],
                'tax_fiscal_memories_taxpayer_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('taxpayer_profiles')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'tax_fiscal_memories_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('created_by', 'tax_fiscal_memories_created_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by', 'tax_fiscal_memories_updated_by_fk')
                ->references('id')->on('users')->nullOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'tax_fiscal_memories_scope_id_unique');
            $table->index(
                ['tenant_id', 'workspace_id', 'taxpayer_profile_id', 'status'],
                'tax_fiscal_memories_profile_status_idx',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'branch_id'],
                'tax_fiscal_memories_branch_idx',
            );
        });

        Schema::create('tax_credentials', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('fiscal_memory_id');
            $table->string('secret_provider', 40)->default('unconfigured');
            $table->longText('secret_reference')->nullable();
            $table->char('public_certificate_fingerprint', 64)->nullable();
            $table->string('certificate_serial', 128)->nullable();
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->string('status', 24)->default('draft');
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'tax_credentials_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'fiscal_memory_id'],
                'tax_credentials_memory_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('tax_fiscal_memories')
                ->restrictOnDelete();
            $table->foreign('created_by', 'tax_credentials_created_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by', 'tax_credentials_updated_by_fk')
                ->references('id')->on('users')->nullOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'tax_credentials_scope_id_unique');
            $table->index(
                ['tenant_id', 'workspace_id', 'fiscal_memory_id', 'status'],
                'tax_credentials_memory_status_idx',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'valid_until'],
                'tax_credentials_validity_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_credentials');
        Schema::dropIfExists('tax_fiscal_memories');
        Schema::dropIfExists('taxpayer_profiles');
    }
};
