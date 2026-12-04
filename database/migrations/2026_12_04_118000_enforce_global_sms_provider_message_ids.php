<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicate = DB::table('sms_messages')
            ->select('provider_message_id')
            ->whereNotNull('provider_message_id')
            ->groupBy('provider_message_id')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicate !== null) {
            throw new RuntimeException(
                'SMS provider message IDs must be globally unique before applying the delivery callback constraint.'
            );
        }

        Schema::table('sms_messages', function (Blueprint $table): void {
            $table->unique('provider_message_id', 'sms_provider_message_global_unique');
        });
    }

    public function down(): void
    {
        Schema::table('sms_messages', function (Blueprint $table): void {
            $table->dropUnique('sms_provider_message_global_unique');
        });
    }
};
