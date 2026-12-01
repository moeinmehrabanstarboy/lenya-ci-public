<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('restaurant_order_items', 'restaurant_order_items_scope_id_unique')) {
            Schema::table('restaurant_order_items', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', 'id'],
                    'restaurant_order_items_scope_id_unique',
                );
            });
        }

        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'id'],
                'restaurant_order_items_scope_id_unique',
            );
        });

        if (! Schema::hasTable('restaurant_modifier_groups')) {
            Schema::create('restaurant_modifier_groups', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->string('name', 120);
                $table->unsignedSmallInteger('min_selections')->default(0);
                $table->unsignedSmallInteger('max_selections')->default(1);
                $table->string('status', 20)->default('active');
                $table->timestamps();
    
                $table->unique(['tenant_id', 'workspace_id', 'id'], 'restaurant_modifier_groups_scope_id_unique');
                $table->unique(['tenant_id', 'workspace_id', 'name'], 'restaurant_modifier_groups_name_unique');
                $table->foreign(['tenant_id', 'workspace_id'], 'restaurant_modifier_groups_workspace_fk')
                    ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('restaurant_modifiers')) {
            Schema::create('restaurant_modifiers', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('group_id');
                $table->string('name', 120);
                $table->decimal('price_delta', 20, 4)->default(0);
                $table->char('currency', 3);
                $table->boolean('is_available')->default(true);
                $table->timestamps();
    
                $table->unique(['tenant_id', 'workspace_id', 'id'], 'restaurant_modifiers_scope_id_unique');
                $table->unique(['tenant_id', 'workspace_id', 'group_id', 'name'], 'restaurant_modifiers_name_unique');
                $table->foreign(['tenant_id', 'workspace_id', 'group_id'], 'restaurant_modifiers_group_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('restaurant_modifier_groups')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('restaurant_menu_item_modifier_groups')) {
            Schema::create('restaurant_menu_item_modifier_groups', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('menu_item_id');
                $table->unsignedBigInteger('group_id');
                $table->timestamps();
    
                $table->unique(
                    ['tenant_id', 'workspace_id', 'menu_item_id', 'group_id'],
                    'restaurant_menu_item_modifier_groups_unique',
                );
                $table->foreign(['tenant_id', 'workspace_id', 'menu_item_id'], 'restaurant_item_modifier_menu_item_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('restaurant_menu_items')->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'group_id'], 'restaurant_item_modifier_group_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('restaurant_modifier_groups')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('restaurant_order_item_modifiers')) {
            Schema::create('restaurant_order_item_modifiers', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('order_item_id');
                $table->unsignedBigInteger('modifier_id');
                $table->string('modifier_name', 120);
                $table->decimal('price_delta', 20, 4);
                $table->char('currency', 3);
                $table->timestamps();
    
                $table->foreign(['tenant_id', 'workspace_id', 'order_item_id'], 'restaurant_order_item_modifiers_item_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('restaurant_order_items')->restrictOnDelete();
                $table->foreign(['tenant_id', 'workspace_id', 'modifier_id'], 'restaurant_order_item_modifiers_modifier_fk')
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('restaurant_modifiers')->restrictOnDelete();
                $table->index(['tenant_id', 'workspace_id', 'order_item_id'], 'restaurant_order_item_modifiers_order_item_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_order_item_modifiers');
        Schema::dropIfExists('restaurant_menu_item_modifier_groups');
        Schema::dropIfExists('restaurant_modifiers');
        Schema::dropIfExists('restaurant_modifier_groups');

        if (Schema::hasIndex('restaurant_order_items', 'restaurant_order_items_scope_id_unique')) {
            Schema::table('restaurant_order_items', function (Blueprint $table): void {
                $table->dropUnique('restaurant_order_items_scope_id_unique');
            });
        }

        Schema::table('restaurant_order_items', function (Blueprint $table): void {
            $table->dropUnique('restaurant_order_items_scope_id_unique');
        });
    }
};
