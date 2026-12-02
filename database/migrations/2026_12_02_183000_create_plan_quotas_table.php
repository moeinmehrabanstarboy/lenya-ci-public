<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    private const TRIGGERS = [
        'plan_quotas_protect_active_insert',
        'plan_quotas_protect_active_update',
        'plan_quotas_protect_active_delete',
    ];

    public function up(): void
    {
        $planIds = [];

        foreach (['personal', 'business', 'growth'] as $planCode) {
            $planId = DB::table('plans')->where('code', $planCode)->value('id');

            if (! $planId) {
                throw new RuntimeException(
                    "Required plan [{$planCode}] is missing; quota definitions were not installed."
                );
            }

            $planIds[$planCode] = (int) $planId;
        }

        Schema::create('plan_quotas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('quota_key', 80);
            $table->unsignedInteger('quota_limit');
            $table->timestamps();

            $table->unique(['plan_id', 'quota_key'], 'plan_quotas_plan_key_unique');
            $table->index('quota_key');
        });

        $limits = [
            'personal' => ['workspace_members' => 3, 'workspace_branches' => 1],
            'business' => ['workspace_members' => 10, 'workspace_branches' => 3],
            'growth' => ['workspace_members' => 1000, 'workspace_branches' => 10],
        ];

        $timestamp = now();

        foreach ($limits as $planCode => $quotas) {
            foreach ($quotas as $quotaKey => $limit) {
                DB::table('plan_quotas')->insert([
                    'plan_id' => $planIds[$planCode],
                    'quota_key' => $quotaKey,
                    'quota_limit' => $limit,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);
            }
        }

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_quotas_protect_active_insert
                BEFORE INSERT ON plan_quotas
                FOR EACH ROW
                BEGIN
                    IF EXISTS (
                        SELECT 1 FROM subscriptions
                        WHERE plan_id = NEW.plan_id
                          AND status = 'active'
                          AND starts_at <= CURRENT_TIMESTAMP
                          AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Quotas for plans with active subscribers cannot be changed';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_quotas_protect_active_update
                BEFORE UPDATE ON plan_quotas
                FOR EACH ROW
                BEGIN
                    IF EXISTS (
                        SELECT 1 FROM subscriptions
                        WHERE plan_id IN (OLD.plan_id, NEW.plan_id)
                          AND status = 'active'
                          AND starts_at <= CURRENT_TIMESTAMP
                          AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Quotas for plans with active subscribers cannot be changed';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_quotas_protect_active_delete
                BEFORE DELETE ON plan_quotas
                FOR EACH ROW
                BEGIN
                    IF EXISTS (
                        SELECT 1 FROM subscriptions
                        WHERE plan_id = OLD.plan_id
                          AND status = 'active'
                          AND starts_at <= CURRENT_TIMESTAMP
                          AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                    ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Quotas for plans with active subscribers cannot be deleted';
                    END IF;
                END
            SQL);

            return;
        }

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_quotas_protect_active_insert
                BEFORE INSERT ON plan_quotas
                FOR EACH ROW
                WHEN EXISTS (
                    SELECT 1 FROM subscriptions
                    WHERE plan_id = NEW.plan_id
                      AND status = 'active'
                      AND starts_at <= CURRENT_TIMESTAMP
                      AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Quotas for plans with active subscribers cannot be changed');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_quotas_protect_active_update
                BEFORE UPDATE ON plan_quotas
                FOR EACH ROW
                WHEN EXISTS (
                    SELECT 1 FROM subscriptions
                    WHERE plan_id IN (OLD.plan_id, NEW.plan_id)
                      AND status = 'active'
                      AND starts_at <= CURRENT_TIMESTAMP
                      AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Quotas for plans with active subscribers cannot be changed');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_quotas_protect_active_delete
                BEFORE DELETE ON plan_quotas
                FOR EACH ROW
                WHEN EXISTS (
                    SELECT 1 FROM subscriptions
                    WHERE plan_id = OLD.plan_id
                      AND status = 'active'
                      AND starts_at <= CURRENT_TIMESTAMP
                      AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                )
                BEGIN
                    SELECT RAISE(ABORT, 'Quotas for plans with active subscribers cannot be deleted');
                END
            SQL);
        }
    }

    public function down(): void
    {
        foreach (self::TRIGGERS as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$trigger);
        }

        Schema::dropIfExists('plan_quotas');
    }
};
