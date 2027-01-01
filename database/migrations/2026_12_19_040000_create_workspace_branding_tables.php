<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_brand_assets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('variant', 20);
            $table->unsignedInteger('revision');
            $table->string('disk', 30)->default('local');
            $table->string('path', 500);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('original_name', 255);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'workspace_brand_asset_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign('created_by', 'workspace_brand_asset_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'workspace_brand_asset_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'variant', 'revision'], 'workspace_brand_asset_revision_unique');
            $table->index(['tenant_id', 'workspace_id', 'variant', 'created_at'], 'workspace_brand_asset_variant_index');
        });

        Schema::create('workspace_brands', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('display_name', 150)->nullable();
            $table->string('slogan', 180)->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('primary_logo_asset_id')->nullable();
            $table->unsignedBigInteger('light_logo_asset_id')->nullable();
            $table->unsignedBigInteger('dark_logo_asset_id')->nullable();
            $table->unsignedBigInteger('symbol_logo_asset_id')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'workspace_brand_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign('created_by', 'workspace_brand_creator_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('updated_by', 'workspace_brand_updater_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'primary_logo_asset_id'], 'workspace_brand_primary_logo_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('workspace_brand_assets')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'light_logo_asset_id'], 'workspace_brand_light_logo_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('workspace_brand_assets')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'dark_logo_asset_id'], 'workspace_brand_dark_logo_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('workspace_brand_assets')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'symbol_logo_asset_id'], 'workspace_brand_symbol_logo_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('workspace_brand_assets')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id'], 'workspace_brand_workspace_unique');
            $table->index(['tenant_id', 'workspace_id', 'revision'], 'workspace_brand_revision_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_brands');
        Schema::dropIfExists('workspace_brand_assets');
    }
};
