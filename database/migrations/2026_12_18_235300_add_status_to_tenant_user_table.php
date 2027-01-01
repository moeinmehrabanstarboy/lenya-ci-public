<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_user', function (Blueprint $table): void {
            $table->string('status', 20)->default('active');
            $table->index(
                ['tenant_id', 'user_id', 'status'],
                'tenant_user_membership_status_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('tenant_user', function (Blueprint $table): void {
            $table->dropIndex('tenant_user_membership_status_index');
            $table->dropColumn('status');
        });
    }
};
