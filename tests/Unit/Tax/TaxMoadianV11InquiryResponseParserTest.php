<?php

namespace Tests\Unit\Tax;

use App\Services\Tax\Protocol\TaxMoadianV11InquiryResponseParser;
use Tests\TestCase;
use UnexpectedValueException;

class TaxMoadianV11InquiryResponseParserTest extends TestCase
{
    public function test_it_parses_confirmed_successful_invoice_status(): void
    {
        $uid = '11111111-1111-4111-8111-111111111111';
        $reference = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $confirmation = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

        $result = (new TaxMoadianV11InquiryResponseParser())->parse([
            'signature' => null,
            'result' => [
                'uid' => null,
                'packetType' => 'INQUIRY_RESULT',
                'data' => [[
                    'uid' => $uid,
                    'referenceNumber' => $reference,
                    'status' => 'SUCCESS',
                    'data' => [
                        'confirmationReferenceId' => $confirmation,
                        'taxResult' => 'SUCCESS',
                    ],
                    'packetType' => 'RECEIVE_INVOICE_CONFIRM',
                    'fiscalId' => 'FM-TEST',
                ]],
            ],
        ], [$uid]);

        $this->assertSame('SUCCESS', $result[0]['status']);
        $this->assertSame($reference, $result[0]['referenceNumber']);
        $this->assertSame($confirmation, $result[0]['confirmationReferenceId']);
    }

    public function test_it_parses_provider_failure_without_treating_it_as_acceptance(): void
    {
        $uid = '11111111-1111-4111-8111-111111111111';

        $result = (new TaxMoadianV11InquiryResponseParser())->parse([
            'uid' => null,
            'packetType' => 'INQUIRY_RESULT',
            'data' => [[
                'uid' => $uid,
                'referenceNumber' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'status' => 'FAILED',
                'data' => [
                    'confirmationReferenceId' => null,
                    'taxResult' => 'memory-id.is.null',
                ],
                'packetType' => 'ERROR',
                'fiscalId' => null,
            ]],
        ], [$uid]);

        $this->assertSame('FAILED', $result[0]['status']);
        $this->assertSame('memory-id.is.null', $result[0]['taxResult']);
        $this->assertNull($result[0]['confirmationReferenceId']);
    }

    public function test_it_rejects_unknown_statuses_duplicate_uids_and_incomplete_inquiry_results(): void
    {
        $parser = new TaxMoadianV11InquiryResponseParser();
        $uid = '11111111-1111-4111-8111-111111111111';
        $row = [
            'uid' => $uid,
            'referenceNumber' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'status' => 'SUCCESS',
            'data' => ['taxResult' => 'SUCCESS'],
        ];

        foreach ([
            ['packetType' => 'OTHER', 'data' => [$row]],
            ['packetType' => 'INQUIRY_RESULT', 'data' => [[...$row, 'status' => 'UNKNOWN']]],
            ['packetType' => 'INQUIRY_RESULT', 'data' => [$row, $row]],
            ['packetType' => 'INQUIRY_RESULT', 'data' => []],
        ] as $packet) {
            try {
                $parser->parse($packet, [$uid]);
                $this->fail('Invalid inquiry response must be rejected.');
            } catch (UnexpectedValueException) {
                $this->assertTrue(true);
            }
        }
    }
}
