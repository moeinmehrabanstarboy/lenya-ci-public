import assert from 'node:assert/strict';
import test from 'node:test';

import {
    KeyboardWedgeAdapter,
    MultiScanSession,
    hasValidMod10CheckDigit,
    isGs1InternalAi,
    hasGs1SupplementalMetadata,
    looksLikeGs1,
    normalizeScanValue,
    parseGs1ElementString,
    prepareGs1ResolverValue,
    validateScanValue,
} from '../../../resources/js/lib/universal-scanner-core.mjs';

void test('scan values remain strings and leading zeroes are preserved', () => {
    assert.equal(normalizeScanValue('0012345678905\r\n'), '0012345678905');
    assert.equal(normalizeScanValue(' CODE 39 '), ' CODE 39 ');
    assert.equal(validateScanValue('0012345678905').value, '0012345678905');
});

void test('EAN, UPC and ITF formats validate structure and check digits', () => {
    assert.equal(validateScanValue('4006381333931', 'EAN-13').format, 'EAN-13');
    assert.equal(validateScanValue('96385074', 'EAN-8').format, 'EAN-8');
    assert.equal(validateScanValue('036000291452', 'UPC-A').format, 'UPC-A');
    assert.equal(hasValidMod10CheckDigit('4006381333931'), true);
    assert.equal(validateScanValue('123456', 'ITF').value, '123456');
    assert.throws(() => validateScanValue('4006381333932', 'EAN-13'));
    assert.throws(() => validateScanValue('12345', 'ITF'));
});

void test('ITF-14 requires exactly fourteen digits and a valid check digit', () => {
    assert.equal(
        validateScanValue('10012345000017', 'ITF-14').value,
        '10012345000017',
    );
    assert.throws(() => validateScanValue('10012345000018', 'ITF-14'));
    assert.throws(() => validateScanValue('123456', 'ITF-14'));
});

void test('UPC-E validates its expanded Mod10 check digit', () => {
    assert.equal(validateScanValue('04252614', 'UPC-E').format, 'UPC-E');
    assert.throws(() => validateScanValue('04252615', 'UPC-E'));
});

void test('Code 39 and Code 128 formats are checked without numeric coercion', () => {
    assert.equal(validateScanValue('A-123/45', 'Code 39').value, 'A-123/45');
    assert.equal(validateScanValue('000042', 'Code 128').value, '000042');
    assert.throws(() => validateScanValue('Lowercase', 'Code 39'));
});

void test('GS1 element strings recognize carrier identifiers without guessing their symbology', () => {
    const element = '010950600013435210LOT-42\x1d17251231';
    const expected = {
        '01': '09506000134352',
        10: 'LOT-42',
        17: '251231',
    };

    for (const prefix of [']C1', ']d2', ']Q3', ']e0']) {
        assert.deepEqual(parseGs1ElementString(prefix + element), expected);
    }
    assert.equal(
        validateScanValue(']d2' + element, 'GS1 DataMatrix').format,
        'GS1 DataMatrix',
    );
    assert.equal(
        validateScanValue(']Q3' + element, 'GS1 QR Code').format,
        'GS1 QR Code',
    );
    assert.equal(
        validateScanValue(element + '\x1d21SERIAL-01', 'GS1').format,
        'GS1',
    );
    assert.equal(looksLikeGs1('payload\x1dmore', 'Code 128'), true);
});

void test('GS1 element strings preserve the raw value and parse supported AIs', () => {
    const raw = ']C1010950600013435210LOT-42\x1d17251231';
    assert.deepEqual(parseGs1ElementString(raw), {
        '01': '09506000134352',
        10: 'LOT-42',
        17: '251231',
    });
    assert.equal(validateScanValue(raw, 'GS1-128').value, raw);
    assert.deepEqual(parseGs1ElementString('(01)09506000134352(10)LOT-42'), {
        '01': '09506000134352',
        10: 'LOT-42',
    });
    assert.throws(() =>
        validateScanValue(']C188123456789012995678', 'GS1-128'),
    );
});

void test('GS1 parser supports traceability, manufacturing and logistics AI families', () => {
    const parsed = parseGs1ElementString(
        '(00)123456789012995672(01)09506000134352(03)09506000134352' +
            '(10)LOT-42(11)250101(12)250201(13)250301(15)251231(16)251130(17)251231' +
            '(20)01(21)SERIAL-01(22)RED(30)12(37)24(90)PARTNER-REF(99)INTERNAL-REF' +
            '(235)TPX-REF(240)MFG-42(241)CUSTOMER-42(242)12345(243)PACK-01' +
            '(250)COMPONENT-01(251)SOURCE-01(253)1234567890128DOC-01' +
            '(254)WAREHOUSE-A(255)12345678901280001(400)PO-2026-001' +
            '(401)CONSIGNMENT-01(402)12345678901299569(403)ROUTE-A' +
            '(410)1234567890128(411)1234567890128(412)1234567890128' +
            '(413)1234567890128(414)1234567890128(415)1234567890128' +
            '(416)1234567890128(417)1234567890128(420)POST-001' +
            '(421)27680314(422)840(423)840276(424)840(425)840(426)840(427)BAY' +
            '(3103)001234(3202)000125(3902)12345(3912)84012345(3921)999(3931)840123',
    );

    assert.equal(parsed['00'], '123456789012995672');
    assert.equal(parsed['01'], '09506000134352');
    assert.equal(parsed['10'], 'LOT-42');
    assert.equal(parsed['21'], 'SERIAL-01');
    assert.equal(parsed['235'], 'TPX-REF');
    assert.equal(parsed['253'], '1234567890128DOC-01');
    assert.equal(parsed['255'], '12345678901280001');
    assert.equal(parsed['402'], '12345678901299569');
    assert.equal(parsed['421'], '27680314');
    assert.equal(parsed['3103'], '001234');
    assert.equal(parsed['3912'], '84012345');
});

void test('GS1 asset and production identifiers validate their precise formats', () => {
    const parsed = parseGs1ElementString(
        '(8002)MOBILE-ID-001' +
            '(8003)00036000291452ASSET-RETURN-01' +
            '(8004)ASSET-INDIVIDUAL-001' +
            '(8006)000360002914520001' +
            '(8008)260126143015' +
            '(8017)123456789012995672',
    );

    assert.equal(parsed['8002'], 'MOBILE-ID-001');
    assert.equal(parsed['8003'], '00036000291452ASSET-RETURN-01');
    assert.equal(parsed['8004'], 'ASSET-INDIVIDUAL-001');
    assert.equal(parsed['8006'], '000360002914520001');
    assert.equal(parsed['8008'], '260126143015');
    assert.equal(parsed['8017'], '123456789012995672');

    assert.throws(() => parseGs1ElementString('(8003)10036000291452ASSET-01'));
    assert.throws(() => parseGs1ElementString('(8006)000360002914530001'));
    assert.throws(() => parseGs1ElementString('(8008)260126241000'));
    assert.throws(() => parseGs1ElementString('(8008)260126146099'));
    assert.throws(() => parseGs1ElementString('(8017)123456789012995676'));
});

