<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_accounting_valuations', function (Blueprint $table): void {
            $table->timestamp('retention_released_at')->nullable();
            $table->unsignedBigInteger('retention_released_by')->nullable();
            $table->string('retention_release_note', 500)->nullable();
            $table->foreign('retention_released_by', 'project_valuation_retention_released_by_fk')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        // Older versions allowed settlements to consume retention automatically.
        // Preserve that historical fact instead of blocking subsequent partial payments.
        DB::table('project_accounting_valuations')
            ->whereColumn('received_amount', '>', 'net_amount')
            ->update([
                'retention_released_at' => DB::raw('updated_at'),
                'retention_release_note' => 'سوابق قبلی: سپرده در گردش تسویه پیشین دریافت شده است.',
            ]);
    }

    public function down(): void
    {
        Schema::table('project_accounting_valuations', function (Blueprint $table): void {
            $table->dropForeign('project_valuation_retention_released_by_fk');
            $table->dropColumn([
                'retention_released_at',
                'retention_released_by',
                'retention_release_note',
            ]);
        });
    }
};
