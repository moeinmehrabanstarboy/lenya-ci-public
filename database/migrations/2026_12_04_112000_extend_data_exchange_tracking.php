<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_imports', function (Blueprint $table): void {
            $table->unsignedInteger('rows_skipped')->default(0)->after('rows_rejected');
            $table->string('error_report_path', 500)->nullable()->after('file_path');
        });

        Schema::table('data_exports', function (Blueprint $table): void {
            $table->text('error_message')->nullable()->after('status');
            $table->timestamp('download_expires_at')->nullable()->after('completed_at');
            $table->string('idempotency_key', 120)->nullable()->after('resource_key');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'data_exports_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::table('data_exports', function (Blueprint $table): void {
            $table->dropUnique('data_exports_idempotency_unique');
            $table->dropColumn(['error_message', 'download_expires_at', 'idempotency_key']);
        });

        Schema::table('data_imports', function (Blueprint $table): void {
            $table->dropColumn(['rows_skipped', 'error_report_path']);
        });
    }
};
