<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('industry_pack_installations', function (Blueprint $table): void {
            $table->json('enabled_modules')->nullable()->after('revision');
        });
    }

    public function down(): void
    {
        Schema::table('industry_pack_installations', function (Blueprint $table): void {
            $table->dropColumn('enabled_modules');
        });
    }
};
