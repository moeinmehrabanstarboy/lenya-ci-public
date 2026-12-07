<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_identifier_blind_indexes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('subject_type', 24);
            $table->unsignedBigInteger('subject_id');
            $table->string('key_version', 32);
            $table->char('digest', 64);
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'workspace_id'], 'tax_blind_idx_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'subject_type', 'key_version', 'digest'],
                'tax_blind_idx_digest_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'subject_type', 'subject_id', 'key_version'],
                'tax_blind_idx_subject_key_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'subject_type', 'subject_id'],
                'tax_blind_idx_subject_lookup',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_identifier_blind_indexes');
    }
};
