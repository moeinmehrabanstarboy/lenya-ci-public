<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_deletion_request_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_deletion_request_id');
            $table->foreign('account_deletion_request_id', 'acct_del_req_event_request_fk')
                ->references('id')
                ->on('account_deletion_requests')
                ->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_key', 48);
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(
                ['account_deletion_request_id', 'id'],
                'account_deletion_request_events_timeline_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_deletion_request_events');
    }
};
