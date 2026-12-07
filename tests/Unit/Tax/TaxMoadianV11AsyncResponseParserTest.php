<?php

namespace Tests\Unit\Tax;

use App\Services\Tax\Protocol\TaxMoadianV11AsyncResponseParser;
use Tests\TestCase;
use UnexpectedValueException;

class TaxMoadianV11AsyncResponseParserTest extends TestCase
{
    public function test_it_parses_successful_receipts_in_the_requested_uid_order(): void
    {
        $first = '11111111-1111-4111-8111-111111111111';
        $second = '22222222-2222-4222-8222-222222222222';

        $result = (new TaxMoadianV11AsyncResponseParser())->parse([
            'result' => [
                [
                    'uid' => $second,
                    'referenceNumber' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
                    'errorCode' => null,
                    'errorDetail' => null,
                ],
                [
                    'uid' => $first,
                    'referenceNumber' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                    'errorCode' => null,
                    'errorDetail' => null,
                ],
            ],
        ], [$first, $second]);

        $this->assertSame([$first, $second], array_column($result, 'uid'));
        $this->assertSame('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', $result[0]['referenceNumber']);
    }

    public function test_it_preserves_documented_packet_rejection_details_without_accepting_a_receipt_id(): void
    {
        $uid = '11111111-1111-4111-8111-111111111111';

        $result = (new TaxMoadianV11AsyncResponseParser())->parse([
            'result' => [[
                'uid' => $uid,
                'referenceNumber' => null,
                'errorCode' => '5008',
                'errorDetail' => 'invalid.request.uid',
            ]],
        ], [$uid]);

        $this->assertNull($result[0]['referenceNumber']);
        $this->assertSame('5008', $result[0]['errorCode']);
        $this->assertSame('invalid.request.uid', $result[0]['errorDetail']);
    }

    public function test_it_rejects_duplicate_unexpected_missing_or_incomplete_receipts(): void
    {
        $parser = new TaxMoadianV11AsyncResponseParser();
        $uid = '11111111-1111-4111-8111-111111111111';
        $receipt = [
            'uid' => $uid,
            'referenceNumber' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'errorCode' => null,
            'errorDetail' => null,
        ];

        foreach ([
            ['result' => [$receipt, $receipt]],
            ['result' => [[...$receipt, 'uid' => '22222222-2222-4222-8222-222222222222']]],
            ['result' => []],
            ['result' => [[...$receipt, 'referenceNumber' => null]]],
        ] as $response) {
            try {
                $parser->parse($response, [$uid]);
                $this->fail('Malformed receipt data must be rejected.');
            } catch (UnexpectedValueException) {
                $this->assertTrue(true);
            }
        }
    }
}
