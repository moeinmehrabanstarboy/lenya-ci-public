<?php

namespace App\Services\Operations;

use Illuminate\Validation\ValidationException;

final class BarcodeValue
{
    private const MAX_LENGTH = 512;

    private const GS1_FIXED_LENGTHS = [
        '00' => 18, '01' => 14, '02' => 14, '03' => 14,
        '11' => 6, '12' => 6, '13' => 6, '15' => 6, '16' => 6, '17' => 6,
        '20' => 2, '402' => 17,
        '410' => 13, '411' => 13, '412' => 13, '413' => 13,
        '414' => 13, '415' => 13, '416' => 13, '417' => 13,
        '422' => 3, '424' => 3, '425' => 3, '426' => 3,
        '8006' => 18, '8017' => 18, '8018' => 18, '8026' => 18,
    ];

    private const GS1_VARIABLE_RULES = [
        '10' => ['min' => 1, 'max' => 20, 'character_set' => 'x'],
        '21' => ['min' => 1, 'max' => 20, 'character_set' => 'x'],
        '22' => ['min' => 1, 'max' => 20, 'character_set' => 'x'],
        '30' => ['min' => 1, 'max' => 8, 'numeric' => true],
        '37' => ['min' => 1, 'max' => 8, 'numeric' => true],
        '90' => ['min' => 1, 'max' => 30, 'character_set' => 'x'],
        '91' => ['min' => 1, 'max' => 90, 'character_set' => 'x'],
        '92' => ['min' => 1, 'max' => 90, 'character_set' => 'x'],
        '93' => ['min' => 1, 'max' => 90, 'character_set' => 'x'],
        '94' => ['min' => 1, 'max' => 90, 'character_set' => 'x'],
        '95' => ['min' => 1, 'max' => 90, 'character_set' => 'x'],
        '96' => ['min' => 1, 'max' => 90, 'character_set' => 'x'],
        '97' => ['min' => 1, 'max' => 90, 'character_set' => 'x'],
        '98' => ['min' => 1, 'max' => 90, 'character_set' => 'x'],
        '99' => ['min' => 1, 'max' => 90, 'character_set' => 'x'],
        '235' => ['min' => 1, 'max' => 28, 'character_set' => 'x'],
        '240' => ['min' => 1, 'max' => 30, 'character_set' => 'x'],
        '241' => ['min' => 1, 'max' => 30, 'character_set' => 'x'],
        '242' => ['min' => 1, 'max' => 6, 'numeric' => true],
        '243' => ['min' => 1, 'max' => 20, 'character_set' => 'x'],
        '250' => ['min' => 1, 'max' => 30, 'character_set' => 'x'],
        '251' => ['min' => 1, 'max' => 30, 'character_set' => 'x'],
        '253' => ['min' => 13, 'max' => 30, 'numeric_prefix' => 13, 'suffix_character_set' => 'x', 'check_digit_length' => 13],
        '254' => ['min' => 1, 'max' => 20, 'character_set' => 'x'],
        '255' => ['min' => 13, 'max' => 25, 'numeric' => true, 'check_digit_length' => 13],
        '400' => ['min' => 1, 'max' => 30, 'character_set' => 'x'],
        '401' => ['min' => 1, 'max' => 30, 'character_set' => 'x'],
        '403' => ['min' => 1, 'max' => 30, 'character_set' => 'x'],
        '420' => ['min' => 1, 'max' => 20, 'character_set' => 'x'],
        '421' => ['min' => 4, 'max' => 12, 'numeric_prefix' => 3, 'suffix_character_set' => 'x'],
        '423' => ['min' => 4, 'max' => 15, 'numeric' => true],
        '427' => ['min' => 1, 'max' => 3, 'character_set' => 'x'],
        '7003' => ['min' => 10, 'max' => 10, 'numeric' => true, 'valid_lengths' => [10], 'date_time' => true],
        '7004' => ['min' => 0, 'max' => 4, 'numeric' => true],
        '7005' => ['min' => 1, 'max' => 12, 'character_set' => 'x'],
        '7006' => ['min' => 6, 'max' => 6, 'numeric' => true, 'valid_lengths' => [6], 'date' => true],
        '7007' => ['min' => 6, 'max' => 12, 'numeric' => true, 'valid_lengths' => [6, 12], 'date_pair' => true],
        '7008' => ['min' => 1, 'max' => 3, 'character_set' => 'x'],
        '7009' => ['min' => 1, 'max' => 10, 'character_set' => 'x'],
        '7010' => ['min' => 1, 'max' => 2, 'character_set' => 'x'],
        '7011' => ['min' => 6, 'max' => 10, 'numeric' => true, 'valid_lengths' => [6, 10], 'date_time' => true],
        '7020' => ['min' => 1, 'max' => 20, 'character_set' => 'x'],
        '7021' => ['min' => 1, 'max' => 20, 'character_set' => 'x'],
        '7022' => ['min' => 1, 'max' => 20, 'character_set' => 'x'],
        '8001' => ['min' => 14, 'max' => 14, 'numeric' => true, 'valid_lengths' => [14]],
        '8002' => ['min' => 1, 'max' => 20, 'character_set' => 'x'],
        '8003' => ['min' => 14, 'max' => 30, 'numeric_prefix' => 14, 'prefix_starts_with' => '0', 'suffix_character_set' => 'x', 'check_digit_length' => 14],
        '8004' => ['min' => 1, 'max' => 30, 'character_set' => 'x'],
        '8005' => ['min' => 6, 'max' => 6, 'numeric' => true, 'valid_lengths' => [6]],
        '8008' => ['min' => 8, 'max' => 12, 'numeric' => true, 'valid_lengths' => [8, 10, 12], 'date_time' => true],
        '8010' => ['min' => 5, 'max' => 30, 'character_set' => 'y'],
        '8011' => ['min' => 1, 'max' => 12, 'numeric' => true],
        '8012' => ['min' => 1, 'max' => 20, 'character_set' => 'x'],
        '8013' => ['min' => 1, 'max' => 25, 'character_set' => 'x'],
        '8019' => ['min' => 1, 'max' => 10, 'numeric' => true],
        '8030' => ['min' => 1, 'max' => 90, 'character_set' => 'z'],
    ];

