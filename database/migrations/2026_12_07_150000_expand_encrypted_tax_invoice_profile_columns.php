<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

return new class extends Migration
{
    private const ENCRYPTED_COLUMNS = [
        'taxpayer_identifier',
        'terminal_id',
        'economic_code',
        'credential_reference',
    ];

    public function up(): void
    {
        // Expanding a column cannot repair ciphertext already truncated by an
        // earlier non-strict MySQL write. Stop before changing schema so that
        // an operator can restore the affected values from a trusted backup.
        DB::table('tax_invoice_profiles')
            ->select(['id', ...self::ENCRYPTED_COLUMNS])
            ->orderBy('id')
            ->chunkById(100, function ($profiles): void {
                foreach ($profiles as $profile) {
                    foreach (self::ENCRYPTED_COLUMNS as $column) {
                        $ciphertext = $profile->{$column};

                        if ($ciphertext === null || $ciphertext === '') {
                            continue;
                        }

                        try {
                            Crypt::decryptString((string) $ciphertext);
                        } catch (Throwable) {
                            throw new RuntimeException(
                                'Encrypted tax invoice profile data is unreadable for record #'
                                .(int) $profile->id.' in column '.$column
                                .'; restore this field from a trusted backup before retrying the migration.',
                            );
                        }
                    }
                }
            });

        Schema::table('tax_invoice_profiles', function (Blueprint $table): void {
            // Laravel's encrypted cast stores a base64-encoded payload, not the
            // original plaintext length. These columns must hold the ciphertext.
            $table->longText('taxpayer_identifier')->change();
            $table->longText('terminal_id')->change();
            $table->longText('economic_code')->nullable()->change();
            $table->longText('credential_reference')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Shrinking encrypted columns with live records could truncate ciphertext
        // and permanently make taxpayer identifiers impossible to decrypt.
        if (DB::table('tax_invoice_profiles')->exists()) {
            throw new RuntimeException(
                'Encrypted tax invoice profile columns cannot be shrunk while profile records exist.',
            );
        }

        Schema::table('tax_invoice_profiles', function (Blueprint $table): void {
            $table->string('taxpayer_identifier', 64)->change();
            $table->string('terminal_id', 64)->change();
            $table->string('economic_code', 64)->nullable()->change();
            $table->string('credential_reference', 160)->nullable()->change();
        });
    }
};
