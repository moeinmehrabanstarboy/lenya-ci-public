<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_points_expiry_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('source_ledger_id')->constrained('user_points_ledger')->restrictOnDelete();
            $table->unsignedSmallInteger('reminder_days');
            $table->unsignedBigInteger('points_remaining_snapshot');
            $table->timestamp('expires_at');
            $table->timestamp('notified_at');
            $table->timestamps();

            $table->unique(['source_ledger_id', 'reminder_days'], 'user_points_expiry_reminder_lot_days_unique');
            $table->index(['user_id', 'notified_at'], 'user_points_expiry_reminder_user_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_points_expiry_reminders');
    }
};
