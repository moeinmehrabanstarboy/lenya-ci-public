import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const operationsPage = readFileSync(
    new URL(
        '../../../resources/js/components/workspaces/operations/operations-live-page.tsx',
        import.meta.url,
    ),
    'utf8',
);
const scannerCore = readFileSync(
    new URL(
        '../../../resources/js/lib/universal-scanner-core.mjs',
        import.meta.url,
    ),
    'utf8',
);
const viteConfig = readFileSync(
    new URL('../../../vite.config.ts', import.meta.url),
    'utf8',
);

const scannerStart = operationsPage.indexOf('const applyScannedLines');
const scannerEnd = operationsPage.indexOf(
    'const cashMovementIdempotencyKey',
    scannerStart,
);
const scannerApply = operationsPage.slice(scannerStart, scannerEnd);
const scannerReceiptStart = scannerApply.indexOf(
    "if (scannerTarget === 'receipt')",
);
const scannerReceiptEnd = scannerApply.indexOf(
    "if (scannerTarget === 'order')",
    scannerReceiptStart,
);
const scannerReceiptApply = scannerApply.slice(
    scannerReceiptStart,
    scannerReceiptEnd,
);

void test('Vite pre-optimizes the camera reader before first-use WASM loading', () => {
    assert.ok(viteConfig.includes("include: ['zxing-wasm/reader']"));
});

