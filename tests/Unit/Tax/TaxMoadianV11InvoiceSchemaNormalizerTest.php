<?php

namespace Tests\Unit\Tax;

use App\Services\Tax\Protocol\TaxMoadianV11InvoiceSchemaNormalizer;
use InvalidArgumentException;
use Tests\TestCase;

class TaxMoadianV11InvoiceSchemaNormalizerTest extends TestCase
{
    public function test_missing_header_body_and_payment_parameters_are_serialized_as_null(): void
    {
        $invoice = new TaxMoadianV11InvoiceSchemaNormalizer()->normalize([
            'header' => ['taxid' => 'A111220E1B9155CB1F18C7'],
            'body' => [['sstid' => '1234567890123', 'am' => 1, 'fee' => '2400000.00']],
        ]);

        $this->assertSame('A111220E1B9155CB1F18C7', $invoice['header']['taxid']);
        $this->assertNull($invoice['header']['indatim']);
        $this->assertNull($invoice['header']['Tax17']);
        $this->assertSame('1234567890123', $invoice['body'][0]['sstid']);
        $this->assertSame('2400000.00', $invoice['body'][0]['fee']);
        $this->assertNull($invoice['body'][0]['vra']);
        $this->assertNull($invoice['body'][0]['tsstam']);
        $this->assertNull($invoice['payments']);
    }

    public function test_all_historical_payment_parameters_are_present_and_missing_values_are_null(): void
    {
        $invoice = (new TaxMoadianV11InvoiceSchemaNormalizer)->normalize([
            'header' => [],
            'body' => [['sstid' => '1234567890123']],
            'payments' => [['iinn' => 125036, 'pdt' => '16654900614470']],
        ]);

        $this->assertNull($invoice['header']['taxid']);
        $this->assertNull($invoice['header']['inty']);
        $this->assertSame(7, count($invoice['payments'][0]));
        $this->assertSame(125036, $invoice['payments'][0]['iinn']);
        $this->assertNull($invoice['payments'][0]['acn']);
        $this->assertSame('16654900614470', $invoice['payments'][0]['pdt']);
    }

    // These are wire-contract assertions for the historical field inventory, not current issuance rules.
    public function test_table_seven_case_and_documented_field_lengths_are_applied(): void
    {
        $invoice = new TaxMoadianV11InvoiceSchemaNormalizer()->normalize([
            'header' => [
                'taxid' => 'A111220E1B9155CB1F18C7',
                'indatim' => '17000000000000',
                'inno' => '1234567890',
                'Tax17' => '125.50',
            ],
            'body' => [[
                'sstid' => '1234567890123',
                'mu' => 'LTR',
            ]],
            'payments' => [['pdt' => '16654900614470']],
        ]);

        $this->assertSame('125.50', $invoice['header']['Tax17']);
        $this->assertSame('A111220E1B9155CB1F18C7', $invoice['header']['taxid']);
        $this->assertArrayNotHasKey('tax17', $invoice['header']);
        $this->assertSame('17000000000000', $invoice['header']['indatim']);
        $this->assertSame('1234567890123', $invoice['body'][0]['sstid']);
        $this->assertSame('LTR', $invoice['body'][0]['mu']);
        $this->assertSame('16654900614470', $invoice['payments'][0]['pdt']);
    }

    public function test_decimal_strings_are_encoded_as_exact_json_numbers_without_quotes(): void
    {
        $normalizer = new TaxMoadianV11InvoiceSchemaNormalizer;
        $invoice = $normalizer->normalize([
            'header' => [
                'taxid' => 'A111220E1B9155CB1F18C7',
                'Tax17' => '125.50',
            ],
            'body' => [[
                'sstid' => '1234567890123',
                'am' => '2',
                'fee' => '2400000.00',
            ]],
        ]);

        $json = $normalizer->encodeNormalized($invoice);
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $this->assertStringContainsString('"fee":2400000.00', $json);
        $this->assertStringContainsString('"Tax17":125.50', $json);
        $this->assertStringNotContainsString('"fee":"2400000.00"', $json);
        $this->assertIsFloat($decoded['body'][0]['fee']);
        $this->assertSame(2400000.0, $decoded['body'][0]['fee']);
    }

