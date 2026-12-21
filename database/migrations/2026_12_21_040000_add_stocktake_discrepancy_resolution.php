<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixed_asset_stocktake_items', function (Blueprint $table): void {
            $table->string('resolution_status', 20)->default('not_required');
            $table->string('resolution_action', 40)->nullable();
            $table->string('resolution_reference', 150)->nullable();
            $table->text('resolution_note')->nullable();
            $table->unsignedInteger('resolution_revision')->default(0);
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();

            $table->foreign('resolved_by', 'fixed_asset_stocktake_resolver_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->index(
                ['tenant_id', 'workspace_id', 'stocktake_id', 'resolution_status'],
                'fixed_asset_stocktake_resolution_index',
            );
        });

        $activeSessions = DB::table('fixed_asset_stocktakes')
            ->where('status', 'in_progress')
            ->pluck('id');

        if ($activeSessions->isNotEmpty()) {
            DB::table('fixed_asset_stocktake_items')
                ->whereIn('stocktake_id', $activeSessions)
                ->where('result', '!=', 'pending')
                ->where(function ($query): void {
                    $query->where('result', 'missing')
                        ->orWhereIn('observed_condition', ['damaged', 'maintenance']);
                })
                ->update(['resolution_status' => 'open']);
        }
    }

    public function down(): void
    {
        Schema::table('fixed_asset_stocktake_items', function (Blueprint $table): void {
            $table->dropForeign('fixed_asset_stocktake_resolver_fk');
            $table->dropIndex('fixed_asset_stocktake_resolution_index');
            $table->dropColumn([
                'resolution_status',
                'resolution_action',
                'resolution_reference',
                'resolution_note',
                'resolution_revision',
                'resolved_by',
                'resolved_at',
            ]);
        });
    }
};
