<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_imports', function (Blueprint $table): void {
            $table->string('processing_token', 64)->nullable()->after('processing_at');
        });

        Schema::table('data_exports', function (Blueprint $table): void {
            $table->string('processing_token', 64)->nullable()->after('processing_at');
        });
    }

    public function down(): void
    {
        Schema::table('data_exports', function (Blueprint $table): void {
            $table->dropColumn('processing_token');
        });

        Schema::table('data_imports', function (Blueprint $table): void {
            $table->dropColumn('processing_token');
        });
    }
};