void test('GS1 two-digit dates use the current-century rolling window', () => {
    assert.deepEqual(
        parseGs1ElementString('(17)000229', { currentYear: 2026 }),
        { 17: '000229' },
    );
    assert.deepEqual(
        parseGs1ElementString('(17)760229', { currentYear: 2076 }),
        { 17: '760229' },
    );
    assert.deepEqual(
        parseGs1ElementString('(8008)000229143015', { currentYear: 2026 }),
        { 8008: '000229143015' },
    );
    assert.throws(() =>
        parseGs1ElementString('(17)000229', { currentYear: 2076 }),
    );
    assert.throws(() =>
        parseGs1ElementString('(8008)000229143015', { currentYear: 2076 }),
    );
});

void test('GS1 sector date AIs parse optional dates and validate date-time fields', () => {
    const currentYear = 2026;
    const gtin = '00036000291452';

    assert.deepEqual(
        parseGs1ElementString('(01)' + gtin + '(7003)2603011430', {
            currentYear,
        }),
        { '01': gtin, 7003: '2603011430' },
    );
    assert.deepEqual(
        parseGs1ElementString('(01)' + gtin + '(7006)260301', { currentYear }),
        { '01': gtin, 7006: '260301' },
    );
    assert.deepEqual(
        parseGs1ElementString('(01)' + gtin + '(7007)260301260331', {
            currentYear,
        }),
        { '01': gtin, 7007: '260301260331' },
    );
    assert.deepEqual(
        parseGs1ElementString('(01)' + gtin + '(7007)260301', { currentYear }),
        { '01': gtin, 7007: '260301' },
    );
    assert.deepEqual(
        parseGs1ElementString('(01)' + gtin + '(7011)2603011430', {
            currentYear,
        }),
        { '01': gtin, 7011: '2603011430' },
    );
    assert.deepEqual(
        parseGs1ElementString('(01)' + gtin + '(7011)260301', { currentYear }),
        { '01': gtin, 7011: '260301' },
    );

    assert.deepEqual(
        parseGs1ElementString(
            '01000360002914527007260301260331\x1d10LOT-7007',
            { currentYear },
        ),
        { '01': gtin, 7007: '260301260331', 10: 'LOT-7007' },
    );

    for (const invalid of [
        '(01)00036000291452(7003)2603012460',
        '(01)00036000291452(7006)260229',
        '(01)00036000291452(7007)260301260229',
        '(01)00036000291452(7007)26030126033',
        '(01)00036000291452(7011)2603012460',
        '(01)00036000291452(7011)260301123',
    ]) {
        assert.throws(() => parseGs1ElementString(invalid, { currentYear }));
    }
});

void test('GS1 sector date AIs honor FNC1 termination between attributes', () => {
    const currentYear = 2026;
    const gtin = '00036000291452';

    assert.deepEqual(
        parseGs1ElementString('01000360002914527006260301\x1d10LOT-FROZEN', {
            currentYear,
        }),
        { '01': gtin, 7006: '260301', 10: 'LOT-FROZEN' },
    );
    assert.deepEqual(
        parseGs1ElementString(
            '010003600029145270032603011430\x1d10LOT-EXPIRY',
            { currentYear },
        ),
        { '01': gtin, 7003: '2603011430', 10: 'LOT-EXPIRY' },
    );
    assert.deepEqual(
        parseGs1ElementString('010003600029145270112603011430\x1d10LOT-TEST', {
            currentYear,
        }),
        { '01': gtin, 7011: '2603011430', 10: 'LOT-TEST' },
    );

    assert.throws(() =>
        parseGs1ElementString('0100036000291452701126030110LOT-FROZEN', {
            currentYear,
        }),
    );
});

void test('GS1 refurbishment and asset status AIs preserve X82 data and FNC1 boundaries', () => {
    assert.deepEqual(
        parseGs1ElementString(
            '(01)00036000291452(416)9506000134352(7020)REFURB-LOT-26',
        ),
        { '01': '00036000291452', 416: '9506000134352', 7020: 'REFURB-LOT-26' },
    );
    assert.deepEqual(
        parseGs1ElementString('(01)00036000291452(7021)FUNCTIONAL-A'),
        { '01': '00036000291452', 7021: 'FUNCTIONAL-A' },
    );
    assert.deepEqual(
        parseGs1ElementString(
            '(01)00036000291452(7021)FUNCTIONAL-A(7022)REVISION-02',
        ),
        { '01': '00036000291452', 7021: 'FUNCTIONAL-A', 7022: 'REVISION-02' },
    );
    assert.deepEqual(
        parseGs1ElementString(
            '010003600029145241695060001343527020REFURB-LOT-26\x1d7021FUNCTIONAL-A\x1d7022REVISION-02\x1d10LOT-ITEM',
        ),
        {
            '01': '00036000291452',
            416: '9506000134352',
            7020: 'REFURB-LOT-26',
            7021: 'FUNCTIONAL-A',
            7022: 'REVISION-02',
            10: 'LOT-ITEM',
        },
    );

    assert.throws(() => parseGs1ElementString('(7020)REFURB-LOT-26'));
    assert.throws(() =>
        parseGs1ElementString('(7020)REFURB-LOT-26(01)00036000291452'),
    );
    assert.throws(() => parseGs1ElementString('(7021)FUNCTIONAL-A'));
    assert.throws(() =>
        parseGs1ElementString('(7022)REVISION-02(01)00036000291452'),
    );
    assert.throws(() =>
        parseGs1ElementString('(7022)REVISION-02(7021)FUNCTIONAL-A'),
    );
    assert.throws(() => parseGs1ElementString('(7021)STATUS|INVALID'));
    assert.throws(() => parseGs1ElementString('(7022)123456789012995678901'));
});

void test('GS1 seafood and production AIs validate numeric and X82 field bounds', () => {
    const gtin = '00036000291452';
    assert.deepEqual(
        parseGs1ElementString('(01)' + gtin + '(10)LOT-FOOD(7004)1234'),
        { '01': gtin, 10: 'LOT-FOOD', 7004: '1234' },
    );
    assert.deepEqual(
        parseGs1ElementString('(01)' + gtin + '(10)LOT-FOOD(7004)'),
        { '01': gtin, 10: 'LOT-FOOD', 7004: '' },
    );
    assert.deepEqual(parseGs1ElementString('(01)' + gtin + '(7005)AREA-27'), {
        '01': gtin,
        7005: 'AREA-27',
    });
    assert.deepEqual(parseGs1ElementString('(01)' + gtin + '(7008)COD'), {
        '01': gtin,
        7008: 'COD',
    });
    assert.deepEqual(parseGs1ElementString('(01)' + gtin + '(7009)TRAWL-01'), {
        '01': gtin,
        7009: 'TRAWL-01',
    });
    assert.deepEqual(parseGs1ElementString('(01)' + gtin + '(7010)03'), {
        '01': gtin,
        7010: '03',
    });

    assert.deepEqual(
        parseGs1ElementString(
            '010003600029145210LOT-FOOD\x1d7004\x1d7005AREA-27\x1d7008COD\x1d7009TRAWL-01\x1d701003',
        ),
        {
            '01': gtin,
            10: 'LOT-FOOD',
            7004: '',
            7005: 'AREA-27',
            7008: 'COD',
            7009: 'TRAWL-01',
            7010: '03',
        },
    );

    for (const invalid of [
        '(01)00036000291452(10)LOT-FOOD(7004)12345',
        '(01)00036000291452(10)LOT-FOOD(7004)12A',
        '(01)00036000291452(7005)AREA-TOO-LONG-123',
        '(01)00036000291452(7005)AREA|INVALID',
        '(01)00036000291452(7008)CODX',
        '(01)00036000291452(7009)TOO-LONG-GEAR-01',
        '(01)00036000291452(7010)ABC',
    ]) {
        assert.throws(() => parseGs1ElementString(invalid));
    }

    assert.throws(() => parseGs1ElementString('(7004)1234(10)LOT-FOOD'));
    assert.throws(() => parseGs1ElementString('(7005)AREA-27'));
    assert.throws(() => parseGs1ElementString('(7008)COD'));
});

