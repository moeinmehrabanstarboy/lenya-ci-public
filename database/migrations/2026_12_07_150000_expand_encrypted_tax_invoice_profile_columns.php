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
