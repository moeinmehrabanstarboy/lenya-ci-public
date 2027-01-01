<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_integration_credentials', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('provider', 60);
            $table->string('credential_key', 80);
            $table->longText('secret_ciphertext');
            $table->char('secret_fingerprint', 64);
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('status', 16)->default('active');
            $table->timestamp('rotated_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'workspace_integration_credentials_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign('created_by', 'workspace_integration_credentials_created_by_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by', 'workspace_integration_credentials_updated_by_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'provider', 'credential_key'],
                'workspace_integration_credentials_identity_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'provider', 'status'],
                'workspace_integration_credentials_provider_status_index',
            );
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('workspace_integration_credentials')
            && DB::table('workspace_integration_credentials')->exists()) {
            throw new \RuntimeException(
                'Workspace integration credentials are encrypted operational evidence; retain or export them before rollback.',
            );
        }

        Schema::dropIfExists('workspace_integration_credentials');
    }
};
