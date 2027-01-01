<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table): void {
            $table->string('source_reference', 150)->nullable()->after('currency');
        });
    }

    public function down(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table): void {
            $table->dropColumn('source_reference');
        });
    }
};
