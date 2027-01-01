<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('branches', 'branches_fixed_asset_scope_unique')) {
            Schema::table('branches', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', 'id'],
                    'branches_fixed_asset_scope_unique',
                );
            });
        }

        Schema::create('fixed_assets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('custodian_user_id')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->string('asset_code', 64);
            $table->string('name', 160);
            $table->string('category', 100);
            $table->string('manufacturer', 120)->nullable();
            $table->string('model', 120)->nullable();
            $table->string('serial_number', 120)->nullable();
            $table->date('acquired_on');
            $table->decimal('acquisition_cost', 20, 4);
            $table->char('currency', 3);
            $table->string('location', 160)->nullable();
            $table->string('status', 20)->default('active');
            $table->date('disposed_at')->nullable();
            $table->string('disposed_reason', 500)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fixed_assets_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(
                ['tenant_id', 'workspace_id', 'branch_id'],
                'fixed_assets_branch_scope_fk',
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();
            $table->foreign('custodian_user_id', 'fixed_assets_custodian_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('created_by', 'fixed_assets_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id', 'asset_code'], 'fixed_assets_workspace_code_unique');
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fixed_assets_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'updated_at'], 'fixed_assets_workspace_status_updated_index');
            $table->index(['tenant_id', 'workspace_id', 'branch_id'], 'fixed_assets_branch_index');
            $table->index(['tenant_id', 'workspace_id', 'serial_number'], 'fixed_assets_serial_index');
        });

        Schema::create('fixed_asset_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('fixed_asset_id');
            $table->unsignedInteger('revision');
            $table->string('event_type', 32);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->json('payload')->nullable();
            $table->char('idempotency_key', 64);
            $table->unsignedBigInteger('actor_id');
            $table->timestamp('created_at');

            $table->foreign(['tenant_id', 'workspace_id'], 'fixed_asset_events_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'fixed_asset_id'], 'fixed_asset_events_asset_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('fixed_assets')->restrictOnDelete();
            $table->foreign('actor_id', 'fixed_asset_events_actor_fk')
                ->references('id')->on('users')->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'fixed_asset_id', 'revision'],
                'fixed_asset_events_asset_revision_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'idempotency_key'],
                'fixed_asset_events_idempotency_unique',
            );
            $table->index(['tenant_id', 'workspace_id', 'created_at'], 'fixed_asset_events_workspace_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_asset_events');
        Schema::dropIfExists('fixed_assets');

        if (Schema::hasIndex('branches', 'branches_fixed_asset_scope_unique')) {
            Schema::table('branches', function (Blueprint $table): void {
                $table->dropUnique('branches_fixed_asset_scope_unique');
            });
        }
    }
};
