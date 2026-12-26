<?php

namespace Tests\Unit\Operations;

use App\Services\Operations\BarcodeValue;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

class BarcodeValueTest extends TestCase
{
    public function test_normalization_preserves_leading_zeroes_and_meaningful_spaces(): void
    {
        self::assertSame('0012345678905', BarcodeValue::normalize("0012345678905\r\n"));
        self::assertSame(' CODE 39 ', BarcodeValue::normalize(' CODE 39 '));
    }

    public function test_ean_and_upc_check_digits_are_validated_without_numeric_coercion(): void
    {
        self::assertSame('4006381333931', BarcodeValue::assertValid('4006381333931', 'EAN-13'));
        self::assertSame('96385074', BarcodeValue::assertValid('96385074', 'EAN-8'));
        self::assertSame('036000291452', BarcodeValue::assertValid('036000291452', 'UPC-A'));
    }

    public function test_itf_14_requires_exact_length_and_a_valid_mod10_check_digit(): void
    {
        self::assertSame('10012345000017', BarcodeValue::assertValid('10012345000017', 'ITF-14'));

        try {
            BarcodeValue::assertValid('10012345000018', 'ITF-14');
            self::fail('ITF-14 must reject an invalid check digit.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }

        $this->expectException(ValidationException::class);
        BarcodeValue::assertValid('123456', 'ITF-14');
    }

    public function test_invalid_check_digit_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        BarcodeValue::assertValid('4006381333932', 'EAN-13');
    }

    public function test_code_39_and_itf_structures_are_checked(): void
    {
        self::assertSame('A-123/45', BarcodeValue::assertValid('A-123/45', 'Code 39'));
        self::assertSame('123456', BarcodeValue::assertValid('123456', 'ITF'));

        try {
            BarcodeValue::assertValid('A*123', 'Code 39');
            self::fail('Code 39 must reject unsupported start/stop framing characters in decoded data.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }
    }

    public function test_gs1_parser_keeps_raw_value_and_extracts_supported_application_identifiers(): void
    {
        $raw = ']C1010950600013435210LOT-42'."\x1D".'17251231';

        self::assertSame($raw, BarcodeValue::assertValid($raw, 'GS1-128'));
        self::assertSame([
            '01' => '09506000134352',
            '10' => 'LOT-42',
            '17' => '251231',
        ], BarcodeValue::parseGs1($raw));
    }

    public function test_unknown_gs1_application_identifier_is_not_silently_accepted(): void
    {
        $this->expectException(ValidationException::class);
        BarcodeValue::assertValid(']C199123456789012345678', 'GS1-128');
    }

    public function test_additional_zxing_reader_formats_are_accepted_by_the_shared_validator(): void
    {
        $cases = [
            ['Code 93', 'CODE93-ITEM-01'],
            ['Micro QR Code', 'MICRO-QR-0001'],
            ['PDF417', 'PDF417-ITEM-01'],
            ['Aztec', 'AZTEC-ITEM-01'],
            ['GS1 DataBar', '09506000134352'],
            ['GS1 DataBar Expanded', '09506000134352'],
            ['DataBar Expanded', '09506000134352'],
            ['GS1 DataBar Limited', '09506000134352'],
            ['DataBar Limited', '09506000134352'],
            ['DataBar', '09506000134352'],
            ['DataBarExp', '09506000134352'],
            ['DataBarLtd', '09506000134352'],
        ];

        foreach ($cases as [$format, $value]) {
            self::assertSame($value, BarcodeValue::assertValid($value, $format));
            self::assertNotNull(BarcodeValue::canonicalFormat($format));
        }
    }

    public function test_qr_and_data_matrix_payloads_are_treated_as_opaque_strings(): void
    {
        self::assertSame('https://example.test/item/0012', BarcodeValue::assertValid('https://example.test/item/0012', 'QR Code'));
        self::assertSame('00000042', BarcodeValue::assertValid('00000042', 'Data Matrix'));
    }
}
