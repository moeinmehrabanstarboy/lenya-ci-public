<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_resource_code_counters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('scope_key', 100);
            $table->string('resource_key', 80);
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'business_resource_code_counter_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'scope_key', 'resource_key'],
                'business_resource_code_counter_scope_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_resource_code_counters');
    }
};
