<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('plan_entitlements')
            ->where('feature_key', 'workspace_members')
            ->delete();
    }

    public function down(): void
    {
        $limits = [
            'personal' => ['limit' => 1],
            'business' => ['limit' => 5],
            'growth' => ['limit' => 25],
        ];

        $timestamp = now();

        foreach ($limits as $planCode => $value) {
            $planId = DB::table('plans')->where('code', $planCode)->value('id');

            if (! $planId) {
                continue;
            }

            DB::table('plan_entitlements')->updateOrInsert(
                [
                    'plan_id' => $planId,
                    'feature_key' => 'workspace_members',
                ],
                [
                    'value' => json_encode(
                        $value,
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE,
                    ),
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ],
            );
        }
    }
};