void test('closing the barcode manager reloads the current page with default preservation', () => {
    assert.match(
        operationsPage,
        /setBarcodeManagerProductId\(null\);\s*setBarcodeManagerProductName\(''\);\s*router\.reload\(\);/,
    );
    assert.doesNotMatch(
        operationsPage,
        /router\.reload\(\{\s*preserve(?:Scroll|State)/u,
    );
});

void test('inventory adjustment and transfer scans only populate their existing forms', () => {
    assert.match(operationsPage, /setScannerTarget\('adjustment'\)/);
    assert.match(operationsPage, /setScannerTarget\('transfer'\)/);
    assert.match(scannerApply, /set\('product_id', productId\)/);
    assert.match(scannerApply, /set\('transfer_product_id', productId\)/);
    assert.match(scannerApply, /set\('transfer_quantity', quantity\)/);
    assert.match(scannerApply, /eligible\.length !== 1/);
    assert.doesNotMatch(
        scannerApply,
        /fetch\(|router\.(post|put|patch|delete)\(/,
    );
});

void test('purchase receipt scans map only to lines in the selected order', () => {
    assert.match(operationsPage, /setScannerTarget\(\s*'receipt'\s*,?\s*\)/);
    assert.match(scannerReceiptApply, /orderLines\(scannerReceiptOrderId\)/);
    assert.match(
        scannerReceiptApply,
        /Number\(line\.product_id\) === Number\(item\.productId\)/,
    );
    assert.match(
        scannerReceiptApply,
        /compareDecimalAmounts\(remaining, '0'\)/,
    );
    assert.match(
        scannerReceiptApply,
        /sumDecimalAmounts\(\[entered, scannedQuantity\]\)/,
    );
    assert.match(
        scannerReceiptApply,
        /remainingComparison > 0 \? remaining : requested/,
    );
    assert.doesNotMatch(
        scannerReceiptApply,
        /Number\(item\.quantity\)|accepted\.toFixed\(4\)/,
    );
    assert.match(scannerReceiptApply, /if \(val\(prefix \+ '_method'\)\)/);
    assert.doesNotMatch(
        scannerReceiptApply,
        /fetch\(|router\.(post|put|patch|delete)\(/,
    );
});

void test('scanner order and stocktake drafts accumulate four-decimal quantities without float math', () => {
    assert.match(
        scannerApply,
        /const combinedQuantity = sumDecimalAmounts\(\[/,
    );
    assert.match(scannerApply, /quantity: combinedQuantity/);
    assert.match(scannerApply, /counted_quantity: combinedQuantity/);
    assert.doesNotMatch(
        scannerApply,
        /Number\(next\[index\]\.(quantity|counted_quantity)\)/,
    );
});

void test('multi-scan session total quantity remains an exact decimal string', () => {
    assert.match(
        scannerCore,
        /get totalQuantity\(\) \{[\s\S]*?return scanQuantityFromUnits\(totalUnits\)/,
    );
    assert.doesNotMatch(
        scannerCore,
        /return Number\(totalUnits\) \/ Number\(SCAN_QUANTITY_SCALE\)/,
    );
});

void test('scanner quantity totals and line caps use exact decimal values', () => {
    assert.match(
        scannerDialog,
        /sumDecimalAmounts\(items\.map\(\(item\) => item\.quantity\)\)/,
    );
    assert.match(scannerDialog, /formatDecimalAmount\(totalQuantity\)/);
    assert.match(scannerDialog, /result\?\.status === 'quantity-limit'/);
    assert.doesNotMatch(
        scannerDialog,
        /items\.reduce\(\(sum, item\) => sum \+ Number\(item\.quantity\)/,
    );
});

void test('camera duplicate suppression retains only a bounded recent-value history', () => {
    assert.match(scannerDialog, /MAX_RECENT_CAMERA_VALUES = 128/);
    assert.match(
        scannerDialog,
        /recentCameraRef\.current\.delete\(identity\);\s*recentCameraRef\.current\.set\(identity, now\)/,
    );
    assert.match(
        scannerDialog,
        /while \(recentCameraRef\.current\.size > MAX_RECENT_CAMERA_VALUES\)/,
    );
    assert.match(
        scannerDialog,
        /recentCameraRef\.current\s*\.keys\(\)\s*\.next\(\)\.value/,
    );
});

void test('keyboard wedge timing configuration and timestamps remain bounded', () => {
    assert.match(scannerCore, /MIN_HID_INTER_KEY_DELAY_MS = 20/);
    assert.match(scannerCore, /MAX_HID_INTER_KEY_DELAY_MS = 1000/);
    assert.match(scannerCore, /Number\.isFinite\(requestedInterKeyDelayMs\)/);
    assert.match(
        scannerCore,
        /!Number\.isFinite\(timestamp\) \|\| timestamp < 0/,
    );
});

void test('scanner queues never bypass the existing operation confirmation flow', () => {
    assert.match(operationsPage, /submitOperationsValidated\(/);
    assert.match(operationsPage, /confirmAndSend\(/);
    assert.match(operationsPage, /اسکن بارکد اصلی کالا/);
    assert.match(operationsPage, /اسکن اقلام دریافت سفارش خرید/);
});

const scannerDialog = readFileSync(
    new URL(
        '../../../resources/js/components/workspaces/operations/universal-scanner-dialog.tsx',
        import.meta.url,
    ),
    'utf8',
);

const productBarcodeManager = readFileSync(
    new URL(
        '../../../resources/js/components/workspaces/operations/product-barcode-manager.tsx',
        import.meta.url,
    ),
    'utf8',
);
const storeCatalogService = readFileSync(
    new URL(
        '../../../app/Services/Operations/StoreCatalogExtensionService.php',
        import.meta.url,
    ),
    'utf8',
);
const operationsService = readFileSync(
    new URL(
        '../../../app/Services/Operations/SharedOperationsService.php',
        import.meta.url,
    ),
    'utf8',
);
const barcodeValueService = readFileSync(
    new URL(
        '../../../app/Services/Operations/BarcodeValue.php',
        import.meta.url,
    ),
    'utf8',
);
const manufacturingService = readFileSync(
    new URL(
        '../../../app/Services/Manufacturing/ManufacturingService.php',
        import.meta.url,
    ),
    'utf8',
);
const barcodeRegistryMigration = readFileSync(
    new URL(
        '../../../database/migrations/2026_12_26_141500_create_operations_product_barcodes.php',
        import.meta.url,
    ),
    'utf8',
);
const inventoryTraceabilityService = readFileSync(
    new URL(
        '../../../app/Services/Operations/InventoryTraceabilityService.php',
        import.meta.url,
    ),
    'utf8',
);
const inventoryTraceabilityMigration = readFileSync(
    new URL(
        '../../../database/migrations/2026_12_27_120000_create_operations_inventory_traceability.php',
        import.meta.url,
    ),
    'utf8',
);
const stocktakeTraceabilityMigration = readFileSync(
    new URL(
        '../../../database/migrations/2026_12_27_130000_create_operations_stocktake_traceability_items.php',
        import.meta.url,
    ),
    'utf8',
);

const scannerCoreTypes = readFileSync(
    new URL(
        '../../../resources/js/lib/universal-scanner-core.d.mts',
        import.meta.url,
    ),
    'utf8',
);

const operationsRoutes = readFileSync(
    new URL('../../../routes/operations.php', import.meta.url),
    'utf8',
);
const advancedFinanceRoutes = readFileSync(
    new URL('../../../routes/advanced-finance.php', import.meta.url),
    'utf8',
);
const manufacturingRoutes = readFileSync(
    new URL('../../../routes/manufacturing.php', import.meta.url),
    'utf8',
);

void test('camera decoder names are normalized before validation and resolution', () => {
    assert.ok(
        scannerDialog.includes(
            "const key = format.toLowerCase().replace(/[^a-z0-9]/gu, '');",
        ),
    );
    for (const format of [
        "code93: 'Code 93'",
        "microqrcode: 'Micro QR Code'",
        "pdf417: 'PDF417'",
        "aztec: 'Aztec'",
        "databar: 'GS1 DataBar'",
        "databarexp: 'GS1 DataBar Expanded'",
        "databarexpanded: 'GS1 DataBar Expanded'",
        "databarltd: 'GS1 DataBar Limited'",
        "databarlimited: 'GS1 DataBar Limited'",
    ]) {
        assert.ok(
            scannerDialog.includes(format),
            'Missing camera format mapping: ' + format,
        );
    }
});

void test('camera selector targets enumerated video inputs and the torch is capability-gated', () => {
    assert.match(
        scannerDialog,
        /navigator\.mediaDevices\.enumerateDevices\(\)/,
    );
    assert.match(scannerDialog, /device\.kind === 'videoinput'/);
    assert.match(scannerDialog, /deviceId: \{ exact: targetDeviceId \}/);
    assert.match(scannerDialog, /getCapabilities\?\.\(\)/);
    assert.match(scannerDialog, /capabilities\?\.torch === true/);
    assert.match(scannerDialog, /track\.applyConstraints\(/);
    assert.match(scannerDialog, /cameraRunning && torchSupported/);
    assert.match(
        scannerDialog,
        /getTracks\(\)\.forEach\(\(track\) => track\.stop\(\)\)/,
    );
});

void test('backgrounding the page stops only an active camera stream', () => {
    assert.match(
        scannerDialog,
        /document\.addEventListener\('visibilitychange', handleVisibilityChange\)/,
    );
    assert.match(
        scannerDialog,
        /document\.visibilityState !== 'hidden' \|\| !streamRef\.current/,
    );
    assert.match(
        scannerDialog,
        /if \(document\.visibilityState === 'hidden'\)/,
    );
    assert.match(scannerDialog, /دوربین متوقف شد/);
});

void test('camera disconnect and stale async startup release the active stream safely', () => {
    assert.match(scannerDialog, /activeTrack\?\.addEventListener\(\s*'ended'/);
    assert.match(scannerDialog, /اتصال دوربین قطع شد/);
    assert.match(
        scannerDialog,
        /await createCameraBarcodeDecoder\(\);\s*if \(generation !== cameraGenerationRef\.current\) \{\s*decoder\.dispose\?\.\(\);\s*return;\s*\}/,
    );
    assert.match(
        scannerDialog,
        /if \(generation !== cameraGenerationRef\.current\) return;\s*setCameraRunning\(true\)/,
    );
    assert.match(
        scannerDialog,
        /await videoRef\.current\.play\(\);\s*\}\s*if \(generation !== cameraGenerationRef\.current\) return;/,
    );
});

void test('stale camera startup failures cannot stop a newer active camera session', () => {
    assert.match(
        scannerDialog,
        /catch \(error\) \{\s*if \(generation !== cameraGenerationRef\.current\) return;\s*stopCamera\(\)/,
    );
    assert.match(
        scannerDialog,
        /await decoderRef\.current\.detect\(video\);\s*if \(generation !== cameraGenerationRef\.current\) return;/,
    );
    assert.match(
        scannerDialog,
        /catch\s*\{\s*if \(generation !== cameraGenerationRef\.current\) return;\s*setMessage\(\s*'خواندن تصویر دوربین ناموفق بود/,
    );
});

void test('torch completion is ignored when the active camera stream changes', () => {
    assert.match(
        scannerDialog,
        /const generation = cameraGenerationRef\.current;\s*const nextEnabled = !torchEnabled/,
    );
    assert.match(
        scannerDialog,
        /generation !== cameraGenerationRef\.current \|\|\s*streamRef\.current\?\.getVideoTracks\(\)\[0\] !== track/,
    );
});

void test('closed scanner sessions ignore stale resolver responses and isolate pending identities', () => {
    assert.match(scannerDialog, /const requestSession = sessionRef\.current/);
    assert.match(
        scannerDialog,
        /const requestGeneration = sessionGenerationRef\.current/,
    );
    assert.match(
        scannerDialog,
        /requestGeneration !== sessionGenerationRef\.current \|\|\s*sessionRef\.current !== requestSession/,
    );
    assert.match(
        scannerDialog,
        /requestGeneration === sessionGenerationRef\.current &&\s*sessionRef\.current === requestSession/,
    );
    assert.match(
        scannerDialog,
        /pendingRef\.current\.delete\(identity\);\s*setBusy\(pendingRef\.current\.size > 0\)/,
    );
    assert.match(
        scannerDialog,
        /const resolverControllersRef = useRef<Set<AbortController>>\(new Set\(\)\)/,
    );
    assert.match(
        scannerDialog,
        /resolverControllersRef\.current\.add\(requestController\)/,
    );
    assert.match(scannerDialog, /signal: requestController\.signal/);
    assert.match(
        scannerDialog,
        /resolverControllersRef\.current\.forEach\(\(controller\) =>\s*controller\.abort\(\),?\s*\)/,
    );
    assert.match(scannerDialog, /abortPendingResolvers\(\)/);
    assert.match(scannerDialog, /sessionGenerationRef\.current \+= 1/);
});

void test('GS1 internal AIs remain local and are excluded from resolver network payloads', () => {
    assert.match(scannerCore, /const GS1_INTERNAL_AIS = new Set\(\[/);
    for (const ai of [
        '90',
        '91',
        '92',
        '93',
        '94',
        '95',
        '96',
        '97',
        '98',
        '99',
    ]) {
        assert.ok(
            scannerCore.includes("'" + ai + "'"),
            'Missing internal GS1 AI ' + ai,
        );
    }
    assert.match(
        scannerCore,
        /export function prepareGs1ResolverValue\(input, format = null\)/,
    );
    assert.match(
        scannerCore,
        /gs1Metadata\(ai\)\.fixed === null &&\s*index < publicEntries\.length - 1/,
    );
    assert.match(scannerCore, /String\.fromCharCode\(29\)/);
    assert.match(scannerDialog, /prepareGs1ResolverValue\(value, format\)/);
    assert.match(
        scannerDialog,
        /body: JSON\.stringify\(\{ value: resolverValue, format \}\)/,
    );
    assert.match(scannerDialog, /if \(internalAis\.length > 0\)/);
    assert.match(scannerDialog, /if \(resolverValue === ''\)/);
    assert.match(
        scannerDialog,
        /requestSession\.add\(\s*\{ value, format: format \?\? undefined, source: scanSource \}/,
    );
    assert.match(scannerDialog, /localResult\.status === 'queue-limit'/);
    assert.match(scannerDialog, /localResult\.status === 'duplicate-ignored'/);
    assert.match(scannerDialog, /isGs1InternalAi\(ai\)/);
    assert.match(
        scannerDialog,
        /فیلدهای داخلی GS1 در صف محلی نگه داشته شدند و برای شناسایی سرور ارسال نشدند/,
    );
    assert.match(scannerDialog, /فیلدهای داخلی GS1 ارسال نشدند/);
});

void test('resolver response metadata cannot inject private GS1 AIs into the local queue', () => {
    assert.match(
        scannerCore,
        /Object\.entries\(serverGs1\)\.filter\(\s*\(\[ai\]\)\s*=>\s*!isGs1InternalAi\(ai\)\s*\)/,
    );
    assert.match(
        scannerCore,
        /const serverGs1 =\s*matchedProduct\?\.gs1\s*&&\s*typeof matchedProduct\.gs1 === 'object'/,
    );
    assert.match(
        scannerCore,
        /gs1 = \{ \.\.\.gs1, \.\.\.parseGs1ElementString\(normalized\.value\) \}/,
    );
});

void test('resolver network concurrency is capped without blocking local-only GS1 scans', () => {
    assert.match(scannerDialog, /MAX_PENDING_RESOLVER_REQUESTS = 16/);
    assert.match(
        scannerDialog,
        /pendingRef\.current\.size >= MAX_PENDING_RESOLVER_REQUESTS/,
    );
    assert.match(
        scannerDialog,
        /تعداد درخواست‌های شناسایی هم‌زمان به سقف رسیده است/,
    );
    assert.ok(
        scannerDialog.indexOf("if (resolverValue === '')") <
            scannerDialog.indexOf(
                'pendingRef.current.size >= MAX_PENDING_RESOLVER_REQUESTS',
            ),
        'Internal-only scans must remain local even when resolver concurrency is full.',
    );
});

void test('resolver requests have a bounded timeout and clear the timer after completion', () => {
    assert.match(scannerDialog, /RESOLVER_TIMEOUT_MS = 15000/);
    assert.match(
        scannerDialog,
        /const timeoutId = window\.setTimeout\(\(\) => \{\s*timedOut = true;\s*requestController\.abort\(\)/,
    );
    assert.match(
        scannerDialog,
        /if \(timedOut\)\s*throw new Error\(\s*'پاسخ سرویس شناسایی بارکد بیش از حد طول کشید/,
    );
    assert.match(scannerDialog, /window\.clearTimeout\(timeoutId\)/);
});

void test('camera WASM decoding is rate-limited independently of display refresh rate', () => {
    assert.match(scannerDialog, /CAMERA_DECODE_INTERVAL_MS = 120/);
    assert.match(
        scannerDialog,
        /timestamp - lastDecodeAtRef\.current\s*>=\s*CAMERA_DECODE_INTERVAL_MS/,
    );
    assert.match(scannerDialog, /lastDecodeAtRef\.current = timestamp/);
    assert.match(scannerDialog, /requestAnimationFrame\(scanFrame\)/);
});

void test('scan quantity validation matches the four-decimal operation contract', () => {
    assert.ok(scannerDialog.includes('!/^\\d+(?:\\.\\d{1,4})?$/u'));
    assert.ok(scannerDialog.includes('min="0.0001"'));
    assert.match(scannerDialog, /step="0\.0001"/);
    assert.match(scannerDialog, /حداکثر با چهار رقم اعشار/);
});

const fixedAssetsPage = readFileSync(
    new URL(
        '../../../resources/js/pages/workspaces/fixed-assets/index.tsx',
        import.meta.url,
    ),
    'utf8',
);

const fixedAssetController = readFileSync(
    new URL(
        '../../../app/Http/Controllers/Workspaces/WorkspaceFixedAssetController.php',
        import.meta.url,
    ),
    'utf8',
);
const scannerBrowserWorkflow = readFileSync(
    new URL('../../../.github/workflows/scanner-browser.yml', import.meta.url),
    'utf8',
);

void test('fixed asset scan page is included in canonical formatter coverage', () => {
    const sourcePath = 'resources/js/pages/workspaces/fixed-assets/index.tsx';
    assert.equal(scannerBrowserWorkflow.split(sourcePath).length - 1, 5);
});

void test('fixed asset GS1 registration uses exactly one explicit asset identity', () => {
    const assetApplyStart = fixedAssetsPage.indexOf('function applyAssetScan(');
    const assetApplyEnd = fixedAssetsPage.indexOf(
        'const countCards:',
        assetApplyStart,
    );
    const assetApply = fixedAssetsPage.slice(assetApplyStart, assetApplyEnd);

    assert.ok(assetApplyStart >= 0 && assetApplyEnd > assetApplyStart);
    assert.ok(assetApply.includes("['8004', '8003', '8002']"));
    assert.ok(assetApply.includes('candidate.gs1?.[ai]?.trim()'));
    assert.ok(assetApply.includes('gs1AssetIdentifiers.length > 1'));
    assert.ok(assetApply.includes('gs1AssetIdentifiers.length === 1'));
    assert.ok(assetApply.includes('gs1AssetIdentifiers[0]'));
    assert.match(
        assetApply,
        /assetScannerMode === 'register'[\s\S]*?gs1AssetIdentifiers\.length > 1[\s\S]*?return;/,
    );
});

void test('fixed-asset QR scans resolve within workspace and branch visibility', () => {
    const assetApplyStart = fixedAssetsPage.indexOf('function applyAssetScan(');
    const assetApplyEnd = fixedAssetsPage.indexOf(
        'const countCards:',
        assetApplyStart,
    );
    const assetApply = fixedAssetsPage.slice(assetApplyStart, assetApplyEnd);
    assert.ok(assetApplyStart >= 0 && assetApplyEnd > assetApplyStart);
    assert.match(assetApply, /if \(items\.length !== 1\)/);
    assert.ok(
        assetApply.indexOf('if (items.length !== 1)') <
            assetApply.indexOf('const candidate = items[0]'),
        'A single-asset form must reject multi-scan queues before choosing a candidate.',
    );
    assert.match(assetApply, /هیچ موردی اعمال نشد/);
    assert.match(assetApply, /setSearch\(candidate\.sku\)/);
    assert.doesNotMatch(
        assetApply,
        /router\.(post|put|patch|delete)\(/,
        'Scanning an asset must never submit a registration or lifecycle mutation.',
    );

    assert.match(fixedAssetController, /FixedAsset::query\(\)/);
    assert.match(fixedAssetController, /branchScope/);
    assert.match(fixedAssetController, /LENYA-ASSET:/);
    assert.match(fixedAssetController, /'status' => 'ambiguous'/);
    assert.match(fixedAssetController, /'status' => 'unknown'/);
    assert.match(fixedAssetController, /'type' => 'fixed_asset'/);
    assert.match(fixedAssetsPage, /fixed-assets\/scanner\/resolve/);
    assert.match(fixedAssetsPage, /setCreateField\('asset_code', code\)/);
    assert.match(fixedAssetsPage, /openAssetScanner\('lookup'\)/);
    assert.match(fixedAssetsPage, /openAssetScanner\('register'\)/);
    assert.match(fixedAssetsPage, /duplicatePolicy="ignore"/);
    assert.match(fixedAssetsPage, /quantityEnabled=\{false\}/);
});

const manufacturingPage = readFileSync(
    new URL(
        '../../../resources/js/pages/workspaces/manufacturing/order.tsx',
        import.meta.url,
    ),
    'utf8',
);

void test('manufacturing scanner resolves reserved stock materials from the current order only', () => {
    assert.match(manufacturingService, /resolveOrderMaterialScan/);
    assert.match(manufacturingService, /materials\.production_order_id/);
    assert.match(manufacturingService, /materials\.product_id/);
    assert.match(manufacturingService, /materials\.supply_mode/);
    assert.match(manufacturingService, /this->assertBranchAccess/);
    assert.match(manufacturingService, /operations_product_barcodes/);
    assert.match(manufacturingService, /remainingReserved/);
    assert.match(manufacturingRoutes, /orders\/\{order\}\/scanner\/resolve/);
    assert.match(manufacturingPage, /setMaterialScannerOpen\(true\)/);
    assert.match(
        manufacturingPage,
        /resolveEndpoint=\{\s*orderUrl \+\s*\(scannerMode === 'output'\s*\?\s*'\/output-scanner\/resolve'\s*:\s*'\/scanner\/resolve'\s*\)\s*\}/,
    );
    assert.match(manufacturingPage, /materialForm\.setData\('material_id'/);
    assert.match(manufacturingPage, /materialForm\.setData\('quantity'/);
    assert.match(
        manufacturingPage,
        /Math\.min\(\s*remainingAllowance,\s*remainingReserved,\s*latestRemaining,?\s*\)/,
    );
    assert.match(manufacturingPage, /ثبت مصرف مواد/);
    assert.doesNotMatch(
        manufacturingPage,
        /resolveOrderMaterialScan\([^)]*write/i,
    );
});

void test('manufacturing scan queues carry the live reserved material limit into the draft', () => {
    const scannerCore = readFileSync(
        new URL(
            '../../../resources/js/lib/universal-scanner-core.mjs',
            import.meta.url,
        ),
        'utf8',
    );
    const manufacturingService = readFileSync(
        new URL(
            '../../../app/Services/Manufacturing/ManufacturingService.php',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(manufacturingService, /'remaining_quantity' => \$remaining/);
    assert.match(
        scannerCore,
        /remainingQuantity: matchedProduct\?\.remaining_quantity \?\? null/,
    );
    assert.match(manufacturingPage, /scanned\.remainingQuantity/);
    assert.match(
        manufacturingPage,
        /Math\.min\(\s*remainingAllowance,\s*remainingReserved,\s*latestRemaining,?\s*\)/,
    );
});

void test('manufacturing scan queue refreshes the latest server-side material allowance', () => {
    const scannerCore = readFileSync(
        new URL(
            '../../../resources/js/lib/universal-scanner-core.mjs',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(
        scannerCore,
        /matchedProduct\?\.remaining_quantity !== undefined/,
    );
    assert.match(
        scannerCore,
        /existing\.remainingQuantity = matchedProduct\.remaining_quantity/,
    );
    assert.match(manufacturingPage, /scanned\.remainingQuantity/);
});

const branchTransferPage = readFileSync(
    new URL(
        '../../../resources/js/pages/workspaces/branches/transfers/index.tsx',
        import.meta.url,
    ),
    'utf8',
);

void test('branch transfer scans retain validated GS1 lot and serial identities in draft items', () => {
    const start = branchTransferPage.indexOf(
        'function applyScannedTransferItems',
    );
    const end = branchTransferPage.indexOf('function itemFieldError', start);
    const applyBody = branchTransferPage.slice(start, end);

    assert.ok(start >= 0 && end > start);
    assert.match(branchTransferPage, /setScannerOpen\(true\)/);
    assert.match(branchTransferPage, /UniversalScannerDialog/);
    assert.match(branchTransferPage, /workspaceId=\{branch\.workspace_id\}/);
    assert.match(branchTransferPage, /onApply=\{applyScannedTransferItems\}/);
    assert.match(applyBody, /hasGs1SupplementalMetadata\(gs1\)/);
    assert.match(applyBody, /raw_value: code\.value/);
    assert.match(applyBody, /kind: serial \? 'serial' : 'lot'/);
    assert.match(applyBody, /traceability: group\.traceability/);
    assert.match(applyBody, /mixedTraceability/);
    assert.match(applyBody, /duplicateSerial/);
    assert.match(
        branchTransferPage,
        /const emptyItem = \(\): DraftItem => \(\{[\s\S]*?source_warehouse_id: '',[\s\S]*?destination_warehouse_id: ''[\s\S]*?traceability: \[\]/,
    );
    assert.match(
        branchTransferPage,
        /readOnly=\{\s*item\.traceability\s*\.length > 0\s*\}/,
    );
    assert.match(
        branchTransferPage,
        /traceability: item\.traceability\.map\(\s*\(\{ raw_value, quantity, format \}\)/,
    );
    assert.match(branchTransferPage, /branchTransferPage\.scan\.kind\.serial/);
    assert.doesNotMatch(applyBody, /form\.post\(|router\.post\(/);
});

void test('branch transfer history displays immutable lot and serial identities', () => {
    assert.match(
        branchTransferPage,
        /traceability\?:\s*\{\s*kind: 'lot' \| 'serial';\s*identifier: string;\s*quantity: string;\s*\}\[\]/,
    );
    assert.match(
        branchTransferPage,
        /item\.traceability\.map\(\s*\(\s*entry,\s*traceIndex,?\s*\)\s*=>/,
    );
    assert.match(branchTransferPage, /branchTransferPage\.scan\.kind\.serial/);
    assert.match(branchTransferPage, /branchTransferPage\.scan\.kind\.lot/);
});

void test('GS1 carrier prefixes map to the correct symbology and FNC1 remains generic', () => {
    assert.match(
        scannerDialog,
        /value\.startsWith\('\]C1'\).*return 'GS1-128'/,
    );
    assert.match(
        scannerDialog,
        /value\.startsWith\('\]d2'\).*return 'GS1 DataMatrix'/,
    );
    assert.match(
        scannerDialog,
        /value\.startsWith\('\]Q3'\).*return 'GS1 QR Code'/,
    );
    assert.match(
        scannerDialog,
        /value\.startsWith\('\]e0'\).*return 'GS1 DataBar'/,
    );
    assert.ok(scannerDialog.includes(String.raw`value.includes('\x1d')`));
    assert.match(scannerDialog, /return 'GS1';/);
    assert.doesNotMatch(
        scannerDialog,
        /value\.includes\('\\\\x1d'\).*return 'GS1-128'/,
    );
});

void test('GS1 traceability fields are displayed and serial line quantity remains fixed', () => {
    const scannerCore = readFileSync(
        new URL(
            '../../../resources/js/lib/universal-scanner-core.mjs',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(scannerDialog, /item\.gs1\['10'\]/);
    assert.match(scannerDialog, /item\.gs1\['17'\]/);
    assert.match(scannerDialog, /item\.gs1\['21'\]/);
    assert.match(scannerDialog, /item\.gs1\['11'\]/);
    assert.match(scannerDialog, /item\.gs1\['15'\]/);
    assert.match(scannerDialog, /item\.gs1\['16'\]/);
    assert.match(scannerDialog, /item\.gs1\['30'\]/);
    assert.match(scannerDialog, /item\.gs1\['37'\]/);
    assert.match(scannerDialog, /item\.gs1\['3103'\]/);
    assert.match(scannerDialog, /item\.gs1\['8001'\]/);
    assert.match(scannerDialog, /item\.gs1\['8003'\]/);
    assert.match(scannerDialog, /item\.gs1\['8004'\]/);
    assert.match(scannerDialog, /item\.gs1\['8005'\]/);
    assert.match(scannerDialog, /item\.gs1\['8006'\]/);
    assert.match(scannerDialog, /item\.gs1\['8010'\]/);
    assert.match(scannerDialog, /item\.gs1\['8011'\]/);
    assert.match(scannerDialog, /item\.gs1\['8012'\]/);
    assert.match(scannerDialog, /item\.gs1\['8013'\]/);
    assert.match(scannerDialog, /item\.gs1\['8019'\]/);
    assert.match(scannerDialog, /item\.gs1\['8026'\]/);
    assert.match(scannerDialog, /item\.gs1\['8030'\]/);
    assert.match(scannerDialog, /item\.gs1\['8008'\]/);
    assert.match(scannerDialog, /item\.gs1\['7003'\]/);
    assert.match(scannerDialog, /item\.gs1\['7004'\]/);
    assert.match(scannerDialog, /item\.gs1\['7005'\]/);
    assert.match(scannerDialog, /item\.gs1\['7006'\]/);
    assert.match(scannerDialog, /item\.gs1\['7008'\]/);
    assert.match(scannerDialog, /item\.gs1\['7009'\]/);
    assert.match(scannerDialog, /item\.gs1\['7010'\]/);
    assert.match(scannerDialog, /item\.gs1\['7007'\]/);
    assert.match(scannerDialog, /item\.gs1\['7011'\]/);
    assert.match(scannerDialog, /item\.gs1\['7020'\]/);
    assert.match(scannerDialog, /item\.gs1\['7021'\]/);
    assert.match(scannerDialog, /item\.gs1\['7022'\]/);
    assert.match(
        scannerCore,
        /const GS1_TRACEABILITY_AIS = Object\.freeze\(\[/,
    );
    for (const ai of [
        '7003',
        '7004',
        '7005',
        '7006',
        '7007',
        '7008',
        '7009',
        '7010',
        '7011',
        '7020',
        '7021',
        '7022',
    ]) {
        assert.ok(
            scannerCore.includes("'" + ai + "'"),
            'Missing traceability AI ' + ai,
        );
    }
    assert.match(scannerDialog, /item\.serialized/);
    assert.match(
        scannerDialog,
        /item\.status !== 'matched'\s*\|\|\s*item\.serialized/,
    );
    for (const ai of [
        '8001',
        '8002',
        '8003',
        '8004',
        '8005',
        '8006',
        '8008',
        '8010',
        '8011',
        '8012',
        '8013',
        '8017',
        '8018',
        '8019',
        '8026',
        '8030',
    ]) {
        assert.match(
            scannerCore,
            new RegExp('(?:^|\\n)\\s*' + ai + ':\\s*'),
            'Missing GS1 logistics AI ' + ai,
        );
    }
    assert.match(scannerCore, /const GS1_SERIAL_AIS = new Set\(\[/);
    assert.match(
        scannerCore,
        /graiHasSerial =\s*typeof gs1\?\.\['8003'\] === 'string' && gs1\['8003'\]\.length > 14/,
    );
});

void test('camera capture stops when the document is hidden and requires an explicit restart', () => {
    assert.match(
        scannerDialog,
        /addEventListener\('visibilitychange', handleVisibilityChange\)/,
    );
    assert.match(scannerDialog, /document\.visibilityState !== 'hidden'/);
    assert.match(
        scannerDialog,
        /stopCamera\(\);\s*setMessage\(\s*'برای حفظ حریم خصوصی/,
    );
    assert.match(
        scannerDialog,
        /if \(document\.visibilityState === 'hidden'\)[\s\S]*?return;/,
    );
});

void test('GS1 internal-AI resolver helpers have matching TypeScript declarations', () => {
    assert.match(scannerCoreTypes, /export type PreparedGs1ResolverValue = \{/);
    assert.match(scannerCoreTypes, /resolverValue: string \| null;/);
    assert.match(scannerCoreTypes, /internalAis: string\[\];/);
    assert.match(
        scannerCoreTypes,
        /export function isGs1InternalAi\(ai: string\): boolean;/,
    );
    assert.match(
        scannerCoreTypes,
        /export function prepareGs1ResolverValue\([\s\S]*input: string,[\s\S]*format\?: string \| null,[\s\S]*\): PreparedGs1ResolverValue;/,
    );
    assert.match(scannerDialog, /prepareGs1ResolverValue\(value, format\)/);
    assert.match(scannerDialog, /isGs1InternalAi\(ai\)/);
});

void test('product barcode manager exposes the supported symbologies for manual registration', () => {
    for (const format of [
        'EAN-13',
        'EAN-8',
        'UPC-A',
        'UPC-E',
        'Code 128',
        'Code 39',
        'Code 93',
        'ITF',
        'ITF-14',
        'GS1-128',
        'GS1',
        'QR Code',
        'Micro QR Code',
        'GS1 QR Code',
        'Data Matrix',
        'GS1 DataMatrix',
        'PDF417',
        'Aztec',
        'GS1 DataBar',
        'GS1 DataBar Expanded',
        'GS1 DataBar Limited',
    ]) {
        assert.ok(
            productBarcodeManager.includes('<option value="' + format + '">'),
            'Missing manual barcode format option: ' + format,
        );
    }
});

void test('product barcode registration strips internal GS1 AIs before persistence', () => {
    assert.match(
        productBarcodeManager,
        /prepareGs1ResolverValue\(normalized, barcodeFormat\)/,
    );
    assert.match(
        productBarcodeManager,
        /if \(prepared\.resolverValue === null\)/,
    );
    assert.match(productBarcodeManager, /value: prepared\.value/);
    assert.match(
        productBarcodeManager,
        /فیلدهای داخلی ۹۰ تا ۹۹ برای ثبت سمت سرور حذف شدند/,
    );
    assert.match(
        operationsService,
        /BarcodeValue::prepareGs1ResolverValue\(\$value, \$format\)/,
    );
    assert.match(
        operationsService,
        /BarcodeValue::assertProductIdentifier\(\s*\(string\) \(\$data\['value'\] \?\? ''\),\s*\$data\['format'\] \?\? null,\s*'value',?\s*\)/,
    );
});

void test('multi-scan barcode registration reports partial failures and refreshes the registry once', () => {
    const start = productBarcodeManager.indexOf('const addScanned = async');
    const end = productBarcodeManager.indexOf('\n    return (', start);
    assert.ok(start >= 0 && end > start);
    const batch = productBarcodeManager.slice(start, end);

    assert.match(batch, /if \(!canManage \|\| busy\) return/);
    assert.match(
        productBarcodeManager,
        /prepareProductBarcode\(barcodeValue, barcodeFormat\)/,
    );
    assert.match(batch, /const failures: string\[\] = \[\]/);
    assert.match(batch, /for \(const scanned of unique\.values\(\)\)/);
    assert.match(batch, /await request\(endpoint, 'POST'/);
    assert.match(
        batch,
        /prepareProductBarcode\(\s*scanned\.value,\s*scanned\.format,?\s*\)/,
    );
    assert.match(batch, /const payload = await request\(endpoint, 'GET'\)/);
    assert.match(batch, /distinctFailures\.slice\(0, 3\)/);
    assert.match(batch, /refreshFailed/);
    assert.doesNotMatch(batch, /await addBarcode\(/);
});
void test('scanner mode controls and scan queue expose assistive technology semantics', () => {
    assert.match(scannerDialog, /role="group"\s+aria-label="روش اسکن"/);
    assert.match(scannerDialog, /aria-pressed=\{source === 'camera'\}/);
    assert.match(scannerDialog, /aria-pressed=\{source === 'hid'\}/);
    assert.match(scannerDialog, /role="list"\s+aria-label="صف اسکن"/);
    assert.match(scannerDialog, /role="listitem"/);
});

void test('HID partial buffers reset on blur, rejected paste and scan-source lifecycle changes', () => {
    assert.match(
        scannerDialog,
        /onBlur=\{\(\) => \{\s*adapterRef\.current\.reset\(\);\s*setHidPreview\(''\);\s*\}\}/,
    );
    assert.match(
        scannerDialog,
        /onPaste=\{\(event\) => \{\s*event\.preventDefault\(\);\s*adapterRef\.current\.reset\(\);\s*setHidPreview\(''\);/,
    );
    assert.doesNotMatch(
        scannerDialog,
        /onChange=\{\(\) => \{\s*adapterRef\.current\.reset\(\);/,
    );
    assert.match(
        scannerDialog,
        /useEffect\(\(\) => \{\s*adapterRef\.current\.reset\(\);\s*setHidPreview\(''\);/,
    );
});

void test('domain draft adapters reject unmapped GS1 metadata instead of silently dropping traceability', () => {
    const manufacturingStart = manufacturingPage.indexOf(
        'function applyScannedMaterials',
    );
    const manufacturingEnd = manufacturingPage.indexOf(
        'const totalProduced',
        manufacturingStart,
    );
    const manufacturingApply = manufacturingPage.slice(
        manufacturingStart,
        manufacturingEnd,
    );
    assert.ok(manufacturingStart >= 0 && manufacturingEnd > manufacturingStart);
    assert.match(
        manufacturingApply,
        /items\.some\(\(item\) => hasGs1SupplementalMetadata\(item\.gs1\)\)/,
    );
    assert.ok(
        manufacturingApply.indexOf('hasGs1SupplementalMetadata') <
            manufacturingApply.indexOf("materialForm.setData('quantity'"),
    );

    const transferStart = branchTransferPage.indexOf(
        'function applyScannedTransferItems',
    );
    const transferEnd = branchTransferPage.indexOf(
        'function itemFieldError',
        transferStart,
    );
    const transferApply = branchTransferPage.slice(transferStart, transferEnd);
    assert.ok(transferStart >= 0 && transferEnd > transferStart);
    assert.match(
        transferApply,
        /const gs1 = item\.gs1;\s*const traceable = hasGs1SupplementalMetadata\(gs1\);/,
    );
    assert.match(
        transferApply,
        /if \(\(!serial && !lot\) \|\| !hasGtin \|\| !code\.value\.trim\(\)\) \{\s*invalidTraceability = true;\s*break;/,
    );
    assert.match(
        transferApply,
        /traceabilityScan = \{\s*raw_value: code\.value,[\s\S]*?identifier: serial \?\? lot \?\? ''/,
    );
    assert.ok(
        transferApply.indexOf('hasGs1SupplementalMetadata') <
            transferApply.indexOf('grouped.set('),
    );

    assert.match(scannerApply, /hasGs1SupplementalMetadata\(item\.gs1\)/);
    assert.ok(
        scannerApply.indexOf('hasGs1SupplementalMetadata') <
            scannerApply.indexOf("if (scannerTarget === 'catalog')"),
    );
    assert.ok(
        scannerApply.indexOf('hasGs1SupplementalMetadata') <
            scannerApply.indexOf('writeReceiptDraft(draftKey, accepted)'),
    );
});

void test('product barcode aliases reject GS1 metadata that belongs to a lot or individual unit', () => {
    assert.match(
        productBarcodeManager,
        /hasGs1SupplementalMetadata\(\s*parseGs1ElementString\(\s*prepared\.resolverValue\s*\)\s*,?\s*\)/,
    );
    assert.match(productBarcodeManager, /فقط GTIN خالص را ثبت کنید/);
    assert.match(operationsService, /BarcodeValue::assertProductIdentifier\(/);
    assert.match(
        barcodeValueService,
        /hasSupplementalGs1Metadata\(\$attributes\)/,
    );
    assert.match(
        barcodeValueService,
        /public static function assertProductIdentifier/,
    );
    assert.match(barcodeValueService, /بارکد اصلی کالا باید GTIN خالص باشد/);
});

void test('legacy create and update product forms validate product GTIN semantics in the service boundary', () => {
    const storeStart = operationsService.indexOf(
        'public function storeProduct(',
    );
    const storeEnd = operationsService.indexOf(
        'public function ',
        storeStart + 20,
    );
    const updateStart = operationsService.indexOf(
        'public function updateProduct(',
    );
    const updateEnd = operationsService.indexOf(
        'public function ',
        updateStart + 20,
    );
    const addStart = operationsService.indexOf(
        'public function addProductBarcode(',
    );
    const addEnd = operationsService.indexOf('public function ', addStart + 20);
    assert.ok(storeStart >= 0 && storeEnd > storeStart);
    assert.ok(updateStart >= 0 && updateEnd > updateStart);
    assert.ok(addStart >= 0 && addEnd > addStart);
    assert.match(
        operationsService.slice(storeStart, storeEnd),
        /BarcodeValue::assertProductIdentifier\(\$rawBarcode, null, 'barcode'\)/,
    );
    assert.match(
        operationsService.slice(updateStart, updateEnd),
        /BarcodeValue::assertProductIdentifier\(\$rawBarcode, null, 'barcode'\)/,
    );
    assert.match(
        operationsService.slice(addStart, addEnd),
        /BarcodeValue::assertProductIdentifier\([\s\S]{0,180}'value'/,
    );
    assert.match(
        barcodeValueService,
        /public static function assertProductIdentifier/,
    );
});

void test('store catalog base products and variants share the server-side GTIN-only barcode boundary', () => {
    for (const methodName of [
        'createVariant',
        'updateBaseProduct',
        'updateVariant',
    ]) {
        const start = storeCatalogService.indexOf(
            'public function ' + methodName + '(',
        );
        const end = storeCatalogService.indexOf('public function ', start + 30);
        assert.ok(
            start >= 0 && end > start,
            'Missing catalog method: ' + methodName,
        );
        const method = storeCatalogService.slice(start, end);
        const replayGuard = method.indexOf('if ($existing');
        const validation = method.indexOf(
            "BarcodeValue::assertProductIdentifier($barcode, null, 'barcode')",
        );
        assert.ok(
            replayGuard >= 0 && validation > replayGuard,
            'Exact idempotent replay must remain stable: ' + methodName,
        );
        assert.match(
            method,
            /BarcodeValue::assertProductIdentifier\(\$barcode, null, 'barcode'\)/,
        );
    }
});

void test('legacy supplemental GS1 values cannot bypass the product identifier registry', () => {
    assert.match(
        operationsService,
        /\$hasSupplementalGs1Metadata = BarcodeValue::hasSupplementalGs1Metadata\(\$gs1\)/,
    );
    assert.match(
        operationsService,
        /\$hasSupplementalGs1Metadata && \(string\) \$row->value === \$value/,
    );
    assert.match(
        operationsService,
        /\$hasSupplementalGs1Metadata && \(string\) \$row->barcode === \$value/,
    );
    assert.match(
        manufacturingService,
        /\$hasSupplementalGs1Metadata = BarcodeValue::hasSupplementalGs1Metadata\(\$gs1\)/,
    );
    assert.match(
        manufacturingService,
        /\$hasSupplementalGs1Metadata[\s\S]{0,100}&&\s*\(string\) \(\$product->barcode \?\? ''\)\s*===\s*\$value/,
    );
    assert.match(
        barcodeRegistryMigration,
        /BarcodeValue::assertProductIdentifier\(\(string\) \$product->barcode\)/,
    );
    assert.match(
        barcodeRegistryMigration,
        /catch \(ValidationException\)[\s\S]{0,180}continue;/,
    );
});

void test('manufacturing scan resolver rejects private GS1 AIs before any lookup', () => {
    const start = manufacturingService.indexOf(
        'private function resolveOrderScan(',
    );
    const end = manufacturingService.indexOf('public function ', start + 40);
    assert.ok(start >= 0 && end > start);
    const resolver = manufacturingService.slice(start, end);
    const prepare = resolver.indexOf(
        'BarcodeValue::prepareGs1ResolverValue($value, $format)',
    );
    const lookup = resolver.indexOf(
        "DB::table('manufacturing_production_orders')",
    );
    assert.ok(prepare >= 0 && lookup > prepare);
    assert.match(resolver, /\$value = \$prepared\['resolver_value'\] \?\? ''/);
    assert.match(resolver, /BarcodeValue::parseGs1\(\$value\)/);
});

void test('camera capture loop does not wait for server barcode resolution', () => {
    const scanFrameStart = scannerDialog.indexOf('const scanFrame = async');
    const scanFrameEnd = scannerDialog.indexOf(
        '\n            };',
        scanFrameStart,
    );
    assert.ok(scanFrameStart >= 0 && scanFrameEnd > scanFrameStart);
    const scanFrame = scannerDialog.slice(scanFrameStart, scanFrameEnd);

    assert.match(
        scanFrame,
        /void handleValue\(\s*detection\.rawValue,\s*detectedFormat,\s*'camera',?\s*\)\.catch/,
    );
    assert.doesNotMatch(scanFrame, /await handleValue\(/);
    assert.match(scannerDialog, /MAX_PENDING_RESOLVER_REQUESTS = 16/);
    assert.match(
        scanFrame,
        /frameRef\.current = window\.requestAnimationFrame\(scanFrame\)/,
    );
});

void test('scanner resolver endpoints remain workspace-scoped and rate-limited', () => {
    const scannerResolveIndex = operationsRoutes.indexOf(
        "Route::post('/scanner/resolve'",
    );
    const scannerGroupStart = operationsRoutes.lastIndexOf(
        "Route::middleware('workspace.profile:*,operations|inventory')->group(function (): void {",
        scannerResolveIndex,
    );
    const scannerGroupEnd = operationsRoutes.indexOf(
        '\n    });',
        scannerResolveIndex,
    );
    assert.ok(
        scannerResolveIndex >= 0 &&
            scannerGroupStart >= 0 &&
            scannerGroupEnd > scannerResolveIndex,
    );
    const scannerRouteGroup = operationsRoutes.slice(
        scannerGroupStart,
        scannerGroupEnd,
    );
    assert.match(
        scannerRouteGroup,
        /Route::post\('\/scanner\/resolve'[\s\S]*?->middleware\('throttle:120,1'\)/,
    );
    assert.match(
        operationsRoutes,
        /Route::get\('\/catalog\/products\/\{product\}\/barcodes'[\s\S]*?->middleware\('throttle:60,1'\)/,
    );
    assert.match(
        operationsRoutes,
        /Route::post\('\/catalog\/products\/\{product\}\/barcodes'[\s\S]*?->middleware\('throttle:30,1'\)/,
    );
    assert.match(
        operationsRoutes,
        /Route::delete\('\/catalog\/products\/\{product\}\/barcodes\/\{barcode\}'[\s\S]*?->middleware\('throttle:20,1'\)/,
    );
    assert.match(
        advancedFinanceRoutes,
        /Route::post\('\/fixed-assets\/scanner\/resolve'[\s\S]*?->middleware\(\['workspace\.module:finance', 'throttle:120,1'\]\)/,
    );
    assert.match(
        manufacturingRoutes,
        /Route::post\('\/orders\/\{order\}\/scanner\/resolve'[\s\S]*?->whereNumber\('order'\)[\s\S]*?->middleware\('throttle:120,1'\)/,
    );
});

void test('scanner dialog pauses safely and resumes the same multi-scan session', () => {
    assert.match(
        scannerDialog,
        /const pauseSession = \(\) => \{[\s\S]*?session\.pause\(\)/,
    );
    assert.match(
        scannerDialog,
        /sessionGenerationRef\.current \+= 1;[\s\S]*?abortPendingResolvers\(\);[\s\S]*?setSessionPaused\(true\)/,
    );
    assert.match(
        scannerDialog,
        /const resumeSession = \(\) => \{[\s\S]*?session\.resume\(\)/,
    );
    assert.match(scannerDialog, /sessionRef\.current\?\.status !== 'running'/);
    assert.match(
        scannerDialog,
        /sessionRef\.current\?\.status === 'running'[\s\S]*?decoderRef\.current/,
    );
    assert.match(scannerDialog, /sessionPaused \? 'ادامه اسکن' : 'توقف موقت'/);
    assert.match(
        scannerDialog,
        /const startCamera = async[\s\S]*?sessionRef\.current\?\.status !== 'running'[\s\S]*?برای راه‌اندازی دوربین ابتدا نشست اسکن را ادامه دهید/,
    );
    assert.match(scannerDialog, /اسکن موقتاً متوقف است/);
});

void test('purchase receipt preserves GS1 lot and serial metadata as immutable movement genealogy', () => {
    assert.match(scannerApply, /receiptTraceabilityFromScan/);
    assert.match(scannerApply, /traceabilityScan !== null/);
    assert.match(scannerApply, /writeReceiptDraft\(\s*traceabilityKey/);
    assert.match(
        scannerApply,
        /writeReceiptDraft\(\s*traceabilityKindKey,\s*nextTraceabilityKind,?\s*\)/,
    );
    assert.match(
        operationsPage,
        /\.\.\.\(traceability\.length >\s*0\s*\?\s*\{\s*traceability,\s*\}\s*:\s*\{\}\)/,
    );
    assert.match(
        operationsService,
        /app\(InventoryTraceabilityService::class\)->attachPurchaseReceipt/,
    );
    assert.match(inventoryTraceabilityService, /SUPPORTED_TRACEABILITY_AIS/);
    assert.match(inventoryTraceabilityService, /assertProductOwnsGtin/);
    assert.match(
        inventoryTraceabilityService,
        /Decimal::compare\(\$totalQuantity, \(string\) \$movement->quantity\) !== 0/,
    );
    assert.match(
        inventoryTraceabilityService,
        /\$allocation\['kind'\] === 'serial'/,
    );
    assert.match(
        inventoryTraceabilityMigration,
        /ops_movement_trace_movement_fk/,
    );
    assert.match(inventoryTraceabilityMigration, /ops_movement_trace_unit_fk/);
    assert.match(inventoryTraceabilityMigration, /CREATE TRIGGER/);
    assert.match(operationsService, /\$traceabilityByMovement/);
    assert.match(
        operationsPage,
        /key: 'traceability'[\s\S]*?label: 'بچ \/ سریال و تاریخ GS1'/,
    );
});

void test('warehouse transfers carry FEFO lot and serial allocations while unsupported outflows stay blocked', () => {
    assert.match(
        inventoryTraceabilityService,
        /public function mirrorWarehouseTransfer/,
    );
    assert.match(
        inventoryTraceabilityService,
        /BarcodeValue::gs1DateSortKey\(\$encoded, \$currentYear\)/,
    );
    assert.match(
        inventoryTraceabilityService,
        /\['expiry_ai', 'best_before_ai', 'sell_by_ai'\]/,
    );
    assert.match(
        inventoryTraceabilityService,
        /operations_inventory_movement_traceability/,
    );
    assert.match(inventoryTraceabilityService, /BarcodeValue::gs1DateSortKey/);
    assert.match(
        operationsService,
        /app\(InventoryTraceabilityService::class\)->mirrorWarehouseTransfer/,
    );
    assert.match(
        operationsService,
        /! in_array\(\$type, \['transfer_out', 'branch_transfer_out', 'branch_transfer_out_transit'\], true\)/,
    );
    assert.match(
        inventoryTraceabilityService,
        /public function mirrorBranchTransfer/,
    );
    assert.match(
        inventoryTraceabilityService,
        /'branch_transfer_out', 'branch_transfer_in_transit'/,
    );
    assert.match(
        inventoryTraceabilityService,
        /'branch_transfer_out_transit', 'branch_transfer_received'/,
    );
    assert.match(operationsService, /->mirrorBranchTransfer\([\s\S]*?'ship'/);
    assert.match(
        operationsService,
        /->mirrorBranchTransfer\([\s\S]*?'receive'/,
    );
    assert.match(operationsService, /این انبار سابقه بچ\/سریال دارد/);
    assert.match(operationsService, /\$traceabilityBalancesQuery/);
    assert.match(
        operationsService,
        /whereIn\('movements\.warehouse_id', \$visibleWarehouseIds\)/,
    );
    assert.match(
        inventoryTraceabilityService,
        /public function hasTraceabilityHistory/,
    );
    assert.match(
        inventoryTraceabilityService,
        /\$this->hasTraceabilityHistory\(/,
    );
    assert.match(
        inventoryTraceabilityService,
        /public function restoreManufacturingOutputReversal/,
    );
    assert.match(operationsService, /restoreManufacturingOutputReversal\(/);
    assert.match(
        operationsPage,
        /traceabilityBalances = rows\(records\.traceabilityBalances\)/,
    );
    assert.match(operationsPage, /موجودی ردیابی‌شده به تفکیک بچ و سریال/);
});

void test('stocktake scans reconcile each GS1 lot and serial through immutable movement adjustments', () => {
    assert.match(
        scannerApply,
        /scannerTarget === 'receipt' \|\| scannerTarget === 'stocktake'/,
    );
    assert.match(
        scannerApply,
        /const traceabilityScan =\s*receiptTraceabilityFromScan\(scannedItem\)/,
    );
    assert.match(
        scannerApply,
        /traceability_summary:\s*(?:\[|traceabilityLabel)[\s\S]{0,180}traceabilityLabel \+ expiryLabel/,
    );
    assert.match(
        operationsPage,
        /\.\.\.\(line\.traceability\s*\?\s*\{\s*traceability:\s*line\.traceability/,
    );
    assert.match(operationsService, /prepareStocktakeCounts\(/);
    assert.match(operationsService, /recordStocktakeSnapshot\(/);
    assert.match(
        inventoryTraceabilityService,
        /\$this->hasTraceabilityHistory\(/,
    );
    assert.match(operationsService, /\$unitId !== null/);
    assert.match(
        inventoryTraceabilityService,
        /public function prepareStocktakeCounts/,
    );
    assert.match(
        inventoryTraceabilityService,
        /public function recordStocktakeSnapshot/,
    );
    assert.match(
        inventoryTraceabilityService,
        /این شماره سریال در انبار دیگری موجود است/,
    );
    assert.match(
        stocktakeTraceabilityMigration,
        /ops_stocktake_traceability_validate_insert/,
    );
    assert.match(
        stocktakeTraceabilityMigration,
        /ops_stocktake_traceability_immutable_update/,
    );
    assert.match(stocktakeTraceabilityMigration, /adjustment_movement_id/);
});

void test('sales and inventory consumption allocate lots by FEFO and sale returns restore the original identities', () => {
    assert.match(
        inventoryTraceabilityService,
        /public function allocateOutboundMovementByFefo/,
    );
    assert.match(
        inventoryTraceabilityService,
        /\['expiry_ai', 'best_before_ai', 'sell_by_ai'\]/,
    );
    assert.match(
        operationsService,
        /->allocateOutboundMovementByFefo\([\s\S]*?'sale'/,
    );
    assert.match(
        operationsService,
        /->allocateOutboundMovementByFefo\([\s\S]*?'purchase_return'/,
    );
    assert.match(
        operationsService,
        /->allocateOutboundMovementByFefo\([\s\S]*?'manufacturing_consumption'/,
    );
    assert.match(
        operationsService,
        /->allocateOutboundMovementByFefo\([\s\S]*?'restaurant_consumption'/,
    );
    assert.match(
        inventoryTraceabilityService,
        /public function restoreSaleReturnMovement/,
    );
    assert.match(operationsService, /->restoreSaleReturnMovement\(/);
    assert.match(
        inventoryTraceabilityService,
        /مقدار مرجوعی از شناسه‌های ردیابی باقی‌مانده در فروش اصلی بیشتر است/,
    );
    assert.match(
        inventoryTraceabilityService,
        /public function mirrorReversalAllocations/,
    );
    assert.match(operationsService, /->mirrorReversalAllocations\(/);
});

void test('manufacturing output scans persist finished-good lot and serial metadata inside the WIP receipt transaction', () => {
    const manufacturingOrderPage = readFileSync(
        new URL(
            '../../../resources/js/pages/workspaces/manufacturing/order.tsx',
            import.meta.url,
        ),
        'utf8',
    );
    const manufacturingController = readFileSync(
        new URL(
            '../../../app/Http/Controllers/Manufacturing/ManufacturingController.php',
            import.meta.url,
        ),
        'utf8',
    );
    const serviceStart = manufacturingService.indexOf(
        'public function recordOutput(',
    );
    const serviceEnd = manufacturingService.indexOf(
        'public function updateOperationStatus(',
        serviceStart,
    );
    const outputService = manufacturingService.slice(serviceStart, serviceEnd);

    assert.match(manufacturingOrderPage, /applyScannedOutputTraceability/);
    assert.match(manufacturingOrderPage, /setScannerMode\('output'\)/);
    assert.match(manufacturingOrderPage, /اسکن بچ و سریال محصول نهایی/);
    assert.match(
        manufacturingOrderPage,
        /onApply=\{\s*scannerMode === 'output'\s*\?\s*applyScannedOutputTraceability\s*:\s*applyScannedMaterials\s*\}/,
    );
    assert.match(
        manufacturingOrderPage,
        /resolveEndpoint=\{\s*orderUrl\s*\+\s*\(\s*scannerMode === 'output'\s*\?\s*'\/output-scanner\/resolve'\s*:\s*'\/scanner\/resolve'\s*\)\s*\}/,
    );
    assert.match(
        manufacturingOrderPage,
        /outputForm\.setData\('traceability', combined\)/,
    );
    assert.match(
        manufacturingService,
        /public function resolveOrderOutputScan/,
    );
    assert.match(
        manufacturingService,
        /resolveOrderScan\(\$workspaceId, \$orderId, \$actor, \$rawValue, \$format, true\)/,
    );
    assert.match(manufacturingService, /if \(\$outputOnly\)/);
    assert.match(manufacturingController, /resolveOutputScan/);
    assert.match(
        manufacturingRoutes,
        /Route::post\('\/orders\/\{order\}\/output-scanner\/resolve'[\s\S]*?->middleware\('throttle:120,1'\)/,
    );
    assert.match(manufacturingOrderPage, /kinds\.size !== 1/);
    assert.match(manufacturingController, /traceability\.\*\.raw_value/);
    assert.match(manufacturingController, /traceability\.\*\.quantity/);
    assert.match(
        outputService,
        /\$traceability = \$data\['traceability'\] \?\? \[\]/,
    );
    assert.match(
        outputService,
        /\[\$orderId, \$quantity, \$scrap, \$traceability\]/,
    );
    assert.match(outputService, /\$traceability,/);
    assert.match(operationsService, /attachManufacturingOutput\(/);
    assert.match(
        inventoryTraceabilityService,
        /public function attachManufacturingOutput/,
    );
    assert.match(
        inventoryTraceabilityService,
        /'manufacturing_output',[\s\S]*?'manufacturing_order'/,
    );
    assert.match(inventoryTraceabilityService, /assertProductOwnsGtin/);
});

void test('legacy stocktake can initialize lot genealogy without changing physical quantity or valuation', () => {
    assert.match(
        inventoryTraceabilityService,
        /public function attachStocktakeOpeningMovement/,
    );
    assert.match(inventoryTraceabilityService, /legacyBaselineInitialization/);
    assert.match(
        inventoryTraceabilityService,
        /مقدار شمارش‌شده باید دقیقاً با موجودی فیزیکی قبل از آغاز ردیابی برابر باشد/,
    );
    assert.match(
        operationsService,
        /\$traceabilityPlan\['baseline_initialization'\]/,
    );
    assert.match(operationsService, /stocktake_traceability_opening/);
    assert.match(operationsService, /stocktake_traceability_offset/);
    assert.match(operationsService, /allowTraceabilityInflow: true/);
    assert.match(operationsService, /allowTraceabilityReconciliation: true/);
    assert.match(
        operationsService,
        /'traceability_initialized_count' => \$traceabilityInitializedCount/,
    );
    assert.match(
        stocktakeTraceabilityMigration,
        /NEW\.adjustment_movement_id IS NULL/,
    );
});

void test('stocktake scans cannot mix ordinary counts with lot or serial traceability', () => {
    assert.match(
        operationsPage,
        /پیش از شروع شمارش با اسکنر، انبار موجودی‌گیری را انتخاب کنید/,
    );
    assert.match(
        operationsPage,
        /incomingKinds = new Map<\s*number,\s*Set<'plain' \| 'lot' \| 'serial'>\s*>\(\)/,
    );
    assert.match(operationsPage, /traceabilityConflict/);
    assert.match(
        operationsPage,
        /currentTraceableBalance = traceabilityBalances\.some/,
    );
    assert.match(operationsPage, /hasUnmatchedManualCount/);
    assert.match(
        operationsPage,
        /traceability_kind:\s*metadata\['21'\]\s*\?\s*'serial'\s*:\s*'lot'/,
    );
    assert.match(
        operationsPage,
        /شمارش عادی و بچ\/سریال یا نوع‌های متفاوت ردیابی را برای یک کالا ترکیب نکنید/,
    );
});

void test('lot and serial tracking mode stays consistent for a product across all warehouses', () => {
    assert.match(
        inventoryTraceabilityService,
        /private function traceabilityHistoryKinds/,
    );
    assert.match(
        inventoryTraceabilityService,
        /count\(\$historyKinds \+ \$seenKinds\) > 1/,
    );
    assert.match(
        inventoryTraceabilityService,
        /count\(\$historyKinds \+ \$currentKinds \+ \$countedKinds\) > 1/,
    );
    assert.match(
        inventoryTraceabilityService,
        /نوع ردیابی این کالا در تاریخچه لات\/سریال مشخص شده است/,
    );
});

void test('FEFO outbound allocation never consumes expired or past-sell-by lots', () => {
    assert.match(
        inventoryTraceabilityService,
        /\$dateFields = \['expiry_ai'\]/,
    );
    assert.match(
        inventoryTraceabilityService,
        /if \(\$expectedType === 'sale'\)/,
    );
    assert.match(
        inventoryTraceabilityService,
        /\$dateFields\[\] = 'sell_by_ai'/,
    );
    assert.match(inventoryTraceabilityService, /if \(\$dateKey < \$today\)/);
    assert.match(
        inventoryTraceabilityService,
        /موجودی قابل فروش فقط شامل بچ‌های منقضی یا گذشته از تاریخ Sell-By است/,
    );
});