void test('empty optional GS1 potency remains part of scan identity', () => {
    const session = new MultiScanSession();
    const product = {
        status: 'matched',
        product: { id: 7004, sku: 'SEAFOOD-7004', name: 'Seafood product' },
    };
    const gtin = '00036000291452';
    const batch = 'LOT-FOOD';
    const withEmptyPotency = ']C101' + gtin + '10' + batch + '\x1d7004';
    const withoutPotency = ']C101' + gtin + '10' + batch;

    const first = session.add(
        { value: withEmptyPotency, format: 'GS1-128', source: 'usb' },
        product,
        100,
    );
    const second = session.add(
        { value: withoutPotency, format: 'GS1-128', source: 'usb' },
        product,
        200,
    );

    assert.equal(first.status, 'added');
    assert.equal(first.line.gs1['7004'], '');
    assert.equal(second.status, 'added');
    assert.equal(Object.hasOwn(second.line.gs1 ?? {}, '7004'), false);
    assert.notEqual(first.line.identity, second.line.identity);
    assert.equal(session.uniqueCount, 2);
});

void test('GS1 roll, price, component and model identifiers enforce format and associations', () => {
    for (const [direction, splices] of [
        ['0', '0'],
        ['1', '8'],
        ['9', '9'],
    ]) {
        const dimensions = '123456789012' + direction + splices;
        assert.deepEqual(
            parseGs1ElementString('(01)00036000291452(8001)' + dimensions),
            { '01': '00036000291452', 8001: dimensions },
        );
    }
    assert.deepEqual(parseGs1ElementString('(01)00036000291452(8005)123456'), {
        '01': '00036000291452',
        8005: '123456',
    });
    assert.deepEqual(parseGs1ElementString('(02)00036000291452(8005)123456'), {
        '02': '00036000291452',
        8005: '123456',
    });
    assert.deepEqual(parseGs1ElementString('(8010)CPID-ABC'), {
        8010: 'CPID-ABC',
    });
    assert.deepEqual(parseGs1ElementString('(8010)CPID-ABC(8011)12345'), {
        8010: 'CPID-ABC',
        8011: '12345',
    });
    assert.deepEqual(parseGs1ElementString('(8010)CPID-ABC(8011)0'), {
        8010: 'CPID-ABC',
        8011: '0',
    });
    assert.deepEqual(
        parseGs1ElementString('(01)00036000291452(8012)VERSION-1'),
        { '01': '00036000291452', 8012: 'VERSION-1' },
    );
    assert.deepEqual(
        parseGs1ElementString('(8006)000360002914520001(8012)VERSION-1'),
        { 8006: '000360002914520001', 8012: 'VERSION-1' },
    );
    assert.deepEqual(parseGs1ElementString('(8013)MODEL-2026'), {
        8013: 'MODEL-2026',
    });
    assert.deepEqual(parseGs1ElementString('(8013)Model-Ref_02/abc'), {
        8013: 'Model-Ref_02/abc',
    });

    const separated = parseGs1ElementString(
        ']C10100036000291452800112345678901299\x1d8005123456\x1d8010CPID-ABC\x1d801112345\x1d8012VERSION-1\x1d8013MODEL-2026',
    );
    assert.equal(separated['8001'], '12345678901299');
    assert.equal(separated['8005'], '123456');
    assert.equal(separated['8010'], 'CPID-ABC');
    assert.equal(separated['8011'], '12345');
    assert.equal(separated['8012'], 'VERSION-1');
    assert.equal(separated['8013'], 'MODEL-2026');

    for (const invalid of [
        '(01)00036000291452(8001)1234567890123',
        '(01)00036000291452(8001)12345678901289',
        '(01)00036000291452(02)00036000291452(8005)123456',
        '(01)00036000291452(8006)000360002914520001(8012)VERSION-1',
        '(01)00036000291452(8005)12345',
        '(8010)cpid-lower',
        '(8011)12345',
        '(8010)CPID-ABC(8011)12A3',
        '(8012)VERSION-1',
    ]) {
        assert.throws(() => parseGs1ElementString(invalid));
    }
});

void test('GS1 CPID serial numbers are individual serialized scan units', () => {
    const session = new MultiScanSession();
    const product = {
        status: 'matched',
        product: { id: 8011, sku: 'CPID-8011', name: 'Serialized component' },
    };
    const firstValue = '8010CPID-ABC\x1d801112345';
    const secondValue = '8010CPID-ABC\x1d801112346';

    const first = session.add(
        { value: firstValue, format: 'GS1-128', source: 'usb' },
        product,
        100,
    );
    const repeated = session.add(
        { value: firstValue, format: 'GS1-128', source: 'usb' },
        product,
        200,
    );
    const second = session.add(
        { value: secondValue, format: 'GS1-128', source: 'usb' },
        product,
        300,
    );

    assert.equal(first.status, 'added');
    assert.equal(first.line.serialized, true);
    assert.equal(repeated.status, 'duplicate-ignored');
    assert.equal(second.status, 'added');
    assert.equal(session.uniqueCount, 2);
    assert.equal(session.queue[0].quantity, '1');
    assert.equal(session.queue[1].gs1['8011'], '12346');
    assert.throws(() => session.setQuantity(session.queue[0].id, '2'));
});

void test('GS1 service relation instance numbers require a provider or recipient GSRN', () => {
    const gsrn = '000000000000000000';

    assert.deepEqual(parseGs1ElementString('(8017)' + gsrn + '(8019)12345'), {
        8017: gsrn,
        8019: '12345',
    });
    assert.deepEqual(
        parseGs1ElementString('(8018)' + gsrn + '(8019)9876543210'),
        { 8018: gsrn, 8019: '9876543210' },
    );

    assert.throws(() => parseGs1ElementString('(8019)12345'));
    assert.throws(() =>
        parseGs1ElementString(
            '(8017)' + gsrn + '(8018)' + gsrn + '(8019)12345',
        ),
    );
    assert.throws(() =>
        parseGs1ElementString('(8017)' + gsrn + '(8019)12345678901'),
    );
});

