<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_missions', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('category', 60)->default('general');
            $table->string('mission_type', 20)->default('manual');
            $table->string('verification_method', 20)->default('manual');
            $table->string('event_key', 80)->nullable();
            $table->unsignedBigInteger('points_reward');
            $table->string('recurrence', 20)->default('once');
            $table->unsignedSmallInteger('cooldown_hours')->default(0);
            $table->unsignedInteger('max_completions')->nullable();
            $table->unsignedSmallInteger('per_user_limit')->default(1);
            $table->json('target_user_ids')->nullable();
            $table->json('requirements')->nullable();
            $table->unsignedInteger('points_expire_days')->nullable();
            $table->boolean('evidence_required')->default(false);
            $table->unsignedSmallInteger('evidence_retention_days')->default(30);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'starts_at', 'ends_at'], 'platform_missions_availability_index');
            $table->index(['event_key', 'status'], 'platform_missions_event_status_index');
        });

        Schema::create('user_mission_progress', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('platform_mission_id')->constrained('platform_missions')->restrictOnDelete();
            $table->string('period_key', 64)->default('once');
            $table->unsignedInteger('progress_value')->default(0);
            $table->unsignedInteger('target_value')->default(1);
            $table->string('status', 20)->default('available');
            $table->text('evidence_text')->nullable();
            $table->string('evidence_path', 500)->nullable();
            $table->string('evidence_original_name', 255)->nullable();
            $table->string('evidence_mime_type', 120)->nullable();
            $table->unsignedBigInteger('evidence_size_bytes')->nullable();
            $table->timestamp('evidence_consent_at')->nullable();
            $table->string('evidence_consent_version', 40)->nullable();
            $table->timestamp('evidence_retention_until')->nullable();
            $table->timestamp('evidence_purged_at')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_note')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'platform_mission_id', 'period_key'], 'user_mission_progress_period_unique');
            $table->index(['status', 'submitted_at'], 'user_mission_progress_review_index');
        });

        Schema::create('user_points_ledger', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('entry_type', 30);
            $table->bigInteger('points_delta');
            $table->unsignedBigInteger('balance_after');
            $table->string('operation_key', 120);
            $table->string('idempotency_key', 160);
            $table->string('source_type', 60)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('source_ledger_id')->nullable()->constrained('user_points_ledger')->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key'], 'user_points_ledger_idempotency_unique');
            $table->index(['user_id', 'operation_key'], 'user_points_ledger_operation_index');
            $table->index(['user_id', 'expires_at', 'id'], 'user_points_ledger_expiry_index');
            $table->index('source_ledger_id', 'user_points_ledger_lot_index');
        });

        Schema::create('platform_rewards', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('reward_type', 30)->default('temporary_plan');
            $table->foreignId('target_plan_id')->nullable()->constrained('plans')->restrictOnDelete();
            $table->unsignedBigInteger('points_cost');
            $table->unsignedSmallInteger('duration_days')->default(30);
            $table->unsignedInteger('max_total_redemptions')->nullable();
            $table->unsignedSmallInteger('max_per_user')->default(1);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->json('entitlement_restrictions')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'starts_at', 'ends_at'], 'platform_rewards_availability_index');
        });

        Schema::create('reward_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('platform_reward_id')->constrained('platform_rewards')->restrictOnDelete();
            $table->unsignedBigInteger('points_cost_snapshot');
            $table->string('idempotency_key', 120);
            $table->string('status', 20)->default('pending');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key'], 'reward_redemptions_idempotency_unique');
            $table->index(['platform_reward_id', 'status'], 'reward_redemptions_reward_status_index');
        });

        Schema::create('subscription_reward_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->foreignId('source_redemption_id')->unique()->constrained('reward_redemptions')->restrictOnDelete();
            $table->json('entitlement_snapshot');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 20)->default('active');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'starts_at', 'ends_at'], 'subscription_reward_grants_active_index');
            $table->index(['user_id', 'status'], 'subscription_reward_grants_user_index');
        });

        Schema::create('platform_mission_audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('subject_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_key', 100);
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['subject_user_id', 'occurred_at'], 'platform_mission_audit_subject_index');
            $table->index(['event_key', 'occurred_at'], 'platform_mission_audit_event_index');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER user_points_ledger_block_update BEFORE UPDATE ON user_points_ledger FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Platform points ledger is append-only'");
            DB::unprepared("CREATE TRIGGER user_points_ledger_block_delete BEFORE DELETE ON user_points_ledger FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Platform points ledger is append-only'");
            DB::unprepared("CREATE TRIGGER platform_mission_audit_block_update BEFORE UPDATE ON platform_mission_audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Platform mission audit is append-only'");
            DB::unprepared("CREATE TRIGGER platform_mission_audit_block_delete BEFORE DELETE ON platform_mission_audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Platform mission audit is append-only'");
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER user_points_ledger_block_update BEFORE UPDATE ON user_points_ledger BEGIN SELECT RAISE(ABORT, 'Platform points ledger is append-only'); END");
            DB::unprepared("CREATE TRIGGER user_points_ledger_block_delete BEFORE DELETE ON user_points_ledger BEGIN SELECT RAISE(ABORT, 'Platform points ledger is append-only'); END");
            DB::unprepared("CREATE TRIGGER platform_mission_audit_block_update BEFORE UPDATE ON platform_mission_audit_events BEGIN SELECT RAISE(ABORT, 'Platform mission audit is append-only'); END");
            DB::unprepared("CREATE TRIGGER platform_mission_audit_block_delete BEFORE DELETE ON platform_mission_audit_events BEGIN SELECT RAISE(ABORT, 'Platform mission audit is append-only'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS user_points_ledger_block_update');
            DB::unprepared('DROP TRIGGER IF EXISTS user_points_ledger_block_delete');
            DB::unprepared('DROP TRIGGER IF EXISTS platform_mission_audit_block_update');
            DB::unprepared('DROP TRIGGER IF EXISTS platform_mission_audit_block_delete');
        }

        Schema::dropIfExists('platform_mission_audit_events');
        Schema::dropIfExists('subscription_reward_grants');
        Schema::dropIfExists('reward_redemptions');
        Schema::dropIfExists('platform_rewards');
        Schema::dropIfExists('user_points_ledger');
        Schema::dropIfExists('user_mission_progress');
        Schema::dropIfExists('platform_missions');
    }
};
