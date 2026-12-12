<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growth_lead_reminder_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained('growth_leads')->cascadeOnDelete();
            $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('scheduled_for');
            $table->char('event_key', 64)->unique();
            $table->foreignUuid('notification_id')->nullable()->constrained('notifications')->nullOnDelete();
            $table->timestamp('notified_at');
            $table->timestamps();
            $table->unique(
                ['lead_id', 'recipient_user_id', 'scheduled_for'],
                'growth_lead_reminder_recipient_schedule_unique',
            );
            $table->index(['recipient_user_id', 'notified_at'], 'growth_lead_reminders_recipient_notified_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('growth_lead_reminder_deliveries');
    }
};