void test('GS1 ITIP content AI8026 requires SSCC and count and validates its embedded GTIN', () => {
    const sscc = '123456789012995672';
    const itipContent = '000360002914520101';
    assert.deepEqual(
        parseGs1ElementString('(00)' + sscc + '(37)2(8026)' + itipContent),
        { '00': sscc, 37: '2', 8026: itipContent },
    );

    assert.throws(() => parseGs1ElementString('(37)2(8026)' + itipContent));
    assert.throws(() =>
        parseGs1ElementString('(00)' + sscc + '(8026)' + itipContent),
    );
    assert.throws(() =>
        parseGs1ElementString(
            '(00)' + sscc + '(37)2(02)00036000291452(8026)' + itipContent,
        ),
    );
    assert.throws(() =>
        parseGs1ElementString(
            '(00)' + sscc + '(37)2(8006)000360002914520001(8026)' + itipContent,
        ),
    );
    assert.throws(() =>
        parseGs1ElementString('(00)' + sscc + '(37)2(8026)000360002914530101'),
    );
});

void test('GS1 ITIP piece identifiers are unique non-incrementable scan units', () => {
    const session = new MultiScanSession();
    const product = {
        status: 'matched',
        product: {
            id: 8026,
            sku: 'ITIP-8026',
            name: 'Piece-tracked trade item',
        },
    };
    const sscc = '123456789012995672';
    const firstValue =
        '00' + sscc + '37' + '2' + '\x1d' + '8026' + '000360002914520102';
    const secondValue =
        '00' + sscc + '37' + '2' + '\x1d' + '8026' + '000360002914520202';

    const first = session.add(
        { value: firstValue, format: 'GS1-128', source: 'usb' },
        product,
        100,
    );
    const repeated = session.add(
        { value: firstValue, format: 'GS1-128', source: 'usb' },
        product,
        200,
    );
    const second = session.add(
        { value: secondValue, format: 'GS1-128', source: 'usb' },
        product,
        300,
    );

    assert.equal(first.status, 'added');
    assert.equal(first.line.serialized, true);
    assert.equal(repeated.status, 'duplicate-ignored');
    assert.equal(second.status, 'added');
    assert.equal(session.uniqueCount, 2);
    assert.equal(session.queue[0].quantity, '1');
    assert.equal(session.queue[1].gs1['8026'], '000360002914520202');
    assert.throws(() => session.setQuantity(session.queue[0].id, '2'));
});

void test('GS1 digital signature AI8030 validates Z data and exactly one supported association', () => {
    const gtin = '00036000291452';
    const serial = 'SERIAL-01';
    const signature = 'Sig_09-ABC';
    assert.deepEqual(
        parseGs1ElementString(
            '(01)' + gtin + '(21)' + serial + '(8030)' + signature,
        ),
        { '01': gtin, 21: serial, 8030: signature },
    );
    assert.deepEqual(
        parseGs1ElementString('(8010)CPID-ABC(8011)12345(8030)A1_b-2'),
        { 8010: 'CPID-ABC', 8011: '12345', 8030: 'A1_b-2' },
    );

    assert.throws(() => parseGs1ElementString('(8030)SIG-ONLY'));
    assert.throws(() =>
        parseGs1ElementString(
            '(01)' +
                gtin +
                '(21)' +
                serial +
                '(8003)' +
                gtin +
                '(8030)' +
                signature,
        ),
    );
    assert.throws(() =>
        parseGs1ElementString(
            '(01)' + gtin + '(21)' + serial + '(8030)INVALID.SIGNATURE',
        ),
    );
    assert.throws(() =>
        parseGs1ElementString(
            '(01)' + gtin + '(21)' + serial + '(8030)' + 'A'.repeat(91),
        ),
    );
});

void test('GS1 resolver redaction preserves FNC1 boundaries and parentheses inside public data', () => {
    const gtin = '00036000291452';
    const separator = String.fromCharCode(29);
    const raw =
        '01' +
        gtin +
        '10LOT(21)ALPHA' +
        separator +
        '90PRIVATE-AREA' +
        separator +
        '21SERIAL-01';

    const prepared = prepareGs1ResolverValue(raw, 'GS1-128');

    assert.equal(
        prepared.resolverValue,
        '01' + gtin + '10LOT(21)ALPHA' + separator + '21SERIAL-01',
    );
    assert.deepEqual(parseGs1ElementString(prepared.resolverValue), {
        '01': gtin,
        10: 'LOT(21)ALPHA',
        21: 'SERIAL-01',
    });
    assert.deepEqual(prepared.internalAis, ['90']);

    const variableAiBeforeGtin =
        '10LOT-FIRST' +
        separator +
        '90PRIVATE-ORDER' +
        separator +
        '01' +
        gtin +
        '21SERIAL-02';
    const preparedVariableFirst = prepareGs1ResolverValue(
        variableAiBeforeGtin,
        'GS1-128',
    );

    assert.equal(
        preparedVariableFirst.resolverValue,
        '10LOT-FIRST' + separator + '01' + gtin + '21SERIAL-02',
    );
    assert.equal(preparedVariableFirst.internalAis[0], '90');
    assert.equal(
        parseGs1ElementString(preparedVariableFirst.resolverValue)['21'],
        'SERIAL-02',
    );
});

void test('GS1 internal company AIs are retained locally and redacted from resolver payloads', () => {
    const gtin = '00036000291452';
    const mixed = '(01)' + gtin + '(10)LOT-90(90)PRIVATE-AREA-1(91)ORG-KEY';
    const prepared = prepareGs1ResolverValue(mixed, 'GS1-128');

    assert.equal(prepared.isGs1, true);
    assert.equal(prepared.resolverValue, '01' + gtin + '10LOT-90');
    assert.deepEqual(prepared.internalAis, ['90', '91']);
    assert.equal(isGs1InternalAi('90'), true);
    assert.equal(isGs1InternalAi('99'), true);
    assert.equal(isGs1InternalAi('89'), false);

    const internalOnly = prepareGs1ResolverValue(
        '(90)PRIVATE-AREA-1(99)CONFIDENTIAL',
        'GS1-128',
    );
    assert.equal(internalOnly.resolverValue, null);
    assert.deepEqual(internalOnly.internalAis, ['90', '99']);

    assert.deepEqual(prepareGs1ResolverValue('4006381333931', 'EAN-13'), {
        isGs1: false,
        resolverValue: '4006381333931',
        internalAis: [],
    });

    const dataBarGtin = '00036000291452';
    assert.deepEqual(prepareGs1ResolverValue(dataBarGtin, 'GS1 DataBar'), {
        isGs1: true,
        resolverValue: '(01)' + dataBarGtin,
        internalAis: [],
    });
    assert.deepEqual(prepareGs1ResolverValue(']e0' + dataBarGtin), {
        isGs1: true,
        resolverValue: '(01)' + dataBarGtin,
        internalAis: [],
    });
    assert.throws(() =>
        prepareGs1ResolverValue('00036000291453', 'GS1 DataBar'),
    );

    const dataBarSession = new MultiScanSession();
    const queuedDataBar = dataBarSession.add(
        { value: dataBarGtin, format: 'GS1 DataBar', source: 'camera' },
        { status: 'unknown' },
        100,
    );
    assert.equal(queuedDataBar.line.gs1['01'], dataBarGtin);
    assert.deepEqual(parseGs1ElementString('(90)' + 'A'.repeat(30)), {
        90: 'A'.repeat(30),
    });
    assert.deepEqual(parseGs1ElementString('(99)' + 'B'.repeat(90)), {
        99: 'B'.repeat(90),
    });
    assert.throws(() => parseGs1ElementString('(90)' + 'A'.repeat(31)));
    assert.throws(() => parseGs1ElementString('(99)' + 'B'.repeat(91)));
    assert.throws(() =>
        prepareGs1ResolverValue(
            '(01)' + gtin + '(90)INVALID|PRIVATE',
            'GS1-128',
        ),
    );
});

