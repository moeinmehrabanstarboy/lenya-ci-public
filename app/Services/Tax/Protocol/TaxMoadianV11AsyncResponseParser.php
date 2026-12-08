<?php

namespace App\Services\Tax\Protocol;

use Illuminate\Support\Str;
use UnexpectedValueException;

/**
 * Validates async enqueue receipts before they are stored against the outbox.
 * It intentionally returns only the documented receipt fields.
 */
final class TaxMoadianV11AsyncResponseParser
{
    /**
     * @param  array<int, string>  $expectedUids
     * @return array<int, array{uid: string, referenceNumber: ?string, errorCode: ?string, errorDetail: ?string}>
     */
    public function parse(array $response, array $expectedUids): array
    {
        if ($expectedUids === [] || ! array_is_list($expectedUids)) {
            throw new UnexpectedValueException('The expected invoice UID list is empty or malformed.');
        }

        $expected = [];

        foreach ($expectedUids as $uid) {
            if (! is_string($uid) || ! Str::isUuid($uid) || isset($expected[$uid])) {
                throw new UnexpectedValueException('The expected invoice UID list contains an invalid or duplicate UID.');
            }

            $expected[$uid] = true;
        }

        $rows = $response['result'] ?? null;

        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new UnexpectedValueException('The asynchronous Moadian response does not contain a result list.');
        }

        $parsed = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                throw new UnexpectedValueException('The asynchronous Moadian response contains an invalid receipt item.');
            }

            $uid = $row['uid'] ?? null;

            if (! is_string($uid) || ! isset($expected[$uid]) || array_key_exists($uid, $parsed)) {
                throw new UnexpectedValueException('The asynchronous Moadian response contains an unexpected or duplicate UID.');
            }

            $referenceNumber = $row['referenceNumber'] ?? null;
            $errorCode = $row['errorCode'] ?? null;
            $errorDetail = $row['errorDetail'] ?? null;

            if ($referenceNumber !== null && (! is_string($referenceNumber) || ! Str::isUuid($referenceNumber))) {
                throw new UnexpectedValueException('The asynchronous Moadian response contains an invalid receipt reference number.');
            }

            if ($errorCode !== null && (! is_string($errorCode) || $errorCode === '' || strlen($errorCode) > 80)) {
                throw new UnexpectedValueException('The asynchronous Moadian response contains an invalid error code.');
            }

            if ($errorDetail !== null && (! is_string($errorDetail) || strlen($errorDetail) > 4000)) {
                throw new UnexpectedValueException('The asynchronous Moadian response contains invalid error details.');
            }

            if ($errorCode === null && $referenceNumber === null) {
                throw new UnexpectedValueException('A successful enqueue receipt must contain a reference number.');
            }

            $parsed[$uid] = [
                'uid' => $uid,
                'referenceNumber' => $referenceNumber,
                'errorCode' => $errorCode,
                'errorDetail' => $errorDetail,
            ];
        }

        if (count($parsed) !== count($expected)) {
            throw new UnexpectedValueException('The asynchronous Moadian response omitted one or more requested invoice UIDs.');
        }

        $ordered = [];

        foreach ($expectedUids as $uid) {
            $ordered[] = $parsed[$uid];
        }

        return $ordered;
    }
}
