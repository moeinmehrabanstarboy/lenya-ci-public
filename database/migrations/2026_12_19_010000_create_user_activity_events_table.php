<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('activity_timezone', 64)->nullable();
        });

        Schema::create('user_activity_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_audit_event_id')
                ->constrained('audit_events')
                ->restrictOnDelete();
            $table->string('event_key', 80);
            $table->string('timezone', 64);
            $table->date('activity_date');
            $table->timestamp('occurred_at');
            $table->char('dedupe_key', 64);
            $table->timestamps();

            $table->unique('source_audit_event_id', 'user_activity_source_audit_unique');
            $table->unique('dedupe_key', 'user_activity_dedupe_unique');
            $table->index(['user_id', 'activity_date', 'id'], 'user_activity_user_day_idx');
            $table->index(['user_id', 'event_key', 'activity_date'], 'user_activity_user_type_day_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_activity_events');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('activity_timezone');
        });
    }
};
