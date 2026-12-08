<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('api_webhook_deliveries', 'payload_ciphertext')) {
            Schema::table('api_webhook_deliveries', function (Blueprint $table): void {
                $table->longText('payload_ciphertext')->nullable();
            });
        }

        DB::table('api_webhook_deliveries')
            ->whereNull('payload_ciphertext')
            ->orderBy('id')
            ->chunkById(250, function ($deliveries): void {
                foreach ($deliveries as $delivery) {
                    $plaintext = (string) $delivery->payload;

                    DB::table('api_webhook_deliveries')
                        ->where('id', $delivery->id)
                        ->whereNull('payload_ciphertext')
                        ->update([
                            'payload' => json_encode(['encrypted' => true], JSON_THROW_ON_ERROR),
                            'payload_ciphertext' => Crypt::encryptString($plaintext),
                            'updated_at' => now(),
                        ]);
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('api_webhook_deliveries', 'payload_ciphertext')) {
            return;
        }

        DB::table('api_webhook_deliveries')
            ->whereNotNull('payload_ciphertext')
            ->orderBy('id')
            ->chunkById(250, function ($deliveries): void {
                foreach ($deliveries as $delivery) {
                    DB::table('api_webhook_deliveries')
                        ->where('id', $delivery->id)
                        ->whereNotNull('payload_ciphertext')
                        ->update([
                            'payload' => Crypt::decryptString((string) $delivery->payload_ciphertext),
                            'updated_at' => now(),
                        ]);
                }
            });

        Schema::table('api_webhook_deliveries', function (Blueprint $table): void {
            $table->dropColumn('payload_ciphertext');
        });
    }
};
