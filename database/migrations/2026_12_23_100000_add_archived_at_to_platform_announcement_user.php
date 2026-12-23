<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('platform_announcement_user')
            || Schema::hasColumn('platform_announcement_user', 'archived_at')) {
            return;
        }

        Schema::table('platform_announcement_user', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable()->after('read_at');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('platform_announcement_user')
            || ! Schema::hasColumn('platform_announcement_user', 'archived_at')) {
            return;
        }

        Schema::table('platform_announcement_user', function (Blueprint $table): void {
            $table->dropColumn('archived_at');
        });
    }
};