void test('GS1 internal AIs survive the local scan queue when the resolver only returns public attributes', () => {
    const session = new MultiScanSession();
    const gtin = '00036000291452';
    const raw = '(01)' + gtin + '(10)LOT-LOCAL(91)PRIVATE-ORG-CODE';
    const resolverResult = {
        status: 'matched',
        product: {
            id: 901,
            sku: 'GS1-LOCAL-901',
            name: 'Private metadata item',
            gs1: { '01': gtin },
        },
    };

    const result = session.add(
        { value: raw, format: 'GS1-128', source: 'usb' },
        resolverResult,
        100,
    );

    assert.equal(result.status, 'added');
    assert.equal(result.line.gs1['01'], gtin);
    assert.equal(result.line.gs1['10'], 'LOT-LOCAL');
    assert.equal(result.line.gs1['91'], 'PRIVATE-ORG-CODE');
});

void test('internal GS1 AIs from resolver metadata are ignored unless present in the local scan', () => {
    const session = new MultiScanSession();
    const gtin = '00036000291452';
    const result = session.add(
        { value: '(01)' + gtin, format: 'GS1-128', source: 'usb' },
        {
            status: 'matched',
            product: {
                id: 910,
                sku: 'GS1-910',
                name: 'Resolver metadata isolation',
                gs1: { '01': gtin, 91: 'STALE-SERVER-PRIVATE' },
            },
        },
        100,
    );

    assert.equal(result.status, 'added');
    assert.equal(result.line.gs1['01'], gtin);
    assert.equal(Object.hasOwn(result.line.gs1, '91'), false);
});

void test('GS1 parser supports FNC1 boundaries and rejects duplicate or malformed element strings', () => {
    const raw = ']C1010950600013435210LOT-42\x1d21SERIAL-01\x1d400PO-2026-001';
    assert.deepEqual(parseGs1ElementString(raw), {
        '01': '09506000134352',
        10: 'LOT-42',
        21: 'SERIAL-01',
        400: 'PO-2026-001',
    });
    assert.throws(() =>
        parseGs1ElementString('(01)09506000134352(01)09506000134352'),
    );
    assert.throws(() => parseGs1ElementString(raw + '\x1d'));
    assert.throws(() => parseGs1ElementString('\x1d' + raw));
    assert.throws(() => parseGs1ElementString('(17)251332'));
    assert.throws(() => parseGs1ElementString('(17)251231(17)260101'));
    assert.throws(() => parseGs1ElementString('(3931)840ABC'));
    assert.throws(() => parseGs1ElementString('(3912)84012A'));
});

void test('QR and Data Matrix payloads remain opaque, including links', () => {
    const value = 'https://example.test/items/00042';
    assert.equal(validateScanValue(value, 'QR Code').kind, 'opaque-payload');
    assert.equal(
        validateScanValue('00000042', 'Data Matrix').value,
        '00000042',
    );
});

void test('continuous scans increment matching products and suppress duplicate camera frames', () => {
    const session = new MultiScanSession({ dedupeWindowMs: 850 });
    const match = {
        status: 'matched',
        product: { id: 8, sku: 'SKU-8', name: 'Product 8' },
    };
    assert.equal(
        session.add(
            { value: '0012345678905', format: 'EAN-13', source: 'camera' },
            match,
            1000,
        ).status,
        'added',
    );
    assert.equal(
        session.add(
            { value: '0012345678905', format: 'EAN-13', source: 'camera' },
            match,
            1200,
        ).status,
        'duplicate-frame',
    );
    assert.equal(
        session.add(
            { value: '0012345678905', format: 'EAN-13', source: 'camera' },
            match,
            2000,
        ).status,
        'incremented',
    );
    assert.equal(session.scannedCount, 2);
    assert.equal(session.uniqueCount, 1);
    assert.equal(session.queue[0].quantity, '2');
});

void test('session camera frame history has a hard capacity under rapid unique detections', () => {
    const session = new MultiScanSession({
        maxEntries: 400,
        dedupeWindowMs: 850,
    });

    for (let index = 0; index < 300; index += 1) {
        session.add(
            { value: 'CAMERA-UNIQUE-' + index, source: 'camera' },
            { status: 'unknown' },
            1000 + index,
        );
    }

    assert.equal(session.recentCameraValues.size, 256);
    assert.equal(session.scannedCount, 300);
});

void test('unknown products remain visible and undo restores the exact previous queue', () => {
    const session = new MultiScanSession();
    const known = {
        status: 'matched',
        product: { id: 11, sku: 'SKU-11', name: 'Known' },
    };
    const added = session.add(
        { value: '123456', format: 'ITF', source: 'usb' },
        known,
        10,
    );
    session.add(
        { value: 'UNKNOWN-001', source: 'usb' },
        { status: 'unknown' },
        20,
    );
    assert.equal(session.uniqueCount, 2);
    assert.equal(session.queue[1].status, 'unknown');
    assert.equal(session.undo(), true);
    assert.equal(session.uniqueCount, 1);
    assert.equal(session.queue[0].id, added.line.id);
    assert.equal(session.scannedCount, 1);
});

void test('fractional scan quantity increments remain exact and enforce the per-line ceiling', () => {
    const session = new MultiScanSession();
    const product = {
        status: 'matched',
        product: { id: 880, sku: 'QTY-880', name: 'Fractional product' },
    };
    const first = session.add(
        { value: 'QTY-880-A', source: 'usb' },
        product,
        100,
    ).line;
    assert.equal(session.setQuantity(first.id, '0.1'), true);
    assert.throws(() =>
        session.setQuantity(first.id, '1234567890129956789012345'),
    );

    const incremented = session.add(
        { value: 'QTY-880-B', source: 'usb' },
        product,
        200,
    );
    assert.equal(incremented.status, 'incremented');
    assert.equal(incremented.line.quantity, '1.1');

    assert.equal(session.setQuantity(first.id, '999999999.9999'), true);
    const capped = session.add(
        { value: 'QTY-880-C', source: 'usb' },
        product,
        300,
    );
    assert.equal(capped.status, 'quantity-limit');
    assert.equal(capped.line.quantity, '999999999.9999');
    assert.equal(session.queue[0].quantity, '999999999.9999');
});

