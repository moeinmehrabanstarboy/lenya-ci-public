<?php

namespace App\Services\Operations;

use Illuminate\Validation\ValidationException;

final class BarcodeValue
{
    private const MAX_LENGTH = 512;

    private const GS1_FIXED_LENGTHS = [
        '00' => 18,
        '01' => 14,
        '02' => 14,
        '11' => 6,
        '12' => 6,
        '13' => 6,
        '15' => 6,
        '16' => 6,
        '17' => 6,
        '20' => 2,
    ];

    private const GS1_VARIABLE_MAX_LENGTHS = [
        '10' => 20,
        '21' => 20,
        '30' => 8,
        '37' => 8,
        '240' => 30,
        '241' => 30,
    ];

    private const SUPPORTED_FORMATS = [
        'EAN13', 'EAN8', 'UPCA', 'UPCE', 'CODE128', 'CODE39',
        'ITF', 'ITF14', 'GS1128', 'CODE93', 'MICROQRCODE',
        'PDF417', 'AZTEC', 'DATABAR', 'GS1DATABAR',
        'DATABAREXP', 'DATABAREXPANDED', 'GS1DATABAREXP', 'GS1DATABAREXPANDED',
        'DATABARLTD', 'DATABARLIMITED', 'GS1DATABARLTD', 'GS1DATABARLIMITED',
        'QRCODE', 'DATAMATRIX',
    ];

    public static function normalize(string $value): string
    {
        // Keyboard-wedge readers commonly append Enter. Remove only line
        // terminators; spaces and leading zeroes can be meaningful data.
        return preg_replace('/(?:\r\n|[\r\n])+$/', '', $value) ?? $value;
    }

