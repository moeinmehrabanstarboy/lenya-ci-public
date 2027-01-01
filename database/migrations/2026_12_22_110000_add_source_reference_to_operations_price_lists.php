<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_price_lists', function (Blueprint $table): void {
            $table->string('source_reference', 100)->nullable()->after('code');
            $table->unique(
                ['tenant_id', 'workspace_id', 'source_reference'],
                'ops_price_lists_source_reference_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('operations_price_lists', function (Blueprint $table): void {
            $table->dropUnique('ops_price_lists_source_reference_unique');
            $table->dropColumn('source_reference');
        });
    }
};
