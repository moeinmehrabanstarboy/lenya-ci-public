<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_stocktake_sessions', function (Blueprint $table): void {
            $table->string('count_basis', 20)->default('all_tracked');
            $table->decimal('variance_threshold_percentage', 7, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('operations_stocktake_sessions', function (Blueprint $table): void {
            $table->dropColumn(['count_basis', 'variance_threshold_percentage']);
        });
    }
};
