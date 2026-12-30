<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table): void {
            $table->timestamp('last_verified_at')->nullable();
            $table->unsignedBigInteger('last_verified_by')->nullable();
            $table->string('last_verification_status', 16)->nullable();
            $table->string('last_verification_condition', 20)->nullable();
            $table->string('last_verification_location', 160)->nullable();
            $table->unsignedBigInteger('last_verification_custodian_user_id')->nullable();
            $table->text('last_verification_note')->nullable();

            $table->foreign('last_verified_by', 'fixed_assets_last_verifier_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('last_verification_custodian_user_id', 'fixed_assets_last_verification_custodian_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->index(
                ['tenant_id', 'workspace_id', 'last_verified_at'],
                'fixed_assets_verification_date_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table): void {
            $table->dropForeign('fixed_assets_last_verifier_fk');
            $table->dropForeign('fixed_assets_last_verification_custodian_fk');
            $table->dropIndex('fixed_assets_verification_date_index');
            $table->dropColumn([
                'last_verified_at',
                'last_verified_by',
                'last_verification_status',
                'last_verification_condition',
                'last_verification_location',
                'last_verification_custodian_user_id',
                'last_verification_note',
            ]);
        });
    }
};