void test('session total quantity sums four-decimal lines without float drift', () => {
    const session = new MultiScanSession({ duplicatePolicy: 'separate' });
    const lines = [10, 11, 12].map(
        (id, index) =>
            session.add(
                { value: 'QTY-TOTAL-' + id, source: 'usb' },
                {
                    status: 'matched',
                    product: { id, sku: 'QTY-' + id, name: 'Quantity ' + id },
                },
                100 + index,
            ).line,
    );

    session.setQuantity(lines[0].id, '0.1');
    session.setQuantity(lines[1].id, '0.2');
    session.setQuantity(lines[2].id, '0.3');
    assert.equal(session.totalQuantity, '0.6');
});

void test('session total quantity preserves four-decimal precision for large totals', () => {
    const session = new MultiScanSession({ duplicatePolicy: 'separate' });
    const first = session.add(
        { value: 'LARGE-QTY-1', source: 'usb' },
        {
            status: 'matched',
            product: {
                id: 9201,
                sku: 'LARGE-9201',
                name: 'Large quantity item',
            },
        },
        100,
    ).line;
    const second = session.add(
        { value: 'LARGE-QTY-2', source: 'usb' },
        {
            status: 'matched',
            product: {
                id: 9202,
                sku: 'LARGE-9202',
                name: 'Large quantity item 2',
            },
        },
        200,
    ).line;

    session.setQuantity(first.id, '999999999.9999');
    session.setQuantity(second.id, '999999999.9999');
    assert.equal(session.totalQuantity, '1999999999.9998');
});

void test('quantity edits, item removal and multi-remove are undoable', () => {
    const session = new MultiScanSession({ duplicatePolicy: 'separate' });
    const first = session.add({ value: '001', source: 'usb' }, null, 1).line;
    const second = session.add({ value: '002', source: 'usb' }, null, 2).line;
    assert.equal(session.setQuantity(first.id, '2.5'), true);
    assert.throws(() => session.setQuantity(first.id, '0.00001'));
    assert.equal(session.totalQuantity, '3.5');
    assert.equal(session.remove(second.id), true);
    assert.equal(session.uniqueCount, 1);
    assert.equal(session.undo(), true);
    assert.equal(session.uniqueCount, 2);
    assert.equal(session.queue[0].quantity, '2.5');
    assert.equal(session.removeMany([first.id, second.id]), 2);
    assert.equal(session.uniqueCount, 0);
});

void test('pause, resume, cancel and apply control session lifecycle', () => {
    const paused = new MultiScanSession();
    paused.pause();
    assert.equal(
        paused.add({ value: 'ABC', source: 'usb' }).status,
        'inactive',
    );
    paused.resume();
    paused.add({ value: 'ABC', source: 'usb' });
    const applied = paused.complete();
    assert.equal(applied.length, 1);
    assert.equal(
        paused.add({ value: 'DEF', source: 'usb' }).status,
        'inactive',
    );
    const cancelled = new MultiScanSession();
    cancelled.add({ value: 'ABC', source: 'usb' });
    assert.equal(cancelled.cancel(), true);
    assert.equal(cancelled.complete(), null);
    assert.equal(cancelled.uniqueCount, 0);
});

void test('keyboard wedge adapter requires its own field and a configured terminator', () => {
    const adapter = new KeyboardWedgeAdapter({
        minLength: 4,
        maxInterKeyDelayMs: 100,
    });

    assert.equal(adapter.push('0', 100).buffer, '0');
    assert.equal(adapter.push('0', 120).buffer, '00');
    assert.equal(adapter.push('1', 140).buffer, '001');
    assert.equal(adapter.push('2', 160).buffer, '0012');
    assert.equal(adapter.push('Enter', 180).scan, '0012');
    assert.equal(adapter.buffer, '');
});

void test('keyboard wedge adapter maps Ctrl+] to the GS1 FNC1 separator', () => {
    const adapter = new KeyboardWedgeAdapter({
        minLength: 4,
        maxInterKeyDelayMs: 100,
    });
    const prefix = ']C1010003600029145210LOT-42';

    let timestamp = 100;
    for (const character of prefix) {
        adapter.push(character, timestamp);
        timestamp += 10;
    }

    const separator = adapter.push(']', timestamp, { ctrlKey: true });
    assert.equal(separator.handled, true);
    assert.equal(separator.buffer, prefix + '\x1d');

    const date = '17251231';
    for (const character of date) {
        adapter.push(character, (timestamp += 10));
    }

    const expected = prefix + '\x1d' + date;
    assert.equal(adapter.push('Enter', timestamp + 10).scan, expected);
    assert.equal(adapter.buffer, '');
});

void test('keyboard wedge adapter resets human-paced or modifier key sequences', () => {
    const adapter = new KeyboardWedgeAdapter({ maxInterKeyDelayMs: 80 });
    adapter.push('A', 100);
    assert.equal(adapter.push('B', 250).buffer, 'B');
    assert.equal(adapter.push('C', 270, { ctrlKey: true }).buffer, '');
    assert.equal(adapter.push('Tab', 300).scan, null);
});

void test('keyboard wedge adapter ignores OS auto-repeat instead of duplicating scan characters', () => {
    const adapter = new KeyboardWedgeAdapter();
    assert.equal(adapter.push('A', 100).buffer, 'A');

    const repeated = adapter.push('A', 110, { repeat: true });
    assert.equal(repeated.handled, true);
    assert.equal(repeated.buffer, '');
    assert.equal(repeated.scan, null);
    assert.equal(adapter.push('B', 120).buffer, 'B');
});

void test('keyboard wedge adapter bounds timing configuration and rejects invalid timestamps', () => {
    const defaulted = new KeyboardWedgeAdapter({
        maxInterKeyDelayMs: Number.POSITIVE_INFINITY,
    });
    const bounded = new KeyboardWedgeAdapter({ maxInterKeyDelayMs: 5000 });
    assert.equal(defaulted.maxInterKeyDelayMs, 100);
    assert.equal(bounded.maxInterKeyDelayMs, 1000);

    const adapter = new KeyboardWedgeAdapter();
    assert.equal(adapter.push('A', 100).buffer, 'A');
    const invalidTime = adapter.push('B', Number.NaN);
    assert.equal(invalidTime.handled, true);
    assert.equal(invalidTime.buffer, '');
    assert.equal(invalidTime.scan, null);
    assert.equal(adapter.push('C', 120).buffer, 'C');
});

void test('keyboard wedge adapter clamps oversized minimum and maximum payload lengths', () => {
    const adapter = new KeyboardWedgeAdapter({
        minLength: 600,
        maxLength: 700,
    });

    assert.equal(adapter.minLength, 512);
    assert.equal(adapter.maxLength, 512);

    for (let index = 0; index < 512; index += 1) {
        assert.equal(adapter.push('A', 100 + index).overflow, undefined);
    }

    assert.equal(adapter.push('B', 612).overflow, true);
});

