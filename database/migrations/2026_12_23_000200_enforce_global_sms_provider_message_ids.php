<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        $duplicateExists = DB::table('sms_messages')
            ->whereNotNull('provider_message_id')
            ->select('provider_message_id')
            ->groupBy('provider_message_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicateExists) {
            throw new RuntimeException(
                'Cannot enforce global SMS Provider message IDs while ambiguous legacy IDs exist. Reconcile those messages before migrating.',
            );
        }

        // Callback payloads contain only the Provider message ID. A global
        // unique key is therefore required to prevent cross-Workspace routing.
        // Add the stronger index first so the existing scoped index remains
        // intact if the new constraint cannot be installed.
        Schema::table('sms_messages', function (Blueprint $table): void {
            $table->unique('provider_message_id', 'sms_provider_message_global_unique');
        });

        Schema::table('sms_messages', function (Blueprint $table): void {
            $table->dropUnique('sms_provider_message_unique');
        });
    }

    public function down(): void
    {
        Schema::table('sms_messages', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'provider_message_id'],
                'sms_provider_message_unique',
            );
        });

        Schema::table('sms_messages', function (Blueprint $table): void {
            $table->dropUnique('sms_provider_message_global_unique');
        });
    }
};
