<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manufacturing_wip_reversals', function (Blueprint $table): void {
            $table->decimal('scrap_quantity', 20, 4)->default('0.0000');
        });
    }

    public function down(): void
    {
        Schema::table('manufacturing_wip_reversals', function (Blueprint $table): void {
            $table->dropColumn('scrap_quantity');
        });
    }
};
