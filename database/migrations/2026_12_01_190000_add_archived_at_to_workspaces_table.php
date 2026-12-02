<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fresh installs already create this column and index in the base
        // Workspace migration. Existing databases receive them here.
        if (! Schema::hasColumn('workspaces', 'archived_at')) {
            Schema::table('workspaces', function (Blueprint $table): void {
                $table->timestamp('archived_at')->nullable()->after('slug');
                $table->index(['tenant_id', 'archived_at'], 'workspaces_tenant_archived_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('workspaces', 'archived_at')) {
            Schema::table('workspaces', function (Blueprint $table): void {
                $table->dropIndex('workspaces_tenant_archived_index');
                $table->dropColumn('archived_at');
            });
        }
    }
};
