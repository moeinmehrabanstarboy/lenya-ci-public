<?php

namespace Tests\Unit\Tax;

use App\Services\Tax\Protocol\TaxIitpV79InvoiceSchemaNormalizer;
use InvalidArgumentException;
use Tests\TestCase;

class TaxIitpV79InvoiceSchemaNormalizerTest extends TestCase
{
    public function test_v79_uses_lowercase_fields_and_the_extended_field_inventory(): void
    {
        $normalizer = new TaxIitpV79InvoiceSchemaNormalizer;
        $invoice = $normalizer->normalize([
            'header' => [
                'taxid' => 'A111220E1B9155CB1F18C7',
                'indatim' => '1796668200000',
                'tins' => '1234567890',
                'insr' => '1',
                'nti1' => '1',
            ],
            'body' => [[
                'sstid' => '1234567890123',
                'am' => '2',
                'nw' => '1.2500',
                'ssrv' => '125.50',
                'cui' => 'CUSTOM-CODE',
                'vba' => '10.00',
            ]],
            'payments' => [[
                'iinn' => '123456',
                'pmt' => '1',
                'pdt' => '1796668200000',
                'pv' => '135.50',
            ]],
        ]);

        $this->assertSame('1', $invoice['header']['insr']);
        $this->assertSame('1', $invoice['header']['nti1']);
        $this->assertSame('1.2500', $invoice['body'][0]['nw']);
        $this->assertSame('125.50', $invoice['body'][0]['ssrv']);
        $this->assertSame('CUSTOM-CODE', $invoice['body'][0]['cui']);
        $this->assertSame('1', $invoice['payments'][0]['pmt']);
        $this->assertSame('1796668200000', $invoice['payments'][0]['pdt']);
        $this->assertSame('135.50', $invoice['payments'][0]['pv']);

        $json = $normalizer->encodeNormalized($invoice);
        $this->assertStringContainsString('"indati2m":null', $json);
        $this->assertStringContainsString('"tax17":null', $json);
    }

    public function test_v79_requires_a_22_character_hexadecimal_invoice_tax_id(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxIitpV79InvoiceSchemaNormalizer)->normalize([
            'header' => [
                'taxid' => 'NOT-A-TAX-ID',
                'indatim' => '1796668200000',
            ],
            'body' => [['sstid' => '1234567890123']],
        ]);
    }

    public function test_v79_requires_a_13_digit_unix_millisecond_issue_time(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxIitpV79InvoiceSchemaNormalizer)->normalize([
            'header' => [
                'taxid' => 'A111220E1B9155CB1F18C7',
                'indatim' => '20261207143000',
            ],
            'body' => [['sstid' => '1234567890123']],
        ]);
    }

    public function test_lifecycle_invoice_requires_a_distinct_reference_tax_id(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxIitpV79InvoiceSchemaNormalizer)->normalize([
            'header' => [
                'taxid' => 'A111220E1B9155CB1F18C7',
                'indatim' => '1796668200000',
                'ins' => '2',
                'irtaxid' => 'A111220E1B9155CB1F18C7',
            ],
            'body' => [['sstid' => '1234567890123']],
        ]);
    }

    public function test_legacy_casing_is_rejected_by_the_v79_schema(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TaxIitpV79InvoiceSchemaNormalizer)->normalize([
            'header' => [
                'taxid' => 'A111220E1B9155CB1F18C7',
                'indatim' => '1796668200000',
                'Indati2m' => '1796668200000',
            ],
            'body' => [['sstid' => '1234567890123']],
        ]);
    }
}
