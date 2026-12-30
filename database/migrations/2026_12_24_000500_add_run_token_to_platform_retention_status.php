<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const UNIQUE_INDEX = 'platform_retention_status_run_token_unique';

    public function up(): void
    {
        if (! Schema::hasTable('platform_retention_status')
            || Schema::hasColumn('platform_retention_status', 'run_token')) {
            return;
        }

        Schema::table('platform_retention_status', function (Blueprint $table): void {
            $table->string('run_token', 36)->nullable();
            $table->unique('run_token', self::UNIQUE_INDEX);
        });

        DB::table('platform_retention_status')
            ->where('last_run_status', 'running')
            ->whereNull('run_token')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('platform_retention_status')
                        ->where('id', $row->id)
                        ->whereNull('run_token')
                        ->update(['run_token' => (string) Str::uuid()]);
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('platform_retention_status')
            || ! Schema::hasColumn('platform_retention_status', 'run_token')) {
            return;
        }

        Schema::table('platform_retention_status', function (Blueprint $table): void {
            $table->dropUnique(self::UNIQUE_INDEX);
            $table->dropColumn('run_token');
        });
    }
};
