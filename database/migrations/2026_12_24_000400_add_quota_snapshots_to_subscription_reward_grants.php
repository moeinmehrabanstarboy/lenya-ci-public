<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TRIGGER = 'subscription_reward_grants_snapshots_immutable';

    public function up(): void
    {
        if (! Schema::hasTable('subscription_reward_grants')) {
            return;
        }

        if (! Schema::hasColumn('subscription_reward_grants', 'quota_snapshot')) {
            Schema::table('subscription_reward_grants', function (Blueprint $table): void {
                $table->json('quota_snapshot')->nullable();
            });
        }

        DB::table('subscription_reward_grants')
            ->whereNull('quota_snapshot')
            ->orderBy('id')
            ->chunkById(200, function ($grants): void {
                foreach ($grants as $grant) {
                    $snapshot = [];

                    if (Schema::hasTable('plan_quotas')) {
                        foreach (DB::table('plan_quotas')
                            ->where('plan_id', $grant->plan_id)
                            ->orderBy('quota_key')
                            ->get(['quota_key', 'quota_limit']) as $quota) {
                            $snapshot[(string) $quota->quota_key] = (int) $quota->quota_limit;
                        }
                    }

                    DB::table('subscription_reward_grants')
                        ->where('id', $grant->id)
                        ->update([
                            'quota_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                        ]);
                }
            });

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER subscription_reward_grants_snapshots_immutable
                BEFORE UPDATE ON subscription_reward_grants
                FOR EACH ROW
                BEGIN
                    IF NOT (CAST(NEW.entitlement_snapshot AS CHAR) <=> CAST(OLD.entitlement_snapshot AS CHAR))
                        OR NOT (CAST(NEW.quota_snapshot AS CHAR) <=> CAST(OLD.quota_snapshot AS CHAR)) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Subscription reward grant snapshots are immutable';
                    END IF;
                END
            SQL);

            return;
        }

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER subscription_reward_grants_snapshots_immutable
                BEFORE UPDATE ON subscription_reward_grants
                FOR EACH ROW
                WHEN NEW.entitlement_snapshot IS NOT OLD.entitlement_snapshot
                    OR NEW.quota_snapshot IS NOT OLD.quota_snapshot
                BEGIN
                    SELECT RAISE(ABORT, 'Subscription reward grant snapshots are immutable');
                END
            SQL);
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('subscription_reward_grants', 'quota_snapshot')) {
            return;
        }

        foreach (DB::table('subscription_reward_grants')->orderBy('id')->cursor() as $grant) {
            $snapshot = is_array($grant->quota_snapshot)
                ? $grant->quota_snapshot
                : json_decode((string) $grant->quota_snapshot, true);

            if (is_array($snapshot) && $snapshot !== []) {
                throw new RuntimeException(
                    'Cannot drop reward quota snapshots while grants still contain issued entitlement evidence.'
                );
            }
        }

        DB::unprepared('DROP TRIGGER IF EXISTS '.self::TRIGGER);

        Schema::table('subscription_reward_grants', function (Blueprint $table): void {
            $table->dropColumn('quota_snapshot');
        });
    }
};
