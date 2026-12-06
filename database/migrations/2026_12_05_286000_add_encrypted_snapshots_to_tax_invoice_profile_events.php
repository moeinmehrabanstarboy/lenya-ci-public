<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_invoice_profile_events', function (Blueprint $table): void {
            $table->longText('before_snapshot_ciphertext')->nullable()->after('review_note');
            $table->longText('after_snapshot_ciphertext')->nullable()->after('before_snapshot_ciphertext');
        });
    }

    public function down(): void
    {
        Schema::table('tax_invoice_profile_events', function (Blueprint $table): void {
            $table->dropColumn([
                'before_snapshot_ciphertext',
                'after_snapshot_ciphertext',
            ]);
        });
    }
};