    public function test_integer_fields_reject_integral_float_json_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxMoadianV11InvoiceSchemaNormalizer)->normalize([
            'header' => [],
            'body' => [['sstid' => 1234567890123, 'am' => 1.0]],
        ]);
    }

    public function test_documented_string_fields_reject_numeric_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxMoadianV11InvoiceSchemaNormalizer)->normalize([
            'header' => ['taxid' => 1234567890123456789012],
            'body' => [['sstid' => 1234567890123]],
        ]);
    }

    public function test_documented_field_maximum_lengths_are_enforced(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxMoadianV11InvoiceSchemaNormalizer)->normalize([
            'header' => ['taxid' => 'A111220E1B9155CB1F18C700'],
            'body' => [['sstid' => '12345678901234']],
        ]);
    }

    public function test_lowercase_tax17_alias_is_not_accepted(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxMoadianV11InvoiceSchemaNormalizer)->normalize([
            'header' => ['tax17' => 125.50],
            'body' => [['sstid' => '1234567890123']],
        ]);
    }

    public function test_explicit_optional_extension_object_is_preserved_and_missing_values_are_null(): void
    {
        $invoice = (new TaxMoadianV11InvoiceSchemaNormalizer)->normalize([
            'header' => [],
            'body' => [['sstid' => '1234567890123']],
            'extension' => ['key' => null, 'value' => null],
        ]);

        $this->assertSame(['key' => null, 'value' => null], $invoice['extension']);
        $json = (new TaxMoadianV11InvoiceSchemaNormalizer)->encodeNormalized($invoice);
        $this->assertStringContainsString('"extension":{"key":null,"value":null}', $json);
    }

    public function test_omitted_extension_does_not_change_the_historical_v1_payload_shape(): void
    {
        $normalizer = new TaxMoadianV11InvoiceSchemaNormalizer;
        $invoice = $normalizer->normalize([
            'header' => [],
            'body' => [['sstid' => '1234567890123']],
        ]);

        $this->assertArrayNotHasKey('extension', $invoice);
        $this->assertStringNotContainsString('"extension"', $normalizer->encodeNormalized($invoice));
    }

    public function test_extension_rejects_undocumented_nested_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxMoadianV11InvoiceSchemaNormalizer)->normalize([
            'header' => [],
            'body' => [['sstid' => '1234567890123']],
            'extension' => ['key' => ['nested'], 'value' => null],
        ]);
    }

    public function test_correction_void_and_return_subjects_require_a_reference_tax_id(): void
    {
        foreach ([2, 3, 4] as $subject) {
            try {
                (new TaxMoadianV11InvoiceSchemaNormalizer)->normalize([
                    'header' => ['ins' => $subject],
                    'body' => [['sstid' => '1234567890123']],
                ]);
                $this->fail("Invoice subject {$subject} must require irtaxid.");
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('reference tax ID', $exception->getMessage());
            }
        }
    }

    public function test_original_invoice_subject_does_not_require_a_reference_tax_id(): void
    {
        $invoice = (new TaxMoadianV11InvoiceSchemaNormalizer)->normalize([
            'header' => ['ins' => 1],
            'body' => [['sstid' => '1234567890123']],
        ]);

        $this->assertNull($invoice['header']['irtaxid']);
    }

    public function test_correction_invoice_accepts_a_reference_tax_id_within_the_documented_length(): void
    {
        $invoice = (new TaxMoadianV11InvoiceSchemaNormalizer)->normalize([
            'header' => [
                'ins' => 2,
                'irtaxid' => 'A111220E1B9155CB1F18C7',
            ],
            'body' => [['sstid' => '1234567890123']],
        ]);

        $this->assertSame('A111220E1B9155CB1F18C7', $invoice['header']['irtaxid']);
    }

    public function test_unknown_fields_are_rejected_instead_of_silently_sent(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxMoadianV11InvoiceSchemaNormalizer)->normalize([
            'header' => ['taxid' => 'TAX-ID', 'unexpectedField' => 'value'],
            'body' => [['sstid' => '1234567890123']],
        ]);
    }

    public function test_documented_enum_values_outside_the_guide_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxMoadianV11InvoiceSchemaNormalizer)->normalize([
            'header' => ['inty' => 4],
            'body' => [['sstid' => '1234567890123']],
        ]);
    }

    public function test_integer_invoice_parameters_reject_fractional_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxMoadianV11InvoiceSchemaNormalizer)->normalize([
            'header' => [],
            'body' => [[
                'sstid' => '1234567890123',
                'am' => '1.5',
                'bsrn' => '12345',
            ]],
        ]);
    }

    public function test_timestamp_fields_must_be_integer_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxMoadianV11InvoiceSchemaNormalizer)->normalize([
            'header' => ['indatim' => '1700000000000.5'],
            'body' => [['sstid' => 1234567890123]],
            'payments' => [['pdt' => '1700000000000']],
        ]);
    }

    public function test_non_numeric_amounts_and_nested_values_are_rejected(): void
    {
        $normalizer = new TaxMoadianV11InvoiceSchemaNormalizer;

        try {
            $normalizer->normalize([
                'header' => [],
                'body' => [['sstid' => '1234567890123', 'fee' => 'not-a-number']],
            ]);
            $this->fail('A non-numeric amount must be rejected.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);

        $normalizer->normalize([
            'header' => [],
            'body' => [['sstid' => '1234567890123', 'sstt' => ['nested']]],
        ]);
    }

    public function test_non_object_lines_and_non_list_payments_are_rejected(): void
    {
        $normalizer = new TaxMoadianV11InvoiceSchemaNormalizer;

        try {
            $normalizer->normalize([
                'header' => [],
                'body' => ['not-an-object'],
            ]);
            $this->fail('A non-object invoice line must be rejected.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);

        $normalizer->normalize([
            'header' => [],
            'body' => [['sstid' => '1234567890123']],
            'payments' => ['iinn' => 125036],
        ]);
    }
}
