<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations_product_catalog_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('actor_user_id');
            $table->string('event_key', 40);
            $table->unsignedInteger('from_revision')->nullable();
            $table->unsignedInteger('to_revision');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'product_id'], 'ops_product_catalog_events_product_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_products')->restrictOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'ops_product_catalog_events_idem_unique');
            $table->index(['tenant_id', 'workspace_id', 'product_id', 'occurred_at'], 'ops_product_catalog_events_timeline_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operations_product_catalog_events');
    }
};
