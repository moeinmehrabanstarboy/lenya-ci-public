<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_accounting_valuation_payments', function (Blueprint $table): void {
            $table->string('note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('project_accounting_valuation_payments', function (Blueprint $table): void {
            $table->dropColumn('note');
        });
    }
};
