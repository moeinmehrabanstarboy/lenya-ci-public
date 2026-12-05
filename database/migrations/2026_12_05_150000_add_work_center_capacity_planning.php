<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manufacturing_work_centers', function (Blueprint $table): void {
            $table->unsignedSmallInteger('minutes_per_shift')->default(480);
            $table->unsignedTinyInteger('shifts_per_day')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('manufacturing_work_centers', function (Blueprint $table): void {
            $table->dropColumn(['minutes_per_shift', 'shifts_per_day']);
        });
    }
};