    public static function canonicalFormat(?string $format): ?string
    {
        if ($format === null || trim($format) === '') {
            return null;
        }

        $key = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $format) ?? '');
        $canonical = [
            'EAN13' => 'EAN-13',
            'EAN8' => 'EAN-8',
            'UPCA' => 'UPC-A',
            'UPCE' => 'UPC-E',
            'CODE128' => 'Code 128',
            'CODE39' => 'Code 39',
            'CODE93' => 'Code 93',
            'MICROQRCODE' => 'Micro QR Code',
            'PDF417' => 'PDF417',
            'AZTEC' => 'Aztec',
            'DATABAR' => 'GS1 DataBar',
            'GS1DATABAR' => 'GS1 DataBar',
            'DATABAREXP' => 'GS1 DataBar Expanded',
            'DATABAREXPANDED' => 'GS1 DataBar Expanded',
            'GS1DATABAREXP' => 'GS1 DataBar Expanded',
            'GS1DATABAREXPANDED' => 'GS1 DataBar Expanded',
            'DATABARLTD' => 'GS1 DataBar Limited',
            'DATABARLIMITED' => 'GS1 DataBar Limited',
            'GS1DATABARLTD' => 'GS1 DataBar Limited',
            'GS1DATABARLIMITED' => 'GS1 DataBar Limited',
            'ITF' => 'ITF',
            'ITF14' => 'ITF-14',
            'GS1128' => 'GS1-128',
            'QRCODE' => 'QR Code',
            'DATAMATRIX' => 'Data Matrix',
        ];

        return $canonical[$key] ?? null;
    }

    public static function assertValid(string $value, ?string $format = null): string
    {
        $value = self::normalize($value);
        $length = mb_strlen($value, 'UTF-8');

        if ($length < 1 || $length > self::MAX_LENGTH
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1C\x1E-\x1F]/', $value) === 1) {
            throw ValidationException::withMessages([
                'value' => 'مقدار بارکد خالی، بیش از حد طولانی یا دارای نویسه کنترلی نامعتبر است.',
            ]);
        }

        $canonical = self::canonicalFormat($format);
        if ($format !== null && trim($format) !== '' && $canonical === null) {
            throw ValidationException::withMessages([
                'format' => 'نوع بارکد پشتیبانی نمی‌شود.',
            ]);
        }

        $valid = match ($canonical) {
            'EAN-13' => preg_match('/^\d{13}$/', $value) === 1 && self::hasValidMod10CheckDigit($value),
            'EAN-8' => preg_match('/^\d{8}$/', $value) === 1 && self::hasValidMod10CheckDigit($value),
            'UPC-A' => preg_match('/^\d{12}$/', $value) === 1 && self::hasValidMod10CheckDigit($value),
            'UPC-E' => self::isValidUpcE($value),
            'Code 128' => preg_match('/^[\x20-\x7E]{1,128}$/', $value) === 1 || self::containsGs1Separator($value),
            'Code 39' => preg_match('/^[0-9A-Z .\/+\-$%]{1,80}$/', $value) === 1,
            'Code 93' => preg_match('/^[\x20-\x7E]{1,128}$/', $value) === 1,
            'ITF' => preg_match('/^\d{2,80}$/', $value) === 1 && strlen($value) % 2 === 0,
            'ITF-14' => preg_match('/^\d{14}$/', $value) === 1 && self::hasValidMod10CheckDigit($value),
            'GS1-128' => self::validGs1($value),
            'QR Code', 'Micro QR Code', 'Data Matrix', 'PDF417', 'Aztec',
            'GS1 DataBar', 'GS1 DataBar Expanded', 'GS1 DataBar Limited', null => true,
            default => false,
        };

        if (! $valid) {
            throw ValidationException::withMessages([
                'value' => 'ساختار یا رقم کنترلی بارکد با نوع اعلام‌شده سازگار نیست.',
            ]);
        }

        return $value;
    }

    public static function hasValidMod10CheckDigit(string $digits): bool
    {
        if (preg_match('/^\d+$/', $digits) !== 1 || strlen($digits) < 2) {
            return false;
        }

        $body = substr($digits, 0, -1);
        $expected = (int) substr($digits, -1);
        $sum = 0;
        $weight = 3;

        for ($index = strlen($body) - 1; $index >= 0; $index--) {
            $sum += ((int) $body[$index]) * $weight;
            $weight = $weight === 3 ? 1 : 3;
        }

        return ((10 - ($sum % 10)) % 10) === $expected;
    }

    private static function isValidUpcE(string $value): bool
    {
        if (preg_match('/^[01]\d{7}$/', $value) !== 1) {
            return false;
        }

        $numberSystem = $value[0];
        $digits = substr($value, 1, 6);
        $check = $value[7];
        $d1 = $digits[0];
        $d2 = $digits[1];
        $d3 = $digits[2];
        $d4 = $digits[3];
        $d5 = $digits[4];
        $d6 = $digits[5];

        $expanded = match ((int) $d6) {
            0, 1, 2 => $numberSystem.$d1.$d2.$d6.'0000'.$d3.$d4.$d5,
            3 => $numberSystem.$d1.$d2.$d3.'00000'.$d4.$d5,
            4 => $numberSystem.$d1.$d2.$d3.$d4.'00000'.$d5,
            default => $numberSystem.$d1.$d2.$d3.$d4.$d5.'0000'.$d6,
        };

        return strlen($expanded) === 11
            && self::hasValidMod10CheckDigit($expanded.$check);
    }

    private static function containsGs1Separator(string $value): bool
    {
        return str_contains($value, "\x1D");
    }

    private static function validGs1(string $value): bool
    {
        try {
            return count(self::parseGs1($value)) > 0;
        } catch (ValidationException) {
            return false;
        }
    }

    /**
     * Parse the supported, commonly used GS1 application identifiers.
     *
     * The raw decoded value is kept by the caller; this method returns only
     * a structured interpretation and never rewrites the stored identifier.
     *
     * @return array<string, string>
     */
    public static function parseGs1(string $value): array
    {
        $value = self::normalize($value);

        if (str_starts_with($value, ']C1')) {
            $value = substr($value, 3);
        }

        $parsed = [];

        if (str_starts_with($value, '(')) {
            $offset = 0;
            while ($offset < strlen($value)) {
                if (preg_match('/^\((\d{2,4})\)/', substr($value, $offset), $match) !== 1) {
                    throw ValidationException::withMessages(['value' => 'ساختار AI در داده GS1 معتبر نیست.']);
                }

                $ai = $match[1];
                $offset += strlen($match[0]);
                $meta = self::gs1AiMetadata($ai);
                $next = strpos($value, '(', $offset);
                $length = ($next === false ? strlen($value) : $next) - $offset;
                $data = substr($value, $offset, $length);

                self::validateGs1AiData($ai, $data, $meta);
                $parsed[$ai] = $data;
                $offset += $length;
            }

            return $parsed;
        }

        $offset = 0;
        $length = strlen($value);
        $knownAis = array_merge(
            array_keys(self::GS1_FIXED_LENGTHS),
            array_keys(self::GS1_VARIABLE_MAX_LENGTHS),
        );
        usort($knownAis, fn (string $left, string $right): int => strlen($right) <=> strlen($left));

        while ($offset < $length) {
            if ($value[$offset] === "\x1D") {
                $offset++;
                continue;
            }

            $ai = null;
            foreach ($knownAis as $candidate) {
                $candidate = (string) $candidate;
                if (substr($value, $offset, strlen($candidate)) === $candidate) {
                    $ai = $candidate;
                    break;
                }
            }

            if ($ai === null) {
                throw ValidationException::withMessages(['value' => 'شناسه کاربردی GS1 پشتیبانی نمی‌شود.']);
            }

            $offset += strlen($ai);
            $meta = self::gs1AiMetadata($ai);

            if ($meta['fixed'] !== null) {
                $data = substr($value, $offset, $meta['fixed']);
                if (strlen($data) !== $meta['fixed']) {
                    throw ValidationException::withMessages(['value' => 'داده یک شناسه ثابت GS1 ناقص است.']);
                }
                $offset += $meta['fixed'];
            } else {
                $separator = strpos($value, "\x1D", $offset);
                $end = $separator === false ? $length : $separator;
                $data = substr($value, $offset, $end - $offset);
                $offset = $end;
            }

            self::validateGs1AiData($ai, $data, $meta);
            $parsed[$ai] = $data;
        }

        return $parsed;
    }

    /**
     * @return array{fixed: int|null, max: int, numeric: bool}
     */
    private static function gs1AiMetadata(string $ai): array
    {
        if (isset(self::GS1_FIXED_LENGTHS[$ai])) {
            return ['fixed' => self::GS1_FIXED_LENGTHS[$ai], 'max' => self::GS1_FIXED_LENGTHS[$ai], 'numeric' => true];
        }

        if (isset(self::GS1_VARIABLE_MAX_LENGTHS[$ai])) {
            return ['fixed' => null, 'max' => self::GS1_VARIABLE_MAX_LENGTHS[$ai], 'numeric' => in_array($ai, ['30', '37'], true)];
        }

        throw ValidationException::withMessages(['value' => 'شناسه کاربردی GS1 پشتیبانی نمی‌شود.']);
    }

    /**
     * @param array{fixed: int|null, max: int, numeric: bool} $meta
     */
    private static function validateGs1AiData(string $ai, string $data, array $meta): void
    {
        $length = strlen($data);

        if ($length < 1 || $length > $meta['max']
            || ($meta['fixed'] !== null && $length !== $meta['fixed'])
            || ($meta['numeric'] && preg_match('/^\d+$/', $data) !== 1)) {
            throw ValidationException::withMessages([
                'value' => 'داده شناسه کاربردی GS1 از نظر طول یا ساختار معتبر نیست.',
            ]);
        }
    }
}
