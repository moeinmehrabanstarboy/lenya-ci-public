<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const DEFAULTS = [
        'flame_lab_enabled' => true,
        'qr_enabled' => true,
        'poster_enabled' => true,
        'daily_flame_lab_limit' => 20,
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::DEFAULTS as $key => $value) {
            DB::table('lenya_club_settings')->insertOrIgnore([
                'setting_key' => $key,
                'setting_value' => json_encode($value, JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('lenya_club_settings')
            ->whereIn('setting_key', array_keys(self::DEFAULTS))
            ->delete();
    }
};