    private const GS1_MEASURE_AI_PREFIXES = [
        '310', '311', '312', '313', '314', '315', '316',
        '320', '321', '322', '323', '324', '325', '326', '327',
        '330', '331', '332', '333', '334', '335', '336', '337',
        '340', '341', '342', '343', '344', '345', '346', '347',
        '350', '351', '352', '353', '354', '355', '356', '357',
        '360', '361', '362', '363', '364', '365', '366', '367',
    ];

    private const GS1_CHECK_DIGIT_AIS = [
        '00', '01', '02', '03', '402',
        '410', '411', '412', '413', '414', '415', '416', '417',
        '8017', '8018',
    ];

    private const GS1_DATE_AIS = ['11', '12', '13', '15', '16', '17'];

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
            'GS1' => 'GS1',
            'GS1DATAMATRIX' => 'GS1 DataMatrix',
            'GS1QRCODE' => 'GS1 QR Code',
            'QRCODE' => 'QR Code',
            'DATAMATRIX' => 'Data Matrix',
        ];

        return $canonical[$key] ?? null;
    }

    public static function looksLikeGs1(string $value, ?string $format = null): bool
    {
        $canonical = self::canonicalFormat($format);

        return in_array($canonical, [
            'GS1',
            'GS1-128',
            'GS1 DataMatrix',
            'GS1 QR Code',
            'GS1 DataBar',
            'GS1 DataBar Expanded',
            'GS1 DataBar Limited',
        ], true)
            || str_starts_with($value, ']C1')
            || str_starts_with($value, ']d2')
            || str_starts_with($value, ']Q3')
            || str_starts_with($value, ']e0')
            || preg_match('/^\\(\\d{2,4}\\)/', $value) === 1
            || str_contains($value, "\x1D");
    }

    /**
     * Validate GS1 values before they cross the resolver or catalog API boundary.
     * Company-internal AIs 90–99 are rejected by the parser; the client strips
     * those fields locally before making a request.
     *
     * @return array{is_gs1: bool, resolver_value: string|null, internal_ais: list<string>}
     */
    public static function prepareGs1ResolverValue(string $input, ?string $format = null): array
    {
        $input = self::normalize($input);
        if (! self::looksLikeGs1($input, $format)) {
            return ['is_gs1' => false, 'resolver_value' => $input, 'internal_ais' => []];
        }

        try {
            $parsed = self::parseGs1($input);
        } catch (ValidationException $exception) {
            $canonical = self::canonicalFormat($format);
            $isDataBar = in_array($canonical, [
                'GS1 DataBar',
                'GS1 DataBar Expanded',
                'GS1 DataBar Limited',
            ], true) || str_starts_with($input, ']e0');
            $bareGtin = str_starts_with($input, ']e0') ? substr($input, 3) : $input;

            if ($isDataBar && preg_match('/^\\d{14}$/', $bareGtin) === 1
                && self::hasValidMod10CheckDigit($bareGtin)) {
                return ['is_gs1' => true, 'resolver_value' => '(01)'.$bareGtin, 'internal_ais' => []];
            }

            throw $exception;
        }

        $containsPrivateAi = false;
        foreach (array_keys($parsed) as $ai) {
            if (preg_match('/^9[0-9]$/', (string) $ai) === 1) {
                $containsPrivateAi = true;
                break;
            }
        }
        if ($containsPrivateAi) {
            throw ValidationException::withMessages([
                'value' => 'شناسه‌های داخلی GS1 نباید به سرویس شناسایی ارسال شوند.',
            ]);
        }

        return ['is_gs1' => true, 'resolver_value' => $input, 'internal_ais' => []];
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
            'GS1', 'GS1-128', 'GS1 DataMatrix', 'GS1 QR Code' => self::validGs1($value),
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
     * Parse the supported GS1 application identifiers.
     *
     * Raw decoded content remains unchanged; this method exposes structured
     * attributes for supported, explicitly defined AI families only.
     *
     * @return array<string, string>
     */
    public static function parseGs1(string $value, ?int $currentYear = null): array
    {
        $currentYear ??= (int) gmdate('Y');
        $value = self::normalize($value);
        foreach ([']C1', ']d2', ']Q3', ']e0'] as $symbologyIdentifier) {
            if (str_starts_with($value, $symbologyIdentifier)) {
                $value = substr($value, 3);
                break;
            }
        }
        if ($value === '') {
            throw ValidationException::withMessages(['value' => 'داده GS1 خالی است.']);
        }

        $parsed = [];
        $addElement = static function (string $ai, string $data) use (&$parsed, $currentYear): void {
            if (array_key_exists($ai, $parsed)) {
                throw ValidationException::withMessages(['value' => 'شناسه کاربردی تکراری در داده GS1 مجاز نیست.']);
            }

            self::validateGs1AiData($ai, $data, self::gs1AiMetadata($ai), $currentYear);
            $parsed[$ai] = $data;
        };

        if (str_starts_with($value, '(')) {
            $offset = 0;
            while ($offset < strlen($value)) {
                if (preg_match('/^\\((\\d{2,4})\\)/', substr($value, $offset), $match) !== 1) {
                    throw ValidationException::withMessages(['value' => 'ساختار AI در داده GS1 معتبر نیست.']);
                }

                $ai = $match[1];
                $offset += strlen($match[0]);
                $next = strpos($value, '(', $offset);
                $end = $next === false ? strlen($value) : $next;
                $data = substr($value, $offset, $end - $offset);
                $addElement($ai, $data);
                $offset = $end;
            }

            self::validateGs1Associations($parsed);

            return $parsed;
        }

        $offset = 0;
        $length = strlen($value);
        $knownAis = self::gs1KnownAis();

        while ($offset < $length) {
            if ($value[$offset] === "\x1D") {
                if ($offset === 0 || $offset === $length - 1 || $value[$offset + 1] === "\x1D") {
                    throw ValidationException::withMessages(['value' => 'جداکننده GS1 در محل نامعتبر قرار گرفته است.']);
                }

                $offset++;

                continue;
            }

            $ai = null;
            foreach ($knownAis as $candidate) {
                // PHP converts numeric-string array keys (01, 10, 400, ...)
                // to integers. Restore the exact string before parsing so
                // leading zeroes and typed AI comparisons remain intact.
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

            $addElement($ai, $data);
        }

        self::validateGs1Associations($parsed);

        return $parsed;
    }

    /**
     * Determine whether a parsed GS1 value contains data beyond a product GTIN.
     *
     * @param  array<string, string>  $parsed
     */
    public static function hasSupplementalGs1Metadata(array $parsed): bool
    {
        foreach ($parsed as $ai => $data) {
            $normalizedAi = str_pad((string) $ai, 2, '0', STR_PAD_LEFT);
            if (! in_array($normalizedAi, ['01', '02', '03'], true) && $data !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate a value intended to identify the product, not an individual lot or unit.
     *
     * GS1 fields beyond the primary trade-item identifiers cannot be persisted
     * as the product's barcode. Resolver scans still retain their full metadata.
     *
     * @throws ValidationException
     */
    public static function assertProductIdentifier(
        string $value,
        ?string $format = null,
        string $errorField = 'value',
    ): string {
        $errorField = in_array($errorField, ['value', 'barcode'], true) ? $errorField : 'value';
        $validated = self::assertValid($value, $format);

        try {
            $prepared = self::prepareGs1ResolverValue($validated, $format);
            $safeValue = $prepared['resolver_value'] ?? null;

            if (! is_string($safeValue) || $safeValue === '') {
                throw ValidationException::withMessages([
                    $errorField => 'شناسه‌های داخلی GS1 به‌تنهایی شناسه کالا محسوب نمی‌شوند.',
                ]);
            }

            if (($prepared['is_gs1'] ?? false) !== true) {
                return $validated;
            }

            // DataBar readers may provide only a valid GTIN-14 without AI framing.
            $attributes = self::parseGs1($safeValue);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            if ($errorField !== 'value' && isset($errors['value'])) {
                throw ValidationException::withMessages([
                    $errorField => $errors['value'],
                ]);
            }
            throw $exception;
        }

        if (self::hasSupplementalGs1Metadata($attributes)) {
            throw ValidationException::withMessages([
                $errorField => 'بارکد اصلی کالا باید GTIN خالص باشد؛ بچ، سریال، تاریخ و ویژگی‌های تکمیلی به شناسه ردیابی مربوط هستند.',
            ]);
        }

        foreach (['01', '02', '03'] as $identifierAi) {
            if (isset($attributes[$identifierAi])) {
                return (string) $attributes[$identifierAi];
            }
        }

        throw ValidationException::withMessages([
            $errorField => 'داده GS1 باید یک GTIN اصلی معتبر داشته باشد.',
        ]);
    }

    /**
     * Enforce GS1 mandatory associations for the refurbishment/status AIs
     * currently supported by the scanner. Attribute values are not meaningful
     * without their required product or asset identifiers.
     *
     * @param  array<string, string>  $parsed
     */
    private static function validateGs1Associations(array $parsed): void
    {
        foreach (array_keys($parsed) as $ai) {
            if (preg_match('/^9\\d$/', (string) $ai) === 1) {
                throw ValidationException::withMessages([
                    'value' => 'شناسه‌های داخلی GS1 فقط در صف محلی اسکنر نگهداری می‌شوند.',
                ]);
            }
        }

        $hasTradeItemKey = isset($parsed['01']) !== isset($parsed['8006']);
        $hasGtin = isset($parsed['01']) !== isset($parsed['02']);

        foreach (['7003', '7005', '7006', '7007', '7008', '7009', '7010', '7011'] as $ai) {
            if (isset($parsed[$ai]) && ! $hasGtin) {
                throw ValidationException::withMessages([
                    'value' => 'این ویژگی GS1 باید همراه GTIN کالا یا محتویات واحد لجستیکی باشد.',
                ]);
            }
        }

        if (array_key_exists('7004', $parsed)
            && (! isset($parsed['01']) || ! array_key_exists('10', $parsed))) {
            throw ValidationException::withMessages([
                'value' => 'توان فعال GS1 باید همراه GTIN و شماره بچ یا لات باشد.',
            ]);
        }

        if (isset($parsed['7020'])
            && (! isset($parsed['416']) || ! $hasTradeItemKey)) {
            throw ValidationException::withMessages([
                'value' => 'شناسه بازسازی GS1 باید همراه شناسه محل و GTIN یا شناسه قطعه کالا باشد.',
            ]);
        }

        if (isset($parsed['7021']) && ! $hasTradeItemKey) {
            throw ValidationException::withMessages([
                'value' => 'وضعیت عملکرد GS1 باید همراه GTIN یا شناسه قطعه کالا باشد.',
            ]);
        }

        if (isset($parsed['7022']) && (! isset($parsed['7021']) || ! $hasTradeItemKey)) {
            throw ValidationException::withMessages([
                'value' => 'وضعیت بازبینی GS1 باید همراه وضعیت عملکرد و GTIN یا شناسه قطعه کالا باشد.',
            ]);
        }

        if (isset($parsed['8001']) && ! isset($parsed['01'])) {
            throw ValidationException::withMessages(['value' => 'ابعاد رول GS1 باید همراه GTIN کالا باشد.']);
        }

        if (isset($parsed['8005']) && ! $hasGtin) {
            throw ValidationException::withMessages(['value' => 'قیمت به‌ازای واحد GS1 باید همراه GTIN یا شناسه محتویات واحد لجستیکی باشد.']);
        }

        if (isset($parsed['8011']) && ! isset($parsed['8010'])) {
            throw ValidationException::withMessages(['value' => 'شماره سریال قطعه GS1 باید همراه شناسه قطعه باشد.']);
        }

        if (isset($parsed['8012']) && ! $hasTradeItemKey) {
            throw ValidationException::withMessages(['value' => 'نسخه نرم‌افزار GS1 باید همراه GTIN یا شناسه قطعه کالا باشد.']);
        }

        if (isset($parsed['8019']) && isset($parsed['8017']) === isset($parsed['8018'])) {
            throw ValidationException::withMessages(['value' => 'شماره نمونه خدمت GS1 باید همراه GSRN ارائه‌دهنده یا دریافت‌کننده باشد.']);
        }

        if (isset($parsed['8026']) && (
            ! isset($parsed['00']) || ! isset($parsed['37'])
            || isset($parsed['02']) || isset($parsed['8006'])
        )) {
            throw ValidationException::withMessages(['value' => 'محتوای ITIP به SSCC و تعداد نیاز دارد و با AI02 یا AI8006 سازگار نیست.']);
        }

        if (isset($parsed['8030'])) {
            $signatureAssociations = [
                isset($parsed['01']) && isset($parsed['21']),
                isset($parsed['8006']) && isset($parsed['21']),
                isset($parsed['8010']) && isset($parsed['8011']),
                isset($parsed['8003']),
                isset($parsed['8004']),
                isset($parsed['8017']),
                isset($parsed['8018']),
                isset($parsed['00']),
                isset($parsed['253']),
                isset($parsed['255']),
            ];
            if (count(array_filter($signatureAssociations)) !== 1) {
                throw ValidationException::withMessages(['value' => 'امضای دیجیتال GS1 باید دقیقاً با یکی از شناسه‌های شیء مجاز همراه باشد.']);
            }
        }
    }

    /**
     * @return list<string>
     */
    private static function gs1KnownAis(): array
    {
        $known = array_merge(
            array_keys(self::GS1_FIXED_LENGTHS),
            array_keys(self::GS1_VARIABLE_RULES),
        );

        foreach (self::GS1_MEASURE_AI_PREFIXES as $prefix) {
            for ($decimal = 0; $decimal <= 5; $decimal++) {
                $known[] = $prefix.$decimal;
            }
        }

        foreach (['390', '391', '392', '393'] as $prefix) {
            for ($decimal = 0; $decimal <= 9; $decimal++) {
                $known[] = $prefix.$decimal;
            }
        }

        $known = array_values(array_unique($known));
        usort($known, fn (string $left, string $right): int => strlen($right) <=> strlen($left));

        return $known;
    }

    /**
     * @return array{
     *   fixed: int|null,
     *   min: int,
     *   max: int,
     *   numeric: bool,
     *   numeric_prefix: int,
     *   suffix_character_set: string|null,
     *   character_set: string|null,
     *   check_digit_length: int,
     *   date: bool,
     *   prefix_starts_with: string|null,
     *   valid_lengths: list<int>|null,
     *   date_time: bool
     * }
     */
    private static function gs1AiMetadata(string $ai): array
    {
        $fixed = self::GS1_FIXED_LENGTHS[$ai] ?? null;
        if ($fixed !== null) {
            return [
                'fixed' => $fixed,
                'min' => $fixed,
                'max' => $fixed,
                'numeric' => true,
                'numeric_prefix' => 0,
                'suffix_character_set' => null,
                'character_set' => null,
                'check_digit_length' => in_array($ai, ['8006', '8026'], true) ? 14 : (in_array($ai, self::GS1_CHECK_DIGIT_AIS, true) ? $fixed : 0),
                'date' => in_array($ai, self::GS1_DATE_AIS, true),
                'prefix_starts_with' => null,
                'valid_lengths' => null,
                'date_time' => false,
                'date_pair' => false,
                'no_leading_zero' => false,
            ];
        }

        $rule = self::GS1_VARIABLE_RULES[$ai] ?? null;
        if ($rule !== null) {
            return [
                'fixed' => null,
                'min' => (int) $rule['min'],
                'max' => (int) $rule['max'],
                'numeric' => ($rule['numeric'] ?? false) === true,
                'numeric_prefix' => (int) ($rule['numeric_prefix'] ?? 0),
                'suffix_character_set' => $rule['suffix_character_set'] ?? null,
                'character_set' => $rule['character_set'] ?? null,
                'check_digit_length' => (int) ($rule['check_digit_length'] ?? 0),
                'date' => ($rule['date'] ?? false) === true,
                'prefix_starts_with' => $rule['prefix_starts_with'] ?? null,
                'valid_lengths' => $rule['valid_lengths'] ?? null,
                'date_time' => ($rule['date_time'] ?? false) === true,
                'date_pair' => ($rule['date_pair'] ?? false) === true,
                'no_leading_zero' => ($rule['no_leading_zero'] ?? false) === true,
            ];
        }

        foreach (self::GS1_MEASURE_AI_PREFIXES as $prefix) {
            if (str_starts_with($ai, $prefix) && preg_match('/^[0-5]$/', substr($ai, strlen($prefix))) === 1) {
                return [
                    'fixed' => 6,
                    'min' => 6,
                    'max' => 6,
                    'numeric' => true,
                    'numeric_prefix' => 0,
                    'suffix_character_set' => null,
                    'character_set' => null,
                    'check_digit_length' => 0,
                    'date' => false,
                    'prefix_starts_with' => null,
                    'valid_lengths' => null,
                    'date_time' => false,
                    'date_pair' => false,
                'no_leading_zero' => false,
                ];
            }
        }

        if (preg_match('/^39[02]\\d$/', $ai) === 1) {
            return [
                'fixed' => null, 'min' => 1, 'max' => 15, 'numeric' => true,
                'numeric_prefix' => 0, 'suffix_character_set' => null, 'character_set' => null,
                'check_digit_length' => 0, 'date' => false,
                'prefix_starts_with' => null, 'valid_lengths' => null, 'date_time' => false, 'date_pair' => false,
                'no_leading_zero' => false,
            ];
        }

        if (preg_match('/^39[13]\\d$/', $ai) === 1) {
            return [
                'fixed' => null, 'min' => 4, 'max' => 18, 'numeric' => true,
                'numeric_prefix' => 3, 'suffix_character_set' => null, 'character_set' => null,
                'check_digit_length' => 0, 'date' => false,
                'prefix_starts_with' => null, 'valid_lengths' => null, 'date_time' => false, 'date_pair' => false,
                'no_leading_zero' => false,
            ];
        }

        throw ValidationException::withMessages(['value' => 'شناسه کاربردی GS1 پشتیبانی نمی‌شود.']);
    }

    /**
     * @param array{
     *   fixed: int|null,
     *   min: int,
     *   max: int,
     *   numeric: bool,
     *   numeric_prefix: int,
     *   suffix_character_set: string|null,
     *   character_set: string|null,
     *   check_digit_length: int,
     *   date: bool,
     *   date_pair: bool,
     *   no_leading_zero: bool
     * } $meta
     */
    private static function validateGs1AiData(string $ai, string $data, array $meta, int $currentYear): void
    {
        $length = strlen($data);
        if ($length < $meta['min'] || $length > $meta['max']
            || ($meta['fixed'] !== null && $length !== $meta['fixed'])) {
            throw ValidationException::withMessages([
                'value' => 'طول داده شناسه کاربردی GS1 معتبر نیست.',
            ]);
        }

        if ($meta['numeric'] && $data !== '' && preg_match('/^\\d+$/', $data) !== 1) {
            throw ValidationException::withMessages([
                'value' => 'داده عددی شناسه کاربردی GS1 فقط باید رقم داشته باشد.',
            ]);
        }

        if ($meta['numeric_prefix'] > 0) {
            $prefix = substr($data, 0, $meta['numeric_prefix']);
            if ($meta['prefix_starts_with'] !== null && ! str_starts_with($prefix, $meta['prefix_starts_with'])) {
                throw ValidationException::withMessages(['value' => 'پیشوند شناسه GS1 معتبر نیست.']);
            }
            if (preg_match('/^\\d{'.$meta['numeric_prefix'].'}$/', $prefix) !== 1) {
                throw ValidationException::withMessages(['value' => 'پیشوند عددی GS1 معتبر نیست.']);
            }

            $suffix = substr($data, $meta['numeric_prefix']);
            if ($meta['suffix_character_set'] === 'x' && $suffix !== ''
                && preg_match('/^[!%-?A-Z_a-z"]+$/', $suffix) !== 1) {
                throw ValidationException::withMessages(['value' => 'پسوند متنی GS1 معتبر نیست.']);
            }
        } elseif ($meta['character_set'] === 'x'
            && preg_match('/^[!%-?A-Z_a-z"]+$/', $data) !== 1) {
            throw ValidationException::withMessages(['value' => 'داده متنی GS1 دارای نویسه غیرمجاز است.']);
        } elseif ($meta['character_set'] === 'y'
            && preg_match('/^[A-Z0-9\/#-]{5,30}$/', $data) !== 1) {
            throw ValidationException::withMessages(['value' => 'شناسه قطعه GS1 باید فقط حروف بزرگ، ارقام یا نویسه‌های مجاز داشته باشد.']);
        } elseif ($meta['character_set'] === 'z'
            && preg_match('/^[0-9A-Za-z_-]{1,90}$/', $data) !== 1) {
            throw ValidationException::withMessages(['value' => 'کد امضای دیجیتال GS1 دارای قالب نامعتبر است.']);
        }

        if ($meta['no_leading_zero'] && strlen($data) > 1 && str_starts_with($data, '0')) {
            throw ValidationException::withMessages(['value' => 'شماره سریال قطعه GS1 نباید با صفر آغاز شود.']);
        }

        // AI 8001 N13: face-out (0), face-in (1) or undefined (9).
        if ($ai === '8001' && ! in_array($data[12], ['0', '1', '9'], true)) {
            throw ValidationException::withMessages(['value' => 'جهت پیچش رول GS1 فقط می‌تواند 0، 1 یا 9 باشد.']);
        }

        if ($meta['check_digit_length'] > 0
            && ! self::hasValidMod10CheckDigit(substr($data, 0, $meta['check_digit_length']))) {
            throw ValidationException::withMessages(['value' => 'رقم کنترلی شناسه کاربردی GS1 معتبر نیست.']);
        }

        if ($meta['date'] && ! self::isValidGs1Date($data, $currentYear)) {
            throw ValidationException::withMessages(['value' => 'تاریخ شناسه کاربردی GS1 معتبر نیست.']);
        }

        if ($meta['date_pair']) {
            $dates = $length === 12
                ? [substr($data, 0, 6), substr($data, 6, 6)]
                : [$data];
            foreach ($dates as $date) {
                if (! self::isValidGs1Date($date, $currentYear)) {
                    throw ValidationException::withMessages(['value' => 'بازه تاریخ شناسه GS1 معتبر نیست.']);
                }
            }
            if (count($dates) === 2
                && strcmp(
                    self::gs1DateSortKey($dates[1], $currentYear),
                    self::gs1DateSortKey($dates[0], $currentYear),
                ) <= 0) {
                throw ValidationException::withMessages(['value' => 'تاریخ پایان بازه برداشت باید بعد از تاریخ شروع باشد.']);
            }
        }

        if ($meta['valid_lengths'] !== null && ! in_array($length, $meta['valid_lengths'], true)) {
            throw ValidationException::withMessages(['value' => 'طول فیلد اختیاری شناسه GS1 معتبر نیست.']);
        }

        if ($meta['date_time']) {
            $hour = (int) substr($data, 6, 2);
            $minute = $length >= 10 ? (int) substr($data, 8, 2) : 0;
            $second = $length >= 12 ? (int) substr($data, 10, 2) : 0;
            if (
                ! self::isValidGs1Date(substr($data, 0, 6), $currentYear)
                || $hour > 23
                || $minute > 59
                || $second > 59
            ) {
                throw ValidationException::withMessages(['value' => 'زمان تولید در شناسه GS1 معتبر نیست.']);
            }
        }
    }

    public static function gs1DateSortKey(string $value, int $currentYear): string
    {
        $twoDigitYear = (int) substr($value, 0, 2);
        $difference = $twoDigitYear - ($currentYear % 100);
        $year = intdiv($currentYear, 100) * 100 + $twoDigitYear;
        if ($difference >= 51) {
            $year -= 100;
        } elseif ($difference <= -50) {
            $year += 100;
        }

        $month = (int) substr($value, 2, 2);
        $day = (int) substr($value, 4, 2);
        $date = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
        $date = $day === 0
            ? $date->modify('last day of this month')
            : $date->modify('+'.($day - 1).' days');

        return $date->format('Ymd');
    }

    private static function isValidGs1Date(string $value, int $currentYear): bool
    {
        if (preg_match('/^\\d{6}$/', $value) !== 1) {
            return false;
        }

        $twoDigitYear = (int) substr($value, 0, 2);
        $difference = $twoDigitYear - ($currentYear % 100);
        $year = intdiv($currentYear, 100) * 100 + $twoDigitYear;

        // GS1 General Specifications §7.12: the encoded year is interpreted
        // relative to the current year within a 49-year past / 50-year future
        // window, rather than always assuming the 2000–2099 century.
        if ($difference >= 51) {
            $year -= 100;
        } elseif ($difference <= -50) {
            $year += 100;
        }
        $month = (int) substr($value, 2, 2);
        $day = (int) substr($value, 4, 2);

        if ($month < 1 || $month > 12 || $day > 31) {
            return false;
        }

        return $day === 0 || checkdate($month, $day, $year);
    }
}
