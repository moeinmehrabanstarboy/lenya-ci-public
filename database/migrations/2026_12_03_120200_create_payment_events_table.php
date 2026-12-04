<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('payment_id');
            $table->string('event_type', 80);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('provider_event_id', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['tenant_id', 'payment_id', 'created_at'],
                'payment_events_tenant_payment_created_index',
            );
            $table->index(
                ['tenant_id', 'event_type', 'created_at'],
                'payment_events_tenant_type_created_index',
            );
            $table->foreign(['tenant_id', 'payment_id'], 'payment_events_payment_tenant_fk')
                ->references(['tenant_id', 'id'])->on('payments')->restrictOnDelete();
            $table->foreign('actor_user_id', 'payment_events_actor_fk')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
    }
};
