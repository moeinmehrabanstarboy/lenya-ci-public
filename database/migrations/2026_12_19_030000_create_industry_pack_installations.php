<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('industry_pack_installations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('pack_id', 120);
            $table->string('pack_version', 40);
            $table->string('platform_version', 40);
            $table->string('profile_id', 100);
            $table->char('manifest_hash', 64);
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('revision')->default(1);
            $table->json('settings')->nullable();
            $table->timestamp('installed_at');
            $table->timestamp('upgraded_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->unsignedBigInteger('installed_by')->nullable();
            $table->unsignedBigInteger('last_changed_by')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'industry_pack_install_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign('installed_by', 'industry_pack_install_installer_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('last_changed_by', 'industry_pack_install_changer_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'industry_pack_install_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'pack_id'], 'industry_pack_install_pack_unique');
            $table->index(['tenant_id', 'workspace_id', 'status'], 'industry_pack_install_status_index');
        });

        Schema::create('industry_pack_installation_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('installation_id');
            $table->unsignedInteger('revision');
            $table->string('event_type', 24);
            $table->string('from_version', 40)->nullable();
            $table->string('to_version', 40);
            $table->char('manifest_hash', 64);
            $table->json('payload')->nullable();
            $table->char('idempotency_key', 64);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'workspace_id'], 'industry_pack_event_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'installation_id'], 'industry_pack_event_install_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('industry_pack_installations')->restrictOnDelete();
            $table->foreign('actor_id', 'industry_pack_event_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'installation_id', 'revision'], 'industry_pack_event_revision_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'industry_pack_event_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'event_type', 'created_at'], 'industry_pack_event_type_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('industry_pack_installation_events');
        Schema::dropIfExists('industry_pack_installations');
    }
};
