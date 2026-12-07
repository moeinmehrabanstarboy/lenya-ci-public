<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxpayer_profiles', function (Blueprint $table): void {
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreign('verified_by', 'taxpayer_profiles_verified_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('tax_fiscal_memories', function (Blueprint $table): void {
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreign('verified_by', 'tax_fiscal_memories_verified_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('tax_credentials', function (Blueprint $table): void {
            $table->unsignedBigInteger('activated_by')->nullable();
            $table->foreign('activated_by', 'tax_credentials_activated_by_fk')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tax_credentials', function (Blueprint $table): void {
            $table->dropForeign('tax_credentials_activated_by_fk');
            $table->dropColumn('activated_by');
        });

        Schema::table('tax_fiscal_memories', function (Blueprint $table): void {
            $table->dropForeign('tax_fiscal_memories_verified_by_fk');
            $table->dropColumn(['verified_by', 'verified_at']);
        });

        Schema::table('taxpayer_profiles', function (Blueprint $table): void {
            $table->dropForeign('taxpayer_profiles_verified_by_fk');
            $table->dropColumn(['verified_by', 'verified_at']);
        });
    }
};
