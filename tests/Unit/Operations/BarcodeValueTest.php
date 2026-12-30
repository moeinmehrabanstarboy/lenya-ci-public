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

    public function test_gs1_parser_supports_all_element_string_carrier_prefixes(): void
    {
        $element = '010950600013435210LOT-42'."\x1D".'17251231';
        $expected = [
            '01' => '09506000134352',
            '10' => 'LOT-42',
            '17' => '251231',
        ];

        foreach ([']C1', ']d2', ']Q3', ']e0'] as $prefix) {
            self::assertSame($expected, BarcodeValue::parseGs1($prefix.$element));
        }

        self::assertSame('GS1 DataMatrix', BarcodeValue::canonicalFormat('GS1 DataMatrix'));
        self::assertSame('GS1 QR Code', BarcodeValue::canonicalFormat('GS1 QR Code'));
        self::assertSame('GS1', BarcodeValue::canonicalFormat('GS1'));
        self::assertTrue(BarcodeValue::looksLikeGs1($element."\x1D".'21SERIAL-01'));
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

    public function test_gs1_parser_matches_numeric_application_identifiers_as_strings(): void
    {
        $raw = ']C1010950600013435210LOT-42'."\x1D".'17251231'."\x1D".'400PO-2026-001';

        self::assertSame($raw, BarcodeValue::assertValid($raw, 'GS1-128'));
        self::assertSame([
            '01' => '09506000134352',
            '10' => 'LOT-42',
            '17' => '251231',
            '400' => 'PO-2026-001',
        ], BarcodeValue::parseGs1($raw));
        self::assertSame(
            ['01' => '09506000134352', '10' => 'LOT-42'],
            BarcodeValue::parseGs1('(01)09506000134352(10)LOT-42'),
        );
    }

    public function test_gs1_parser_supports_traceability_manufacturing_and_logistics_ai_families(): void
    {
        $raw = '(00)123456789012995672(01)09506000134352(03)09506000134352'
            .'(10)LOT-42(11)250101(12)250201(13)250301(15)251231(16)251130(17)251231'
            .'(20)01(21)SERIAL-01(22)RED(30)12(37)24'
            .'(235)TPX-REF(240)MFG-42(241)CUSTOMER-42(242)12345(243)PACK-01'
            .'(250)COMPONENT-01(251)SOURCE-01(253)1234567890128DOC-01'
            .'(254)WAREHOUSE-A(255)12345678901280001(400)PO-2026-001'
            .'(401)CONSIGNMENT-01(402)12345678901299569(403)ROUTE-A'
            .'(410)1234567890128(411)1234567890128(412)1234567890128'
            .'(413)1234567890128(414)1234567890128(415)1234567890128'
            .'(416)1234567890128(417)1234567890128(420)POST-001'
            .'(421)27680314(422)840(423)840276(424)840(425)840(426)840(427)BAY'
            .'(3103)001234(3202)000125(3902)12345(3912)84012345(3921)999(3931)840123';

        $parsed = BarcodeValue::parseGs1($raw);

        self::assertSame('123456789012995672', $parsed['00']);
        self::assertSame('09506000134352', $parsed['01']);
        self::assertSame('LOT-42', $parsed['10']);
        self::assertSame('SERIAL-01', $parsed['21']);
        self::assertSame('TPX-REF', $parsed['235']);
        self::assertSame('1234567890128DOC-01', $parsed['253']);
        self::assertSame('12345678901280001', $parsed['255']);
        self::assertSame('12345678901299569', $parsed['402']);
        self::assertSame('27680314', $parsed['421']);
        self::assertSame('001234', $parsed['3103']);
        self::assertSame('84012345', $parsed['3912']);
    }

    public function test_gs1_asset_and_production_identifiers_validate_their_precise_formats(): void
    {
        $parsed = BarcodeValue::parseGs1(
            '(8002)MOBILE-ID-001'
            .'(8003)00036000291452ASSET-RETURN-01'
            .'(8004)ASSET-INDIVIDUAL-001'
            .'(8006)000360002914520001'
            .'(8008)260126143015'
            .'(8017)123456789012995672'
        );

        self::assertSame('MOBILE-ID-001', $parsed['8002']);
        self::assertSame('00036000291452ASSET-RETURN-01', $parsed['8003']);
        self::assertSame('ASSET-INDIVIDUAL-001', $parsed['8004']);
        self::assertSame('000360002914520001', $parsed['8006']);
        self::assertSame('260126143015', $parsed['8008']);
        self::assertSame('123456789012995672', $parsed['8017']);

        foreach ([
            '(8003)10036000291452ASSET-01',
            '(8006)000360002914530001',
            '(8008)260126241000',
            '(8008)260126146099',
            '(8017)123456789012995676',
        ] as $invalid) {
            try {
                BarcodeValue::parseGs1($invalid);
                self::fail('Invalid GS1 asset and time identifiers must be rejected.');
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_gs1_two_digit_dates_use_the_current_century_rolling_window(): void
    {
        self::assertSame(
            ['17' => '000229'],
            BarcodeValue::parseGs1('(17)000229', 2026),
        );
        self::assertSame(
            ['17' => '760229'],
            BarcodeValue::parseGs1('(17)760229', 2076),
        );
        self::assertSame(
            ['8008' => '000229143015'],
            BarcodeValue::parseGs1('(8008)000229143015', 2026),
        );

        try {
            BarcodeValue::parseGs1('(8008)000229143015', 2076);
            self::fail('GS1 date-time must use the same century window as date AIs.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }

        try {
            BarcodeValue::parseGs1('(17)000229', 2076);
            self::fail('The year 00 resolves to 2100 in 2076 and must not accept February 29.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }
    }

    public function test_gs1_date_sort_keys_resolve_two_digit_years_across_the_rolling_century_window(): void
    {
        self::assertSame('19770101', BarcodeValue::gs1DateSortKey('770101', 2026));
        self::assertSame('20270101', BarcodeValue::gs1DateSortKey('270101', 2026));
        self::assertSame('20760101', BarcodeValue::gs1DateSortKey('760101', 2026));
        self::assertLessThan(
            BarcodeValue::gs1DateSortKey('270101', 2026),
            BarcodeValue::gs1DateSortKey('770101', 2026),
        );
        self::assertLessThan(
            BarcodeValue::gs1DateSortKey('760101', 2026),
            BarcodeValue::gs1DateSortKey('770101', 2026),
        );
    }

    public function test_gs1_sector_date_application_identifiers_validate_optional_dates_and_times(): void
    {
        $currentYear = 2026;
        $gtin = '00036000291452';

        self::assertSame(
            ['01' => $gtin, '7003' => '2603011430'],
            BarcodeValue::parseGs1('(01)'.$gtin.'(7003)2603011430', $currentYear),
        );
        self::assertSame(
            ['01' => $gtin, '7006' => '260301'],
            BarcodeValue::parseGs1('(01)'.$gtin.'(7006)260301', $currentYear),
        );
        self::assertSame(
            ['01' => $gtin, '7007' => '260301260331'],
            BarcodeValue::parseGs1('(01)'.$gtin.'(7007)260301260331', $currentYear),
        );
        self::assertSame(
            ['01' => $gtin, '7007' => '260301'],
            BarcodeValue::parseGs1('(01)'.$gtin.'(7007)260301', $currentYear),
        );
        self::assertSame(
            ['01' => $gtin, '7011' => '2603011430'],
            BarcodeValue::parseGs1('(01)'.$gtin.'(7011)2603011430', $currentYear),
        );
        self::assertSame(
            ['01' => $gtin, '7011' => '260301'],
            BarcodeValue::parseGs1('(01)'.$gtin.'(7011)260301', $currentYear),
        );
        self::assertSame(
            ['01' => $gtin, '7007' => '260301260331', '10' => 'LOT-7007'],
            BarcodeValue::parseGs1("01000360002914527007260301260331\x1D10LOT-7007", $currentYear),
        );

        foreach ([
            '(01)00036000291452(7003)2603012460',
            '(01)00036000291452(7006)260229',
            '(01)00036000291452(7007)260301260229',
            '(01)00036000291452(7007)26030126033',
            '(01)00036000291452(7011)2603012460',
            '(01)00036000291452(7011)260301123',
        ] as $invalid) {
            try {
                BarcodeValue::parseGs1($invalid, $currentYear);
                self::fail('Malformed sector-specific GS1 date values must be rejected: '.$invalid);
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_gs1_sector_date_application_identifiers_require_fnc1_before_following_attributes(): void
    {
        $currentYear = 2026;
        $gtin = '00036000291452';

        self::assertSame(
            ['01' => $gtin, '7006' => '260301', '10' => 'LOT-FROZEN'],
            BarcodeValue::parseGs1("01000360002914527006260301\x1D10LOT-FROZEN", $currentYear),
        );
        self::assertSame(
            ['01' => $gtin, '7003' => '2603011430', '10' => 'LOT-EXPIRY'],
            BarcodeValue::parseGs1("010003600029145270032603011430\x1D10LOT-EXPIRY", $currentYear),
        );
        self::assertSame(
            ['01' => $gtin, '7011' => '2603011430', '10' => 'LOT-TEST'],
            BarcodeValue::parseGs1("010003600029145270112603011430\x1D10LOT-TEST", $currentYear),
        );

        try {
            BarcodeValue::parseGs1('0100036000291452701126030110LOT-FROZEN', $currentYear);
            self::fail('AI 7011 must be terminated before the next variable-length GS1 attribute.');
        } catch (ValidationException) {
            self::assertTrue(true);
        }
    }

    public function test_gs1_refurbishment_and_asset_status_identifiers_preserve_x82_data(): void
    {
        self::assertSame(
            ['01' => '00036000291452', '416' => '9506000134352', '7020' => 'REFURB-LOT-26'],
            BarcodeValue::parseGs1('(01)00036000291452(416)9506000134352(7020)REFURB-LOT-26'),
        );
        self::assertSame(
            ['01' => '00036000291452', '7021' => 'FUNCTIONAL-A'],
            BarcodeValue::parseGs1('(01)00036000291452(7021)FUNCTIONAL-A'),
        );
        self::assertSame(
            ['01' => '00036000291452', '7021' => 'FUNCTIONAL-A', '7022' => 'REVISION-02'],
            BarcodeValue::parseGs1('(01)00036000291452(7021)FUNCTIONAL-A(7022)REVISION-02'),
        );
        self::assertSame(
            [
                '01' => '00036000291452',
                '416' => '9506000134352',
                '7020' => 'REFURB-LOT-26',
                '7021' => 'FUNCTIONAL-A',
                '7022' => 'REVISION-02',
                '10' => 'LOT-ITEM',
            ],
            BarcodeValue::parseGs1("010003600029145241695060001343527020REFURB-LOT-26\x1D7021FUNCTIONAL-A\x1D7022REVISION-02\x1D10LOT-ITEM"),
        );

        foreach ([
            '(7020)',
            '(7020)REFURB-LOT-26',
            '(7020)REFURB-LOT-26(01)00036000291452',
            '(7021)FUNCTIONAL-A',
            '(7022)REVISION-02(01)00036000291452',
            '(7022)REVISION-02(7021)FUNCTIONAL-A',
            '(7021)STATUS|INVALID',
            '(7022)123456789012995678901',
        ] as $invalid) {
            try {
                BarcodeValue::parseGs1($invalid);
                self::fail('Invalid refurbishment/status values must be rejected: '.$invalid);
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_gs1_seafood_and_production_application_identifiers_validate_numeric_and_x82_bounds(): void
    {
        $gtin = '00036000291452';

        self::assertSame(
            ['01' => $gtin, '10' => 'LOT-FOOD', '7004' => '1234'],
            BarcodeValue::parseGs1('(01)'.$gtin.'(10)LOT-FOOD(7004)1234'),
        );
        self::assertSame(
            ['01' => $gtin, '10' => 'LOT-FOOD', '7004' => ''],
            BarcodeValue::parseGs1('(01)'.$gtin.'(10)LOT-FOOD(7004)'),
        );
        self::assertSame(
            ['01' => $gtin, '7005' => 'AREA-27'],
            BarcodeValue::parseGs1('(01)'.$gtin.'(7005)AREA-27'),
        );
        self::assertSame(
            ['01' => $gtin, '7008' => 'COD'],
            BarcodeValue::parseGs1('(01)'.$gtin.'(7008)COD'),
        );
        self::assertSame(
            ['01' => $gtin, '7009' => 'TRAWL-01'],
            BarcodeValue::parseGs1('(01)'.$gtin.'(7009)TRAWL-01'),
        );
        self::assertSame(
            ['01' => $gtin, '7010' => '03'],
            BarcodeValue::parseGs1('(01)'.$gtin.'(7010)03'),
        );

        self::assertSame(
            [
                '01' => $gtin,
                '10' => 'LOT-FOOD',
                '7004' => '',
                '7005' => 'AREA-27',
                '7008' => 'COD',
                '7009' => 'TRAWL-01',
                '7010' => '03',
            ],
            BarcodeValue::parseGs1("010003600029145210LOT-FOOD\x1D7004\x1D7005AREA-27\x1D7008COD\x1D7009TRAWL-01\x1D701003"),
        );

        foreach ([
            '(01)00036000291452(10)LOT-FOOD(7004)12345',
            '(01)00036000291452(10)LOT-FOOD(7004)12A',
            '(01)00036000291452(7005)AREA-TOO-LONG-123',
            '(01)00036000291452(7005)AREA|INVALID',
            '(01)00036000291452(7008)CODX',
            '(01)00036000291452(7009)TOO-LONG-GEAR-01',
            '(01)00036000291452(7010)ABC',
        ] as $invalid) {
            try {
                BarcodeValue::parseGs1($invalid);
                self::fail('Out-of-range GS1 seafood or production data must be rejected: '.$invalid);
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }

        foreach ([
            '(7004)1234(10)LOT-FOOD',
            '(7005)AREA-27',
            '(7008)COD',
        ] as $missingAssociation) {
            try {
                BarcodeValue::parseGs1($missingAssociation);
                self::fail('GS1 sector attributes must include their mandatory association.');
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_gs1_roll_price_component_and_model_identifiers_enforce_format_and_associations(): void
    {
        foreach ([['0', '0'], ['1', '8'], ['9', '9']] as [$direction, $splices]) {
            $dimensions = '123456789012'.$direction.$splices;
            self::assertSame(
                ['01' => '00036000291452', '8001' => $dimensions],
                BarcodeValue::parseGs1('(01)00036000291452(8001)'.$dimensions),
            );
        }
        self::assertSame(
            ['01' => '00036000291452', '8005' => '123456'],
            BarcodeValue::parseGs1('(01)00036000291452(8005)123456'),
        );
        self::assertSame(
            ['02' => '00036000291452', '8005' => '123456'],
            BarcodeValue::parseGs1('(02)00036000291452(8005)123456'),
        );
        self::assertSame(
            ['8010' => 'CPID-ABC'],
            BarcodeValue::parseGs1('(8010)CPID-ABC'),
        );
        self::assertSame(
            ['8010' => 'CPID-ABC', '8011' => '12345'],
            BarcodeValue::parseGs1('(8010)CPID-ABC(8011)12345'),
        );
        self::assertSame(
            ['01' => '00036000291452', '8012' => 'VERSION-1'],
            BarcodeValue::parseGs1('(01)00036000291452(8012)VERSION-1'),
        );
        self::assertSame(
            ['8006' => '000360002914520001', '8012' => 'VERSION-1'],
            BarcodeValue::parseGs1('(8006)000360002914520001(8012)VERSION-1'),
        );
        self::assertSame(
            ['8013' => 'MODEL-2026'],
            BarcodeValue::parseGs1('(8013)MODEL-2026'),
        );
        self::assertSame(
            ['8010' => 'CPID-ABC', '8011' => '0'],
            BarcodeValue::parseGs1('(8010)CPID-ABC(8011)0'),
        );
        self::assertSame(
            ['8013' => 'Model-Ref_02/abc'],
            BarcodeValue::parseGs1('(8013)Model-Ref_02/abc'),
        );

        self::assertSame(
            [
                '01' => '00036000291452',
                '8001' => '12345678901299',
                '8005' => '123456',
                '8010' => 'CPID-ABC',
                '8011' => '12345',
                '8012' => 'VERSION-1',
                '8013' => 'MODEL-2026',
            ],
            BarcodeValue::parseGs1(
                ']C10100036000291452800112345678901299'.
                "\x1D".'8005123456'.
                "\x1D".'8010CPID-ABC'.
                "\x1D".'801112345'.
                "\x1D".'8012VERSION-1'.
                "\x1D".'8013MODEL-2026',
            ),
        );

        foreach ([
            '(01)00036000291452(8001)1234567890123',
            '(01)00036000291452(8001)12345678901289',
            '(01)00036000291452(02)00036000291452(8005)123456',
            '(01)00036000291452(8006)000360002914520001(8012)VERSION-1',
            '(01)00036000291452(8005)12345',
            '(8001)12345678901299',
            '(8005)123456',
            '(8010)cpid-lower',
            '(8011)12345',
            '(8010)CPID-ABC(8011)12A3',
            '(8012)VERSION-1',
        ] as $invalid) {
            try {
                BarcodeValue::parseGs1($invalid);
                self::fail('Invalid GS1 roll, price or component/part data must be rejected: '.$invalid);
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_gs1_service_relation_instance_number_requires_provider_or_recipient_gsrn(): void
    {
        $gsrn = '000000000000000000';

        self::assertSame(
            ['8017' => $gsrn, '8019' => '12345'],
            BarcodeValue::parseGs1('(8017)'.$gsrn.'(8019)12345'),
        );
        self::assertSame(
            ['8018' => $gsrn, '8019' => '9876543210'],
            BarcodeValue::parseGs1('(8018)'.$gsrn.'(8019)9876543210'),
        );

        foreach ([
            '(8019)12345',
            '(8017)'.$gsrn.'(8018)'.$gsrn.'(8019)12345',
            '(8017)'.$gsrn.'(8019)12345678901',
        ] as $invalid) {
            try {
                BarcodeValue::parseGs1($invalid);
                self::fail('GS1 service relation instance numbers require a valid GSRN and up to ten digits.');
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_gs1_itip_content_ai_requires_sscc_and_count_and_validates_embedded_gtin(): void
    {
        $sscc = '123456789012995672';
        $itipContent = '000360002914520101';

        self::assertSame(
            ['00' => $sscc, '37' => '2', '8026' => $itipContent],
            BarcodeValue::parseGs1('(00)'.$sscc.'(37)2(8026)'.$itipContent),
        );

        foreach ([
            '(37)2(8026)'.$itipContent,
            '(00)'.$sscc.'(8026)'.$itipContent,
            '(00)'.$sscc.'(37)2(02)00036000291452(8026)'.$itipContent,
            '(00)'.$sscc.'(37)2(8006)000360002914520001(8026)'.$itipContent,
            '(00)'.$sscc.'(37)2(8026)000360002914530101',
        ] as $invalid) {
            try {
                BarcodeValue::parseGs1($invalid);
                self::fail('Invalid AI8026 association or embedded GTIN must be rejected.');
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_gs1_digital_signature_ai_validates_z_data_and_exactly_one_association(): void
    {
        $gtin = '00036000291452';
        $serial = 'SERIAL-01';
        $signature = 'Sig_09-ABC';

        self::assertSame(
            ['01' => $gtin, '21' => $serial, '8030' => $signature],
            BarcodeValue::parseGs1('(01)'.$gtin.'(21)'.$serial.'(8030)'.$signature),
        );
        self::assertSame(
            ['8010' => 'CPID-ABC', '8011' => '12345', '8030' => 'A1_b-2'],
            BarcodeValue::parseGs1('(8010)CPID-ABC(8011)12345(8030)A1_b-2'),
        );

        foreach ([
            '(8030)SIG-ONLY',
            '(01)'.$gtin.'(21)'.$serial.'(8003)'.$gtin.'(8030)'.$signature,
            '(01)'.$gtin.'(21)'.$serial.'(8030)INVALID.SIGNATURE',
            '(01)'.$gtin.'(21)'.$serial.'(8030)'.str_repeat('A', 91),
        ] as $invalid) {
            try {
                BarcodeValue::parseGs1($invalid);
                self::fail('Invalid GS1 digital signature data or association must be rejected.');
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_company_internal_gs1_ais_are_rejected_by_the_server_resolver_parser(): void
    {
        foreach ([
            '(90)PRIVATE-ORG-DATA',
            '(91)PRIVATE-ORG-DATA',
            '(99)PRIVATE-ORG-DATA',
        ] as $internalValue) {
            try {
                BarcodeValue::parseGs1($internalValue);
                self::fail('Company-internal GS1 AIs must not be accepted by the shared server resolver.');
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_gs1_parser_enforces_separator_uniqueness_and_calendar_dates(): void
    {
        $raw = ']C1010950600013435210LOT-42'."\x1D".'21SERIAL-01'."\x1D".'400PO-2026-001';

        self::assertSame([
            '01' => '09506000134352',
            '10' => 'LOT-42',
            '21' => 'SERIAL-01',
            '400' => 'PO-2026-001',
        ], BarcodeValue::parseGs1($raw));

        foreach ([
            '(01)09506000134352(01)09506000134352',
            $raw."\x1D",
            "\x1D".$raw,
            '(17)251332',
            '(17)251231(17)260101',
            '(3931)840ABC',
            '(3912)84012A',
        ] as $invalid) {
            try {
                BarcodeValue::parseGs1($invalid);
                self::fail('Malformed GS1 data must be rejected.');
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_unknown_gs1_application_identifier_is_not_silently_accepted(): void
    {
        $this->expectException(ValidationException::class);
        BarcodeValue::assertValid(']C188123456789012995678', 'GS1-128');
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

    public function test_prepare_gs1_resolver_value_rejects_internal_ais_and_supports_databar_gtin(): void
    {
        $gtin = '00036000291452';

        self::assertSame([
            'is_gs1' => true,
            'resolver_value' => '(01)'.$gtin,
            'internal_ais' => [],
        ], BarcodeValue::prepareGs1ResolverValue($gtin, 'GS1 DataBar'));

        self::assertSame([
            'is_gs1' => true,
            'resolver_value' => '(01)'.$gtin,
            'internal_ais' => [],
        ], BarcodeValue::prepareGs1ResolverValue(']e0'.$gtin));

        self::assertSame([
            'is_gs1' => false,
            'resolver_value' => 'RAW-CODE-1',
            'internal_ais' => [],
        ], BarcodeValue::prepareGs1ResolverValue('RAW-CODE-1', 'Code 128'));

        foreach (['(90)PRIVATE-ORG-DATA', '(91)PRIVATE-ORG-DATA', '(99)PRIVATE-ORG-DATA'] as $privateValue) {
            try {
                BarcodeValue::prepareGs1ResolverValue($privateValue, 'GS1-128');
                self::fail('Private company AIs must not cross the server API boundary.');
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_gs1_harvest_date_range_requires_a_later_end_date_across_year_boundaries(): void
    {
        self::assertSame(
            ['01' => '00036000291452', '7007' => '261231270101'],
            BarcodeValue::parseGs1('(01)00036000291452(7007)261231270101', 2026),
        );

        foreach (['(01)00036000291452(7007)270101261231', '(01)00036000291452(7007)260101260101'] as $invalid) {
            try {
                BarcodeValue::parseGs1($invalid, 2026);
                self::fail('GS1 harvest date range end must follow its start.');
            } catch (ValidationException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_only_primary_gtin_application_identifiers_are_product_barcode_metadata(): void
    {
        self::assertFalse(BarcodeValue::hasSupplementalGs1Metadata([
            '01' => '00036000291452',
        ]));
        self::assertFalse(BarcodeValue::hasSupplementalGs1Metadata([
            '02' => '00036000291452',
        ]));
        self::assertTrue(BarcodeValue::hasSupplementalGs1Metadata([
            '01' => '00036000291452',
            '10' => 'LOT-42',
        ]));
        self::assertTrue(BarcodeValue::hasSupplementalGs1Metadata([
            '01' => '00036000291452',
            '17' => '251231',
        ]));
        self::assertTrue(BarcodeValue::hasSupplementalGs1Metadata([
            '01' => '00036000291452',
            '21' => 'SERIAL-001',
        ]));
    }

    public function test_product_identifiers_normalize_gtin_only_gs1_and_reject_supplemental_attributes(): void
    {
        self::assertSame(
            '00036000291452',
            BarcodeValue::assertProductIdentifier('(01)00036000291452', 'GS1-128'),
        );
        self::assertSame(
            '00036000291452',
            BarcodeValue::assertProductIdentifier(']e000036000291452', 'GS1 DataBar'),
        );
        self::assertSame(
            '036000291452',
            BarcodeValue::assertProductIdentifier('036000291452'),
        );

        foreach ([
            '(01)00036000291452(10)LOT-42',
            '(01)00036000291452(17)251231',
            '(01)00036000291452(21)SERIAL-001',
        ] as $value) {
            try {
                BarcodeValue::assertProductIdentifier($value, 'GS1-128', 'barcode');
                self::fail('Supplemental GS1 data must not be stored as a product identifier.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('barcode', $exception->errors());
            }
        }
    }

    public function test_supplemental_gs1_metadata_detects_non_gtin_values(): void
    {
        self::assertFalse(BarcodeValue::hasSupplementalGs1Metadata([]));
        self::assertFalse(BarcodeValue::hasSupplementalGs1Metadata([
            '01' => '00036000291452',
        ]));
        self::assertFalse(BarcodeValue::hasSupplementalGs1Metadata([
            '02' => '00036000291452',
        ]));
        self::assertTrue(BarcodeValue::hasSupplementalGs1Metadata([
            '01' => '00036000291452',
            '10' => 'LOT-42',
        ]));
        self::assertTrue(BarcodeValue::hasSupplementalGs1Metadata([
            '01' => '00036000291452',
            '17' => '251231',
        ]));
        self::assertTrue(BarcodeValue::hasSupplementalGs1Metadata([
            '01' => '00036000291452',
            '21' => 'SERIAL-001',
        ]));
        self::assertTrue(BarcodeValue::hasSupplementalGs1Metadata([
            '01' => '00036000291452',
            '3103' => '001250',
        ]));
    }
}