void test('keyboard wedge adapter caps payload length and supports suffix terminators', () => {
    const adapter = new KeyboardWedgeAdapter({
        minLength: 3,
        maxLength: 4,
        terminators: ['Enter', 'Tab'],
    });
    for (let index = 0; index < 4; index += 1)
        adapter.push(String(index), 100 + index * 10);
    assert.equal(adapter.push('5', 150).overflow, true);

    adapter.push('A', 200);
    adapter.push('B', 210);
    adapter.push('C', 220);
    assert.equal(adapter.push('Tab', 230).scan, 'ABC');
});

void test('continuous scans collect every distinct barcode for the same product', () => {
    const session = new MultiScanSession();
    const product = {
        status: 'matched',
        product: { id: 21, sku: 'SKU-21', name: 'Multi-code item' },
    };
    session.add({ value: '0001', source: 'usb' }, product, 100);
    const second = session.add({ value: '0002', source: 'usb' }, product, 200);

    assert.equal(second.status, 'incremented');
    assert.deepEqual(second.line.scannedValues, ['0001', '0002']);
    assert.equal(second.line.quantity, '2');
    assert.equal(session.undo(), true);
    assert.deepEqual(session.queue[0].scannedValues, ['0001']);
    assert.deepEqual(session.queue[0].scannedCodes, [
        { value: '0001', format: null },
    ]);
});

void test('continuous scans preserve the detected format for each barcode on one product', () => {
    const session = new MultiScanSession();
    const product = {
        status: 'matched',
        product: { id: 22, sku: 'SKU-22', name: 'Multi-format item' },
    };
    session.add(
        { value: '5901234123457', format: 'EAN-13', source: 'usb' },
        product,
        100,
    );
    const second = session.add(
        { value: '036000291452', format: 'UPC-A', source: 'usb' },
        product,
        200,
    );

    assert.deepEqual(second.line.scannedCodes, [
        { value: '5901234123457', format: 'EAN-13' },
        { value: '036000291452', format: 'UPC-A' },
    ]);
});

void test('incrementing a production material scan refreshes the latest server allowance', () => {
    const session = new MultiScanSession();
    const first = session.add(
        { value: '036000291452', format: 'UPC-A', source: 'usb' },
        {
            status: 'matched',
            product: {
                id: 700,
                name: 'Raw material',
                remaining_quantity: '10.0000',
            },
        },
        100,
    );
    const second = session.add(
        { value: '036000291452', format: 'UPC-A', source: 'usb' },
        {
            status: 'matched',
            product: {
                id: 700,
                name: 'Raw material',
                remaining_quantity: '7.0000',
            },
        },
        200,
    );

    assert.equal(first.line.remainingQuantity, '10.0000');
    assert.equal(second.line.quantity, '2');
    assert.equal(second.line.remainingQuantity, '7.0000');
});

void test('ZXing reader formats are accepted and retain canonical names', () => {
    const cases = [
        ['Code 93', 'Code 93', 'CODE93-ITEM-01'],
        ['MicroQRCode', 'Micro QR Code', 'MICRO-QR-0001'],
        ['PDF417', 'PDF417', 'PDF417-ITEM-01'],
        ['Aztec', 'Aztec', 'AZTEC-ITEM-01'],
        ['DataBar', 'GS1 DataBar', '09506000134352'],
        ['DataBarExp', 'GS1 DataBar Expanded', '09506000134352'],
        ['DataBar Expanded', 'GS1 DataBar Expanded', '09506000134352'],
        ['DataBarLtd', 'GS1 DataBar Limited', '09506000134352'],
        ['DataBar Limited', 'GS1 DataBar Limited', '09506000134352'],
        ['GS1 DataBar', 'GS1 DataBar', '09506000134352'],
        ['GS1 DataBar Expanded', 'GS1 DataBar Expanded', '09506000134352'],
        ['GS1 DataBar Limited', 'GS1 DataBar Limited', '09506000134352'],
    ];

    for (const [inputFormat, expectedFormat, value] of cases) {
        const result = validateScanValue(value, inputFormat);
        assert.equal(result.format, expectedFormat);
    }
    assert.equal(
        validateScanValue('PDF417-ITEM-01', 'PDF417').kind,
        'opaque-payload',
    );
    assert.equal(
        validateScanValue('CODE93-ITEM-01', 'Code 93').kind,
        'product-code',
    );
});

void test('raw GS1 scan metadata stays authoritative when duplicate resolver metadata is merged', () => {
    const session = new MultiScanSession();
    const raw = ']C1010003600029145210LOT-42\x1d17251231\x1d21SERIAL-001';
    const metadata = {
        '01': '00036000291452',
        10: 'LOT-42',
        17: '251231',
        21: 'SERIAL-001',
    };
    const first = session.add(
        { value: raw, format: 'GS1-128', source: 'camera' },
        {
            status: 'matched',
            matched_by: 'gs1_gtin',
            product: {
                id: 501,
                sku: 'SKU-501',
                name: 'Traceable item',
                gs1: metadata,
            },
        },
        100,
    );
    assert.deepEqual(first.line.gs1, metadata);
    assert.equal(first.line.matchedBy, 'gs1_gtin');

    const second = session.add(
        { value: raw, format: 'GS1-128', source: 'hid' },
        {
            status: 'matched',
            matched_by: 'gs1_gtin',
            product: {
                id: 501,
                sku: 'SKU-501',
                name: 'Traceable item',
                gs1: { ...metadata, 10: 'LOT-43' },
            },
        },
        200,
    );
    assert.equal(second.status, 'duplicate-ignored');
    assert.equal(second.line.gs1['10'], 'LOT-42');
    assert.equal(second.line.quantity, '1');
});

void test('GS1 lot and expiry attributes keep separate product batches in the scan queue', () => {
    const session = new MultiScanSession();
    const product = {
        status: 'matched',
        product: { id: 501, sku: 'RAW-501', name: 'Raw material' },
    };
    const lotA = '(01)09506000134352(10)LOT-A(17)260101';
    const lotB = '(01)09506000134352(10)LOT-B(17)260201';

    const first = session.add(
        { value: lotA, format: 'GS1-128', source: 'usb' },
        product,
        100,
    );
    const second = session.add(
        { value: lotB, format: 'GS1-128', source: 'usb' },
        product,
        200,
    );
    const repeated = session.add(
        { value: lotA, format: 'GS1-128', source: 'usb' },
        product,
        300,
    );

    assert.equal(first.status, 'added');
    assert.equal(second.status, 'added');
    assert.equal(repeated.status, 'incremented');
    assert.equal(session.uniqueCount, 2);
    assert.deepEqual(
        session.queue.map((line) => line.gs1['10']),
        ['LOT-A', 'LOT-B'],
    );
    assert.equal(session.queue[0].quantity, '2');
});

