<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

return new class extends Migration
{
    /** @var list<string> */
    private const ENCRYPTED_COLUMNS = [
        'taxpayer_identifier',
        'terminal_id',
        'economic_code',
        'credential_reference',
    ];

    public function up(): void
    {
        Schema::table('tax_invoice_profiles', function (Blueprint $table): void {
            $table->text('taxpayer_identifier')->change();
            $table->text('terminal_id')->change();
            $table->text('economic_code')->nullable()->change();
            $table->text('credential_reference')->nullable()->change();
        });

        $this->transformValues(true);
    }

    public function down(): void
    {
        $this->transformValues(false);

        Schema::table('tax_invoice_profiles', function (Blueprint $table): void {
            $table->string('taxpayer_identifier', 64)->change();
            $table->string('terminal_id', 64)->change();
            $table->string('economic_code', 64)->nullable()->change();
            $table->string('credential_reference', 160)->nullable()->change();
        });
    }

    private function transformValues(bool $encrypt): void
    {
        DB::table('tax_invoice_profiles')
            ->select(['id', ...self::ENCRYPTED_COLUMNS])
            ->orderBy('id')
            ->chunkById(100, function ($profiles) use ($encrypt): void {
                foreach ($profiles as $profile) {
                    $updates = [];

                    foreach (self::ENCRYPTED_COLUMNS as $column) {
                        $value = $profile->{$column};

                        if ($value === null || $value === '') {
                            continue;
                        }

                        if ($encrypt) {
                            try {
                                Crypt::decryptString((string) $value);
                                continue;
                            } catch (Throwable) {
                                $updates[$column] = Crypt::encryptString((string) $value);
                            }

                            continue;
                        }

                        try {
                            $updates[$column] = Crypt::decryptString((string) $value);
                        } catch (Throwable) {
                            // A partially applied migration may still contain plaintext; leave it unchanged.
                        }
                    }

                    if ($updates !== []) {
                        DB::table('tax_invoice_profiles')
                            ->where('id', $profile->id)
                            ->update($updates);
                    }
                }
            });
    }
};
