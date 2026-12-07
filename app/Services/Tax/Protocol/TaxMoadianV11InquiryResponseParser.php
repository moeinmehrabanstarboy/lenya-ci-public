<?php

namespace App\Services\Tax\Protocol;

use Illuminate\Support\Str;
use UnexpectedValueException;

/**
 * Parses the historical INQUIRY_RESULT envelope without retaining raw replies.
 */
final class TaxMoadianV11InquiryResponseParser
{
    /**
     * @param  array<int, string>  $expectedUids
     * @return array<int, array{
     *   uid: string,
     *   referenceNumber: ?string,
     *   status: string,
     *   taxResult: ?string,
     *   confirmationReferenceId: ?string,
     *   packetType: ?string,
     *   fiscalId: ?string
     * }>
     */
    public function parse(array $response, array $expectedUids = []): array
    {
        $packet = $response['result'] ?? $response;

        if (! is_array($packet) || ($packet['packetType'] ?? null) !== 'INQUIRY_RESULT') {
            throw new UnexpectedValueException('The Moadian response is not an INQUIRY_RESULT packet.');
        }

        $rows = $packet['data'] ?? null;

        if (! is_array($rows) || ! array_is_list($rows)) {
            throw new UnexpectedValueException('The Moadian inquiry result does not contain a data list.');
        }

        $expected = [];

        foreach ($expectedUids as $uid) {
            if (! is_string($uid) || ! Str::isUuid($uid) || isset($expected[$uid])) {
                throw new UnexpectedValueException('The expected inquiry UID list is invalid.');
            }

            $expected[$uid] = true;
        }

        $parsed = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                throw new UnexpectedValueException('The Moadian inquiry response contains an invalid result item.');
            }

            $uid = $row['uid'] ?? null;
            $status = $row['status'] ?? null;
            $referenceNumber = $row['referenceNumber'] ?? null;
            $data = $row['data'] ?? [];

            if (! is_string($uid)
                || ! Str::isUuid($uid)
                || ($expected !== [] && ! isset($expected[$uid]))
                || array_key_exists($uid, $parsed)) {
                throw new UnexpectedValueException('The Moadian inquiry response contains an unexpected or duplicate UID.');
            }

            if (! is_string($status) || ! in_array(strtoupper($status), ['PENDING', 'SUCCESS', 'FAILED'], true)) {
                throw new UnexpectedValueException('The Moadian inquiry response contains an unsupported status.');
            }

            if ($referenceNumber !== null && (! is_string($referenceNumber) || ! Str::isUuid($referenceNumber))) {
                throw new UnexpectedValueException('The Moadian inquiry response contains an invalid receipt reference number.');
            }

            if (! is_array($data)) {
                throw new UnexpectedValueException('The Moadian inquiry response contains invalid status details.');
            }

            $taxResult = $data['taxResult'] ?? null;
            $confirmationReferenceId = $data['confirmationReferenceId'] ?? null;
            $packetType = $row['packetType'] ?? null;
            $fiscalId = $row['fiscalId'] ?? null;

            if ($taxResult !== null && (! is_string($taxResult) || strlen($taxResult) > 255)) {
                throw new UnexpectedValueException('The Moadian inquiry response contains an invalid tax result.');
            }

            if ($confirmationReferenceId !== null
                && (! is_string($confirmationReferenceId) || ! Str::isUuid($confirmationReferenceId))) {
                throw new UnexpectedValueException('The Moadian inquiry response contains an invalid confirmation reference.');
            }

            if ($packetType !== null && (! is_string($packetType) || strlen($packetType) > 80)) {
                throw new UnexpectedValueException('The Moadian inquiry response contains an invalid packet type.');
            }

            if ($fiscalId !== null && (! is_string($fiscalId) || strlen($fiscalId) > 128)) {
                throw new UnexpectedValueException('The Moadian inquiry response contains an invalid fiscal-memory identifier.');
            }

            $parsed[$uid] = [
                'uid' => $uid,
                'referenceNumber' => $referenceNumber,
                'status' => strtoupper($status),
                'taxResult' => $taxResult,
                'confirmationReferenceId' => $confirmationReferenceId,
                'packetType' => $packetType,
                'fiscalId' => $fiscalId,
            ];
        }

        if ($expected !== [] && count($parsed) !== count($expected)) {
            throw new UnexpectedValueException('The Moadian inquiry response omitted one or more requested invoice UIDs.');
        }

        return array_values($parsed);
    }
}