void test('GS1 serial numbers stay as individual units and repeated serial scans never increment quantity', () => {
    const session = new MultiScanSession();
    const product = {
        status: 'matched',
        product: { id: 502, sku: 'SERIAL-502', name: 'Serialized item' },
    };
    const serialOne = '(01)09506000134352(21)SERIAL-0001';
    const serialTwo = '(01)09506000134352(21)SERIAL-0002';

    const first = session.add(
        { value: serialOne, format: 'GS1-128', source: 'usb' },
        product,
        100,
    );
    const repeated = session.add(
        { value: serialOne, format: 'GS1-128', source: 'usb' },
        product,
        200,
    );
    const second = session.add(
        { value: serialTwo, format: 'GS1-128', source: 'usb' },
        product,
        300,
    );

    assert.equal(first.status, 'added');
    assert.equal(repeated.status, 'duplicate-ignored');
    assert.equal(second.status, 'added');
    assert.equal(session.uniqueCount, 2);
    assert.equal(session.queue[0].serialized, true);
    assert.equal(session.queue[0].quantity, '1');
    assert.equal(session.queue[1].gs1['21'], 'SERIAL-0002');
    assert.throws(() => session.setQuantity(session.queue[0].id, '2'));
});

void test('GRAI without an individual serial extension remains quantity-based', () => {
    const session = new MultiScanSession();
    const product = {
        status: 'matched',
        product: {
            id: 504,
            sku: 'RETURNABLE-504',
            name: 'Returnable asset type',
        },
    };
    const grai = '(8003)00036000291452';

    const first = session.add(
        { value: grai, format: 'GS1-128', source: 'usb' },
        product,
        100,
    );
    const repeated = session.add(
        { value: grai, format: 'GS1-128', source: 'usb' },
        product,
        200,
    );

    assert.equal(first.status, 'added');
    assert.equal(first.line.serialized, false);
    assert.equal(repeated.status, 'incremented');
    assert.equal(repeated.line.quantity, '2');
    assert.equal(session.uniqueCount, 1);
});

void test('GRAI returnable assets are serialized units in the scan queue', () => {
    const session = new MultiScanSession();
    const product = {
        status: 'matched',
        product: { id: 503, sku: 'RETURNABLE-503', name: 'Returnable asset' },
    };
    const grai = '(8003)00036000291452ASSET-RETURN-01';

    const first = session.add(
        { value: grai, format: 'GS1-128', source: 'usb' },
        product,
        100,
    );
    const repeated = session.add(
        { value: grai, format: 'GS1-128', source: 'usb' },
        product,
        200,
    );

    assert.equal(first.status, 'added');
    assert.equal(first.line.serialized, true);
    assert.equal(repeated.status, 'duplicate-ignored');
    assert.equal(session.uniqueCount, 1);
    assert.equal(session.queue[0].quantity, '1');
    assert.throws(() => session.setQuantity(session.queue[0].id, '2'));
});

void test('unknown GS1 scans retain their parsed traceability attributes for review', () => {
    const session = new MultiScanSession();
    const raw = '(01)09506000134352(10)UNMATCHED-LOT(17)260301';
    const result = session.add(
        { value: raw, format: 'GS1-128', source: 'usb' },
        { status: 'unknown' },
        100,
    );

    assert.equal(result.status, 'unknown');
    assert.equal(result.line.gs1['10'], 'UNMATCHED-LOT');
    assert.equal(result.line.gs1['17'], '260301');

    result.line.gs1['10'] = 'EXTERNAL-MUTATION';
    assert.equal(session.queue[0].gs1['10'], 'UNMATCHED-LOT');
});

void test('GS1 GRAI/GIAI/ITIP identifiers preserve individual asset and piece identity', () => {
    const session = new MultiScanSession();
    const product = {
        status: 'matched',
        product: { id: 700, sku: 'ASSET-700', name: 'Tracked asset' },
    };
    const grai = '(01)00036000291452(8003)00036000291452ASSET-01';
    const giai = '(01)00036000291452(8004)ASSET-INDIVIDUAL-01';
    const itip = '(8006)000360002914520001';

    const first = session.add(
        { value: grai, format: 'GS1-128', source: 'usb' },
        product,
        100,
    );
    const repeated = session.add(
        { value: grai, format: 'GS1-128', source: 'usb' },
        product,
        200,
    );
    const second = session.add(
        { value: giai, format: 'GS1-128', source: 'usb' },
        product,
        300,
    );
    const third = session.add(
        { value: itip, format: 'GS1-128', source: 'usb' },
        product,
        400,
    );

    assert.equal(first.status, 'added');
    assert.equal(repeated.status, 'duplicate-ignored');
    assert.equal(second.status, 'added');
    assert.equal(third.status, 'added');
    assert.equal(session.uniqueCount, 3);
    assert.equal(session.queue[0].serialized, true);
    assert.equal(session.queue[1].serialized, true);
    assert.equal(session.queue[2].serialized, true);
});

void test('GS1 harvest date ranges require a later end date across year boundaries', () => {
    assert.deepEqual(
        parseGs1ElementString('(01)00036000291452(7007)261231270101', {
            currentYear: 2026,
        }),
        { '01': '00036000291452', 7007: '261231270101' },
    );
    assert.throws(() =>
        parseGs1ElementString('(01)00036000291452(7007)270101261231', {
            currentYear: 2026,
        }),
    );
    assert.throws(() =>
        parseGs1ElementString('(01)00036000291452(7007)260101260101', {
            currentYear: 2026,
        }),
    );
});

void test('keyboard wedge adapter reset abandons incomplete scans before the next focus session', () => {
    const adapter = new KeyboardWedgeAdapter({
        minLength: 2,
        maxInterKeyDelayMs: 100,
    });

    assert.equal(adapter.push('A', 100).buffer, 'A');
    assert.equal(adapter.push('B', 110).buffer, 'AB');

    adapter.reset();

    assert.equal(adapter.buffer, '');
    assert.equal(adapter.lastKeyAt, 0);
    assert.equal(adapter.push('C', 115).buffer, 'C');
    assert.equal(adapter.push('D', 125).buffer, 'CD');
    assert.equal(adapter.push('Enter', 135).scan, 'CD');
});

void test('GS1 supplemental metadata is detected before product-only draft adapters can discard it', () => {
    assert.equal(hasGs1SupplementalMetadata(null), false);
    assert.equal(hasGs1SupplementalMetadata({}), false);
    assert.equal(hasGs1SupplementalMetadata({ '01': '00036000291452' }), false);
    assert.equal(
        hasGs1SupplementalMetadata({ '01': '00036000291452', 10: 'LOT-42' }),
        true,
    );
    assert.equal(
        hasGs1SupplementalMetadata({ '01': '00036000291452', 17: '270630' }),
        true,
    );
    assert.equal(
        hasGs1SupplementalMetadata({ '01': '00036000291452', 21: 'SERIAL-7' }),
        true,
    );
    assert.equal(
        hasGs1SupplementalMetadata({ 91: 'ORGANIZATION-PRIVATE' }),
        true,
    );
    assert.equal(
        hasGs1SupplementalMetadata({ '01': '00036000291452', 3103: '001250' }),
        true,
    );
});
