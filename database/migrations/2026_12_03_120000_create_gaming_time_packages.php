<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gaming_time_packages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('tariff_id');
            $table->string('code', 40);
            $table->string('name', 120);
            $table->string('device_type', 40);
            $table->unsignedSmallInteger('included_minutes');
            $table->decimal('package_price', 20, 4);
            $table->char('currency', 3);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('revision')->default(1);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'gaming_packages_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'gaming_packages_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'tariff_id'], 'gaming_packages_tariff_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('gaming_tariffs')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'gaming_packages_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'gaming_packages_branch_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'code'], 'gaming_packages_branch_code_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'gaming_packages_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'device_type', 'is_active'], 'gaming_packages_lookup_index');
        });

        Schema::table('gaming_sessions', function (Blueprint $table): void {
            $table->unsignedBigInteger('time_package_id')->nullable()->after('tariff_id');
            $table->string('time_package_name_snapshot', 120)->nullable();
            $table->unsignedSmallInteger('time_package_minutes_snapshot')->nullable();
            $table->decimal('time_package_price_snapshot', 20, 4)->nullable();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'time_package_id'], 'gaming_sessions_package_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_time_packages')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('gaming_sessions')->whereNotNull('time_package_id')->exists()
            || DB::table('gaming_time_packages')->exists()) {
            throw new \RuntimeException(
                'Gaming time packages have been used; reconcile package/session records before rolling back.'
            );
        }

        Schema::table('gaming_sessions', function (Blueprint $table): void {
            $table->dropForeign('gaming_sessions_package_fk');
            $table->dropColumn([
                'time_package_id',
                'time_package_name_snapshot',
                'time_package_minutes_snapshot',
                'time_package_price_snapshot',
            ]);
        });

        Schema::dropIfExists('gaming_time_packages');
    }
};
