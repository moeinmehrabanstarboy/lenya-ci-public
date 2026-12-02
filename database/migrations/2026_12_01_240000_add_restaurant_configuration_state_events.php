<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_menu_categories', function (Blueprint $table): void {
            $table->unsignedInteger('revision')->default(1);
        });

        Schema::table('restaurant_menu_items', function (Blueprint $table): void {
            $table->unsignedInteger('revision')->default(1);
        });

        Schema::table('restaurant_modifier_groups', function (Blueprint $table): void {
            $table->unsignedInteger('revision')->default(1);
        });

        Schema::table('restaurant_modifiers', function (Blueprint $table): void {
            $table->unsignedInteger('revision')->default(1);
        });

        Schema::create('restaurant_configuration_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('subject_type', 32);
            $table->unsignedBigInteger('subject_id');
            $table->string('from_state', 32)->nullable();
            $table->string('to_state', 32);
            $table->string('reason', 500)->nullable();
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('actor_user_id');
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'restaurant_config_events_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'restaurant_config_events_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'restaurant_config_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'subject_type', 'subject_id', 'occurred_at'], 'restaurant_config_events_subject_index');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'occurred_at'], 'restaurant_config_events_branch_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_configuration_events');

        Schema::table('restaurant_modifiers', function (Blueprint $table): void {
            $table->dropColumn('revision');
        });

        Schema::table('restaurant_modifier_groups', function (Blueprint $table): void {
            $table->dropColumn('revision');
        });

        Schema::table('restaurant_menu_items', function (Blueprint $table): void {
            $table->dropColumn('revision');
        });

        Schema::table('restaurant_menu_categories', function (Blueprint $table): void {
            $table->dropColumn('revision');
        });
    }
};
