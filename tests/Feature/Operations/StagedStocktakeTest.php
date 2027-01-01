<?php

namespace Tests\Feature\Operations;

use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Operations\SharedOperationsService;
use App\Support\Operations\Decimal;
use App\Services\Tenancy\ProvisionPersonalTenant;
use App\Services\Workspaces\CreateBusinessWorkspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StagedStocktakeTest extends TestCase
{
    use RefreshDatabase;

    private function business(string $name = 'موجودی‌برداری مرحله‌ای'): array
    {
        $owner = User::factory()->create();
        $tenant = app(ProvisionPersonalTenant::class)->execute($owner);
        $growth = Plan::query()->where('code', 'growth')->firstOrFail();
        $tenant->subscription()->firstOrFail()->update(['plan_id' => $growth->id]);
        $workspace = app(CreateBusinessWorkspace::class)->execute(
            $owner,
            ['name' => $name],
            ['name' => $name.' سازمان', 'business_type' => 'retail'],
        );
        app(CurrentTenant::class)->set($tenant);

        return [$owner, $tenant, $workspace];
    }

    private function gtin13For(string $seed): string
    {
        $body = sprintf('%012d', hexdec(substr(hash('sha256', $seed), 0, 10)) % 1_000_000_000_000);
        $sum = 0;
        $weight = 3;

        for ($index = 11; $index >= 0; $index--) {
            $sum += ((int) $body[$index]) * $weight;
            $weight = $weight === 3 ? 1 : 3;
        }

        return $body.(string) ((10 - ($sum % 10)) % 10);
    }

    private function product(User $owner, Workspace $workspace, string $sku, ?string $barcode = null, string $trackingMode = 'none', bool $requiresExpiryDate = false): int
    {
        if ($trackingMode !== 'none' && $barcode === null) {
            $barcode = $this->gtin13For($sku);
        }

        return app(SharedOperationsService::class)->storeProduct($workspace->getKey(), $owner, [
            'idempotency_key' => 'staged-stocktake-product-'.$sku,
            'sku' => $sku,
            'barcode' => $barcode,
            'name' => 'کالای '.$sku,
            'type' => 'product',
            'unit' => 'عدد',
            'track_inventory' => true,
            'tracking_mode' => $trackingMode,
            'requires_expiry_date' => $requiresExpiryDate,
        ]);
    }

    private function warehouse(User $owner, Workspace $workspace, string $code): int
    {
        return app(SharedOperationsService::class)->storeWarehouse($workspace->getKey(), $owner, [
            'code' => $code,
            'name' => 'انبار '.$code,
        ]);
    }

    private function traceabilityScan(
        int $productId,
        string $kind,
        string $identifier,
        string $quantity,
        ?string $expiresOn = null,
    ): array {
        $barcode = (string) DB::table('operations_products')->where('id', $productId)->value('barcode');
        $gtin = strlen($barcode) === 13 ? '0'.$barcode : $barcode;
        $this->assertSame(14, strlen($gtin));
        $this->assertTrue(\App\Services\Operations\BarcodeValue::hasValidMod10CheckDigit($gtin));

        $rawValue = '(01)'.$gtin;
        if ($kind === 'lot') {
            $rawValue .= '(10)'.$identifier;
            if ($expiresOn !== null) {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $expiresOn);
                $this->assertNotFalse($date);
                $rawValue .= '(17)'.$date->format('ymd');
            }
        } else {
            $this->assertSame('serial', $kind);
            $rawValue .= '(21)'.$identifier;
        }

        return ['raw_value' => $rawValue, 'quantity' => $quantity];
    }

    private function receiveOpeningStock(
        SharedOperationsService $service,
        Workspace $workspace,
        User $owner,
        int $productId,
        int $warehouseId,
        string $quantity = '5.0000',
        array $traceability = [],
    ): void {
        $service->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => $quantity,
            'idempotency_key' => 'staged-stocktake-opening-'.$productId,
        ]);

        if ($traceability === []) {
            return;
        }

        $scans = [];
        if (isset($traceability['lot_number'])) {
            $scans[] = $this->traceabilityScan(
                $productId,
                'lot',
                (string) $traceability['lot_number'],
                $quantity,
                isset($traceability['expires_on']) ? (string) $traceability['expires_on'] : null,
            );
        } else {
            foreach (($traceability['serial_numbers'] ?? []) as $serial) {
                $scans[] = $this->traceabilityScan($productId, 'serial', (string) $serial, '1.0000');
            }
        }

        $service->recordStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'ثبت مبنای ردیابی برای آزمون موجودی‌گیری مرحله‌ای',
            'idempotency_key' => 'staged-stocktake-opening-baseline-'.$productId,
            'items' => [[
                'product_id' => $productId,
                'counted_quantity' => $quantity,
                'traceability' => $scans,
                'note' => 'ثبت مبنای شناسه‌های فیزیکی',
            ]],
        ]);
    }

    /**
     * @param  list<list<string|int>>  $rows
     */
    private function csvFile(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'lenya-stocktake-');
        $this->assertIsString($path);
        $stream = fopen($path, 'wb');
        $this->assertNotFalse($stream);

        foreach ($rows as $row) {
            fputcsv($stream, $row, ',', '"', '');
        }

        fclose($stream);

        return $path;
    }

    public function test_staged_stocktake_can_scope_to_non_zero_stock_and_persist_its_policy(): void
    {
        [$owner, $tenant, $workspace] = $this->business('دامنه انتخابی موجودی‌برداری');
        $service = app(SharedOperationsService::class);
        $stockedProduct = $this->product($owner, $workspace, 'STAGED-SCOPE-001');
        $zeroProduct = $this->product($owner, $workspace, 'STAGED-SCOPE-002');
        $warehouseId = $this->warehouse($owner, $workspace, 'STAGED-SCOPE-WH');
        $this->receiveOpeningStock($service, $workspace, $owner, $stockedProduct, $warehouseId, '4.0000');

        $sessionId = $service->createStagedStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'شمارش کالاهای دارای مانده',
            'rounds_required' => 1,
            'count_basis' => 'non_zero_stock',
            'variance_threshold_percentage' => '5.00',
            'idempotency_key' => 'staged-session-nonzero-0001',
        ]);

        $this->assertDatabaseHas('operations_stocktake_sessions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $sessionId,
            'count_basis' => 'non_zero_stock',
            'variance_threshold_percentage' => '5.00',
            'item_count' => 1,
        ]);
        $this->assertDatabaseHas('operations_stocktake_session_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'session_id' => $sessionId,
            'product_id' => $stockedProduct,
        ]);
        $this->assertDatabaseMissing('operations_stocktake_session_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'session_id' => $sessionId,
            'product_id' => $zeroProduct,
        ]);
    }

    public function test_stocktake_variance_above_the_configured_threshold_requires_documented_manager_justification(): void
    {
        [$owner, $tenant, $workspace] = $this->business('توجیه اختلاف موجودی');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'STAGED-VARIANCE-001');
        $warehouseId = $this->warehouse($owner, $workspace, 'STAGED-VARIANCE-WH');
        $this->receiveOpeningStock($service, $workspace, $owner, $productId, $warehouseId, '100.0000');

        $sessionId = $service->createStagedStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'بررسی اختلاف بالاتر از آستانه',
            'rounds_required' => 1,
            'variance_threshold_percentage' => '10.00',
            'idempotency_key' => 'staged-session-variance-0001',
        ]);
        $itemId = (int) DB::table('operations_stocktake_session_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->value('id');

        $service->recordStagedStocktakeCount($workspace->getKey(), $sessionId, $itemId, $owner, [
            'counted_quantity' => '80.0000',
            'idempotency_key' => 'staged-variance-count-0001',
        ]);
        $session = DB::table('operations_stocktake_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $sessionId)
            ->first();
        $service->completeStagedStocktakeRound($workspace->getKey(), $sessionId, $owner, (int) $session->revision);

        $data = [
            'revision' => 1,
            'final_quantity' => '80.0000',
            'final_note' => 'اختلاف بررسی شد',
            'idempotency_key' => 'staged-variance-approval-short-001',
        ];
        try {
            $service->approveStagedStocktakeItem($workspace->getKey(), $sessionId, $itemId, $owner, $data);
            $this->fail('A variance above the configured threshold requires a documented reason.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('final_note', $exception->errors());
        }

        $service->approveStagedStocktakeItem($workspace->getKey(), $sessionId, $itemId, $owner, [
            ...$data,
            'final_note' => 'اختلاف با برگه شمارش فیزیکی و رسید اصلاحی بررسی و مستند شد.',
            'idempotency_key' => 'staged-variance-approval-documented-001',
        ]);

        $event = DB::table('operations_stocktake_session_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->where('event_type', 'item_approved')
            ->first();
        $payload = json_decode((string) $event->payload, true) ?: [];

        $this->assertSame('20.0000', $payload['variance_difference']);
        $this->assertSame('20.0000', $payload['variance_percentage']);
        $this->assertTrue($payload['variance_exceeded']);
        $this->assertSame('10.00', $payload['variance_threshold_percentage']);
    }

    public function test_staged_stocktake_keeps_stock_unchanged_until_all_rounds_and_approvals_complete(): void
    {
        [$owner, $tenant, $workspace] = $this->business('شمارش کور دومرحله‌ای');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'STAGED-001');
        $warehouseId = $this->warehouse($owner, $workspace, 'STAGED-WH-01');
        $this->receiveOpeningStock($service, $workspace, $owner, $productId, $warehouseId);

        $sessionId = $service->createStagedStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'موجودی‌برداری پایان ماه',
            'rounds_required' => 2,
            'idempotency_key' => 'staged-session-create-0001',
        ]);

        $item = DB::table('operations_stocktake_session_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->first();
        $this->assertNotNull($item);
        $this->assertSame('5.0000', (string) $item->system_quantity_snapshot);

        $service->recordStagedStocktakeCount($workspace->getKey(), $sessionId, (int) $item->id, $owner, [
            'counted_quantity' => '7.0000',
            'note' => 'شمارش دور اول',
            'idempotency_key' => 'staged-count-item-1-round-1',
        ]);

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '5.0000',
        ]);

        // Blind-count projection hides both the system balance and round-one value.
        $blind = $service->stagedStocktakeShowData($workspace->getKey(), $sessionId, $owner);
        $blindItem = $blind['items']->items()[0];
        $this->assertNull($blindItem['systemQuantity']);
        $this->assertSame([], $blindItem['roundCounts']);

        $session = DB::table('operations_stocktake_sessions')->where('id', $sessionId)->first();
        $this->assertSame(2, (int) $session->revision);
        $service->completeStagedStocktakeRound($workspace->getKey(), $sessionId, $owner, (int) $session->revision);

        // A retry after round advancement is still a retry of round one, not a new round-two count.
        $service->recordStagedStocktakeCount($workspace->getKey(), $sessionId, (int) $item->id, $owner, [
            'counted_quantity' => '7',
            'note' => 'شمارش دور اول',
            'idempotency_key' => 'staged-count-item-1-round-1',
        ]);
        $this->assertDatabaseCount('operations_stocktake_session_counts', 1);

        $service->recordStagedStocktakeCount($workspace->getKey(), $sessionId, (int) $item->id, $owner, [
            'counted_quantity' => '8.0000',
            'note' => 'شمارش دور دوم',
            'idempotency_key' => 'staged-count-item-1-round-2',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '5.0000',
        ]);

        $session = DB::table('operations_stocktake_sessions')->where('id', $sessionId)->first();
        $this->assertSame('counting', $session->status);
        $this->assertSame(2, (int) $session->active_round);
        $service->completeStagedStocktakeRound($workspace->getKey(), $sessionId, $owner, (int) $session->revision);

        $review = $service->stagedStocktakeShowData($workspace->getKey(), $sessionId, $owner);
        $reviewItem = $review['items']->items()[0];
        $this->assertSame('5.0000', $reviewItem['systemQuantity']);
        $this->assertCount(2, $reviewItem['roundCounts']);
        $this->assertSame(0, Decimal::compare('7.0000', $reviewItem['roundCounts'][0]['quantity']));
        $this->assertSame(0, Decimal::compare('8.0000', $reviewItem['roundCounts'][1]['quantity']));
        $this->assertSame('review', $review['session']['status']);

        $service->approveStagedStocktakeItem($workspace->getKey(), $sessionId, (int) $item->id, $owner, [
            'revision' => 1,
            'final_quantity' => '7.5000',
            'final_note' => 'میانگین دو شمارش با بازبینی مدیر تأیید شد',
            'idempotency_key' => 'staged-stocktake-approval-0001',
        ]);

        // Approval is evidence only; no movement is posted until whole-session completion.
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '5.0000',
        ]);
        $this->assertSame(1, (int) DB::table('operations_stocktake_sessions')->where('id', $sessionId)->value('approved_count'));

        $service->completeStagedStocktake($workspace->getKey(), $sessionId, $owner);

        $this->assertDatabaseHas('operations_stocktake_sessions', [
            'id' => $sessionId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'status' => 'completed',
            'item_count' => 1,
            'approved_count' => 1,
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '7.5000',
        ]);
        $this->assertDatabaseCount('operations_stocktake_session_counts', 2);
        $this->assertDatabaseHas('operations_inventory_movements', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'type' => 'stocktake_adjustment',
            'quantity' => '2.5000',
        ]);
    }

    public function test_staged_stocktake_imports_all_pending_counts_atomically_and_replays_the_same_file(): void
    {
        [$owner, $tenant, $workspace] = $this->business('ورود فایل شمارش کور');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'STAGED-IMPORT-001');
        $warehouseId = $this->warehouse($owner, $workspace, 'STAGED-IMPORT-WH');
        $this->receiveOpeningStock($service, $workspace, $owner, $productId, $warehouseId, '5.0000');

        $sessionId = $service->createStagedStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'ورود گروهی دور اول',
            'rounds_required' => 2,
            'idempotency_key' => 'staged-session-import-0001',
        ]);
        $item = DB::table('operations_stocktake_session_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->first();

        $template = $service->stagedStocktakeTemplateData($workspace->getKey(), $sessionId, $owner);
        $this->assertSame(1, count($template['items']));
        $this->assertArrayNotHasKey('systemQuantity', $template['items'][0]);

        $path = $this->csvFile([
            ['product_id', 'round_number', 'sku', 'product_name', 'unit_name', 'unit_symbol', 'counted_quantity', 'note'],
            [$productId, 1, $item->sku_snapshot, $item->product_name_snapshot, $item->unit_name_snapshot, $item->unit_symbol_snapshot, '6.2500', 'شمارش واردشده'],
        ]);

        try {
            $count = $service->importStagedStocktakeCounts(
                $workspace->getKey(),
                $sessionId,
                $owner,
                $path,
                'csv',
                'staged-import-file-0001',
            );
            $this->assertSame(1, $count);

            // Import records evidence only; it does not post stock movements.
            $this->assertDatabaseHas('operations_stock_balances', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'quantity' => '5.0000',
            ]);
            $this->assertDatabaseHas('operations_stocktake_session_counts', [
                'tenant_id' => $tenant->getKey(),
                'workspace_id' => $workspace->getKey(),
                'session_id' => $sessionId,
                'session_item_id' => $item->id,
                'round_number' => 1,
                'counted_quantity' => '6.2500',
            ]);

            $this->assertSame(1, $service->importStagedStocktakeCounts(
                $workspace->getKey(),
                $sessionId,
                $owner,
                $path,
                'csv',
                'staged-import-file-0001',
            ));
            $this->assertDatabaseCount('operations_stocktake_session_counts', 1);
            $this->assertDatabaseHas('operations_stocktake_session_events', [
                'session_id' => $sessionId,
                'event_type' => 'counts_imported',
            ]);
        } finally {
            @unlink($path);
        }
    }

    public function test_staged_stocktake_preview_validates_the_file_without_mutating_counts_or_events(): void
    {
        [$owner, $tenant, $workspace] = $this->business('پیش‌نمایش بدون ثبت موجودی‌برداری');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'STAGED-PREVIEW-001');
        $warehouseId = $this->warehouse($owner, $workspace, 'STAGED-PREVIEW-WH');
        $this->receiveOpeningStock($service, $workspace, $owner, $productId, $warehouseId, '5.0000');

        $sessionId = $service->createStagedStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'اعتبارسنجی بدون ثبت شمارش',
            'rounds_required' => 1,
            'idempotency_key' => 'staged-session-preview-0001',
        ]);
        $item = DB::table('operations_stocktake_session_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->first();
        $revisionBefore = (int) DB::table('operations_stocktake_sessions')
            ->where('id', $sessionId)
            ->value('revision');
        $eventCountBefore = DB::table('operations_stocktake_session_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->count();

        $path = $this->csvFile([
            ['product_id', 'round_number', 'sku', 'product_name', 'unit_name', 'unit_symbol', 'counted_quantity', 'note'],
            [$productId, 1, $item->sku_snapshot, $item->product_name_snapshot, $item->unit_name_snapshot, $item->unit_symbol_snapshot, '6.2500', 'پیش‌نمایش'],
        ]);

        try {
            $preview = $service->importStagedStocktakeCounts(
                $workspace->getKey(),
                $sessionId,
                $owner,
                $path,
                'csv',
                'staged-preview-file-0001',
                true,
            );

            $this->assertIsArray($preview);
            $this->assertSame(1, $preview['count']);
            $this->assertSame(1, $preview['roundNumber']);
            $this->assertFalse($preview['alreadyImported']);
            $this->assertSame('6.2500', $preview['items'][0]['stockQuantity']);
            $this->assertArrayNotHasKey('systemQuantity', $preview['items'][0]);
            $this->assertDatabaseCount('operations_stocktake_session_counts', 0);
            $this->assertSame($revisionBefore, (int) DB::table('operations_stocktake_sessions')
                ->where('id', $sessionId)
                ->value('revision'));
            $this->assertSame($eventCountBefore, DB::table('operations_stocktake_session_events')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('session_id', $sessionId)
                ->count());

            $this->assertSame(1, $service->importStagedStocktakeCounts(
                $workspace->getKey(),
                $sessionId,
                $owner,
                $path,
                'csv',
                'staged-preview-file-0001',
            ));
            $this->assertDatabaseCount('operations_stocktake_session_counts', 1);
        } finally {
            @unlink($path);
        }
    }

    public function test_staged_stocktake_rejects_incomplete_or_reused_csv_rows_without_partial_counts(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اعتبارسنجی فایل شمارش');
        $service = app(SharedOperationsService::class);
        $firstProduct = $this->product($owner, $workspace, 'STAGED-IMPORT-A');
        $secondProduct = $this->product($owner, $workspace, 'STAGED-IMPORT-B');
        $warehouseId = $this->warehouse($owner, $workspace, 'STAGED-IMPORT-GUARD-WH');

        $sessionId = $service->createStagedStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'فایل ناقص نباید ثبت شود',
            'rounds_required' => 1,
            'idempotency_key' => 'staged-session-import-guard',
        ]);
        $items = DB::table('operations_stocktake_session_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->orderBy('product_id')
            ->get()
            ->keyBy('product_id');

        $path = $this->csvFile([
            ['product_id', 'round_number', 'sku', 'product_name', 'unit_name', 'unit_symbol', 'counted_quantity', 'note'],
            [$firstProduct, 1, $items[$firstProduct]->sku_snapshot, $items[$firstProduct]->product_name_snapshot, $items[$firstProduct]->unit_name_snapshot, $items[$firstProduct]->unit_symbol_snapshot, '1.0000', 'ردیف اول'],
        ]);

        try {
            try {
                $service->importStagedStocktakeCounts(
                    $workspace->getKey(),
                    $sessionId,
                    $owner,
                    $path,
                    'csv',
                    'staged-import-incomplete-0001',
                );
                $this->fail('A partial file must not create partial count rows.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('file', $exception->errors());
            }

            $this->assertDatabaseCount('operations_stocktake_session_counts', 0);
            $this->assertDatabaseHas('operations_stocktake_sessions', [
                'id' => $sessionId,
                'status' => 'counting',
                'active_round' => 1,
            ]);
        } finally {
            @unlink($path);
        }
    }

    public function test_staged_stocktake_rejects_a_changed_balance_snapshot_without_partial_adjustment(): void
    {
        [$owner, $tenant, $workspace] = $this->business('کنترل تغییر موجودی طی شمارش');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'STAGED-DRIFT-001');
        $warehouseId = $this->warehouse($owner, $workspace, 'STAGED-DRIFT-WH');
        $this->receiveOpeningStock($service, $workspace, $owner, $productId, $warehouseId);

        $sessionId = $service->createStagedStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'کنترل تغییر مانده',
            'rounds_required' => 1,
            'idempotency_key' => 'staged-session-drift-0001',
        ]);
        $item = DB::table('operations_stocktake_session_items')->where('session_id', $sessionId)->first();

        // Simulate a legitimate inventory change and reversal after snapshot.
        // On-hand returns to the same value, but immutable movement history advances.
        $service->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'out',
            'quantity' => '1.0000',
            'idempotency_key' => 'staged-drift-temporary-out',
        ]);
        $service->adjustInventory($workspace->getKey(), $owner, [
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'direction' => 'in',
            'quantity' => '1.0000',
            'idempotency_key' => 'staged-drift-restore-in',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '5.0000',
        ]);

        $service->recordStagedStocktakeCount($workspace->getKey(), $sessionId, (int) $item->id, $owner, [
            'counted_quantity' => '5.0000',
            'idempotency_key' => 'staged-count-drift-0001',
        ]);
        $session = DB::table('operations_stocktake_sessions')->where('id', $sessionId)->first();
        $service->completeStagedStocktakeRound($workspace->getKey(), $sessionId, $owner, (int) $session->revision);
        $service->approveStagedStocktakeItem($workspace->getKey(), $sessionId, (int) $item->id, $owner, [
            'revision' => 1,
            'final_quantity' => '5.0000',
            'final_note' => 'مانده فیزیکی بدون اختلاف تأیید شد',
            'idempotency_key' => 'staged-approval-drift-0001',
        ]);

        try {
            $service->completeStagedStocktake($workspace->getKey(), $sessionId, $owner);
            $this->fail('A balance changed since the snapshot must block finalization, even when its quantity is unchanged.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('session', $exception->errors());
        }

        $this->assertDatabaseHas('operations_stocktake_sessions', [
            'id' => $sessionId,
            'status' => 'review',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'quantity' => '5.0000',
        ]);
        $this->assertDatabaseCount('operations_inventory_movements', 3);
    }

    public function test_staged_stocktake_does_not_advance_a_round_until_every_item_has_a_count(): void
    {
        [$owner, $tenant, $workspace] = $this->business('کامل‌بودن دور موجودی‌برداری');
        $service = app(SharedOperationsService::class);
        $firstProduct = $this->product($owner, $workspace, 'STAGED-ROUND-A');
        $secondProduct = $this->product($owner, $workspace, 'STAGED-ROUND-B');
        $warehouseId = $this->warehouse($owner, $workspace, 'STAGED-ROUND-WH');

        $sessionId = $service->createStagedStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'کنترل کامل بودن شمارش',
            'rounds_required' => 2,
            'idempotency_key' => 'staged-session-round-guard',
        ]);
        $items = DB::table('operations_stocktake_session_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->orderBy('product_id')
            ->get();

        $service->recordStagedStocktakeCount($workspace->getKey(), $sessionId, (int) $items[0]->id, $owner, [
            'counted_quantity' => '1.0000',
            'idempotency_key' => 'staged-round-one-a',
        ]);
        $session = DB::table('operations_stocktake_sessions')->where('id', $sessionId)->first();

        try {
            $service->completeStagedStocktakeRound($workspace->getKey(), $sessionId, $owner, (int) $session->revision);
            $this->fail('A round cannot close while an item remains uncounted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('round', $exception->errors());
        }

        $this->assertDatabaseHas('operations_stocktake_sessions', [
            'id' => $sessionId,
            'status' => 'counting',
            'active_round' => 1,
        ]);
        $this->assertSame(1, (int) DB::table('operations_stocktake_session_counts')
            ->where('session_id', $sessionId)
            ->where('round_number', 1)
            ->count());

        $service->recordStagedStocktakeCount($workspace->getKey(), $sessionId, (int) $items[1]->id, $owner, [
            'counted_quantity' => '2.0000',
            'idempotency_key' => 'staged-round-one-b',
        ]);
        $session = DB::table('operations_stocktake_sessions')->where('id', $sessionId)->first();
        $service->completeStagedStocktakeRound($workspace->getKey(), $sessionId, $owner, (int) $session->revision);

        $this->assertDatabaseHas('operations_stocktake_sessions', [
            'id' => $sessionId,
            'status' => 'counting',
            'active_round' => 2,
        ]);
    }

    public function test_staged_stocktake_rolls_back_every_delta_when_one_item_hits_reserved_stock(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اتمی بودن نهایی‌سازی موجودی');
        $service = app(SharedOperationsService::class);
        $firstProduct = $this->product($owner, $workspace, 'STAGED-ATOMIC-A');
        $secondProduct = $this->product($owner, $workspace, 'STAGED-ATOMIC-B');
        $warehouseId = $this->warehouse($owner, $workspace, 'STAGED-ATOMIC-WH');
        $this->receiveOpeningStock($service, $workspace, $owner, $firstProduct, $warehouseId, '3.0000');
        $this->receiveOpeningStock($service, $workspace, $owner, $secondProduct, $warehouseId, '3.0000');

        $sessionId = $service->createStagedStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'آزمون rollback اتمیک',
            'rounds_required' => 1,
            'idempotency_key' => 'staged-session-atomic-rollback',
        ]);
        $items = DB::table('operations_stocktake_session_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->orderBy('product_id')
            ->get()
            ->keyBy('product_id');

        $service->recordStagedStocktakeCount($workspace->getKey(), $sessionId, (int) $items[$firstProduct]->id, $owner, [
            'counted_quantity' => '4.0000',
            'idempotency_key' => 'staged-atomic-count-first',
        ]);
        $service->recordStagedStocktakeCount($workspace->getKey(), $sessionId, (int) $items[$secondProduct]->id, $owner, [
            'counted_quantity' => '0.0000',
            'idempotency_key' => 'staged-atomic-count-second',
        ]);

        $session = DB::table('operations_stocktake_sessions')->where('id', $sessionId)->first();
        $service->completeStagedStocktakeRound($workspace->getKey(), $sessionId, $owner, (int) $session->revision);

        $service->approveStagedStocktakeItem($workspace->getKey(), $sessionId, (int) $items[$firstProduct]->id, $owner, [
            'revision' => 1,
            'final_quantity' => '4.0000',
            'final_note' => 'افزایش موجودی پس از شمارش تأیید شد',
            'idempotency_key' => 'staged-atomic-approve-first',
        ]);
        $service->approveStagedStocktakeItem($workspace->getKey(), $sessionId, (int) $items[$secondProduct]->id, $owner, [
            'revision' => 1,
            'final_quantity' => '0.0000',
            'final_note' => 'کاهش کامل موجودی فیزیکی تأیید شد',
            'idempotency_key' => 'staged-atomic-approve-second',
        ]);

        // Simulate a reservation arriving after review but before final posting.
        DB::table('operations_stock_balances')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $secondProduct)
            ->update(['reserved_quantity' => '1.0000']);

        $movementCountBefore = DB::table('operations_inventory_movements')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count();

        try {
            $service->completeStagedStocktake($workspace->getKey(), $sessionId, $owner);
            $this->fail('A reserved-stock conflict on one item must roll back every stocktake delta.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertDatabaseHas('operations_stocktake_sessions', [
            'id' => $sessionId,
            'status' => 'review',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $firstProduct,
            'quantity' => '3.0000',
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'warehouse_id' => $warehouseId,
            'product_id' => $secondProduct,
            'quantity' => '3.0000',
            'reserved_quantity' => '1.0000',
        ]);
        $this->assertSame(
            $movementCountBefore,
            DB::table('operations_inventory_movements')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->count(),
        );
    }

    public function test_staged_stocktake_count_and_event_history_reject_direct_mutation(): void
    {
        [$owner, $tenant, $workspace] = $this->business('تغییرناپذیری شمارش مرحله‌ای');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'STAGED-IMMUTABLE-001');
        $warehouseId = $this->warehouse($owner, $workspace, 'STAGED-IMMUTABLE-WH');

        $sessionId = $service->createStagedStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'تست تغییرناپذیری',
            'rounds_required' => 1,
            'idempotency_key' => 'staged-session-immutable-0001',
        ]);
        $itemId = (int) DB::table('operations_stocktake_session_items')
            ->where('session_id', $sessionId)->value('id');
        $service->recordStagedStocktakeCount($workspace->getKey(), $sessionId, $itemId, $owner, [
            'counted_quantity' => '0.0000',
            'idempotency_key' => 'staged-count-immutable-0001',
        ]);

        try {
            DB::table('operations_stocktake_session_counts')
                ->where('session_id', $sessionId)
                ->update(['note' => 'tampered']);
            $this->fail('Round count rows must be immutable.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        try {
            DB::table('operations_stocktake_session_events')
                ->where('session_id', $sessionId)
                ->delete();
            $this->fail('Session event rows must be immutable.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $this->assertDatabaseCount('operations_stocktake_session_counts', 1);
        $this->assertDatabaseHas('operations_stocktake_session_events', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'session_id' => $sessionId,
            'event_type' => 'item_counted',
        ]);
    }


    public function test_quick_stocktake_rejects_unidentified_lot_inventory_adjustments(): void
    {
        [$owner, $tenant, $workspace] = $this->business('موجودی‌گیری بچ‌محور');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'TRACE-STOCKTAKE-LOT', null, 'lot', true);
        $warehouseId = $this->warehouse($owner, $workspace, 'TRACE-STOCKTAKE-LOT-WH');
        $this->receiveOpeningStock(
            $service,
            $workspace,
            $owner,
            $productId,
            $warehouseId,
            '5.0000',
            ['lot_number' => 'LOT-STOCKTAKE-001', 'expires_on' => '2027-12-31'],
        );

        $service->recordStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'ثبت بچ دوم پیش از شمارش',
            'idempotency_key' => 'trace-quick-stocktake-second-lot-001',
            'items' => [[
                'product_id' => $productId,
                'counted_quantity' => '8.0000',
                'traceability' => [
                    $this->traceabilityScan($productId, 'lot', 'LOT-STOCKTAKE-001', '5.0000', '2027-12-31'),
                    $this->traceabilityScan($productId, 'lot', 'LOT-STOCKTAKE-002', '3.0000', '2028-12-31'),
                ],
                'note' => 'ثبت موجودی هر دو بچ',
            ]],
        ]);

        try {
            $service->recordStocktake($workspace->getKey(), $owner, [
                'warehouse_id' => $warehouseId,
                'reason' => 'اصلاح شمارش بدون شناسه بچ',
                'idempotency_key' => 'trace-quick-stocktake-guard-001',
                'items' => [[
                    'product_id' => $productId,
                    'counted_quantity' => '7.0000',
                    'note' => 'شمارش فیزیکی بدون شناسه',
                ]],
            ]);
            $this->fail('Quick stocktake must not adjust a traceable product without lot identity.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }

        $this->assertSame(
            '8.0000',
            (string) DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('product_id', $productId)
                ->where('warehouse_id', $warehouseId)
                ->value('quantity'),
        );
        $this->assertSame(2, DB::table('operations_stocktakes')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->count());

        $this->assertDatabaseHas('operations_inventory_traceability_units', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'kind' => 'lot',
            'identifier' => 'LOT-STOCKTAKE-001',
            'lot_code' => 'LOT-STOCKTAKE-001',
            'expiry_ai' => '271231',
        ]);
        $this->assertDatabaseHas('operations_inventory_traceability_units', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'kind' => 'lot',
            'identifier' => 'LOT-STOCKTAKE-002',
            'lot_code' => 'LOT-STOCKTAKE-002',
            'expiry_ai' => '281231',
        ]);

        $stocktakeId = $service->recordStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'کاهش موجودی از بچ مشخص',
            'idempotency_key' => 'trace-quick-stocktake-lot-specific-001',
            'items' => [[
                'product_id' => $productId,
                'counted_quantity' => '7.0000',
                'traceability' => [
                    $this->traceabilityScan($productId, 'lot', 'LOT-STOCKTAKE-001', '4.0000', '2027-12-31'),
                    $this->traceabilityScan($productId, 'lot', 'LOT-STOCKTAKE-002', '3.0000', '2028-12-31'),
                ],
                'note' => 'اصلاح موجودی فقط از بچ مشخص',
            ]],
        ]);

        $this->assertDatabaseHas('operations_stocktakes', [
            'id' => $stocktakeId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
        ]);
        $this->assertSame(
            '7.0000',
            (string) DB::table('operations_stock_balances')
                ->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $workspace->getKey())
                ->where('product_id', $productId)
                ->where('warehouse_id', $warehouseId)
                ->value('quantity'),
        );

        $lotOneId = (int) DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('kind', 'lot')
            ->where('identifier', 'LOT-STOCKTAKE-001')
            ->value('id');
        $lotTwoId = (int) DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('kind', 'lot')
            ->where('identifier', 'LOT-STOCKTAKE-002')
            ->value('id');

        $this->assertDatabaseHas('operations_stocktake_traceability_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'stocktake_id' => $stocktakeId,
            'traceability_unit_id' => $lotOneId,
            'system_quantity' => '5.0000',
            'counted_quantity' => '4.0000',
            'difference_quantity' => '-1.0000',
        ]);
        $this->assertDatabaseHas('operations_stocktake_traceability_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'stocktake_id' => $stocktakeId,
            'traceability_unit_id' => $lotTwoId,
            'system_quantity' => '3.0000',
            'counted_quantity' => '3.0000',
            'difference_quantity' => '0.0000',
            'adjustment_movement_id' => null,
        ]);
    }


    public function test_staged_stocktake_rejects_unidentified_serial_count_adjustments_without_completing_session(): void
    {
        [$owner, $tenant, $workspace] = $this->business('شمارش سریال‌محور');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'TRACE-STAGED-SERIAL', null, 'serial');
        $warehouseId = $this->warehouse($owner, $workspace, 'TRACE-STAGED-SERIAL-WH');
        $this->receiveOpeningStock(
            $service,
            $workspace,
            $owner,
            $productId,
            $warehouseId,
            '2.0000',
            ['serial_numbers' => ['SERIAL-STAGED-001', 'SERIAL-STAGED-002']],
        );

        $sessionId = $service->createStagedStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'شمارش بدون تطبیق شماره‌سریال',
            'rounds_required' => 1,
            'count_basis' => 'all_tracked',
            'idempotency_key' => 'trace-staged-stocktake-guard-001',
        ]);
        $itemId = (int) DB::table('operations_stocktake_session_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->value('id');

        $service->recordStagedStocktakeCount($workspace->getKey(), $sessionId, $itemId, $owner, [
            'counted_quantity' => '1.0000',
            'idempotency_key' => 'trace-staged-count-guard-001',
        ]);
        $session = DB::table('operations_stocktake_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $sessionId)
            ->first();
        $service->completeStagedStocktakeRound($workspace->getKey(), $sessionId, $owner, (int) $session->revision);
        try {
            $service->approveStagedStocktakeItem($workspace->getKey(), $sessionId, $itemId, $owner, [
                'revision' => 1,
                'final_quantity' => '1.0000',
                'final_note' => 'یک شماره‌سریال کمتر شمارش شد',
                'idempotency_key' => 'trace-staged-approval-guard-001',
            ]);
            $this->fail('Staged approval must require the exact serial that was removed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('serial_numbers', $exception->errors());
        }

        $this->assertDatabaseHas('operations_stocktake_sessions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $sessionId,
            'status' => 'review',
            'approved_count' => 0,
        ]);
        $this->assertDatabaseHas('operations_stocktake_session_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'session_id' => $sessionId,
            'id' => $itemId,
            'approved_at' => null,
        ]);
        $this->assertSame(0, DB::table('operations_stocktake_session_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->where('event_type', 'item_approved')
            ->count());
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'quantity' => '2.0000',
        ]);
        $this->assertDatabaseCount('operations_inventory_movements', 3);
    }


    public function test_staged_stocktake_completes_when_approved_serial_identity_is_explicit(): void
    {
        [$owner, $tenant, $workspace] = $this->business('موجودی‌گیری مرحله‌ای با سریال');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'STAGED-SERIAL-EXPLICIT', null, 'serial');
        $warehouseId = $this->warehouse($owner, $workspace, 'STAGED-SERIAL-EXPLICIT-WH');

        $this->receiveOpeningStock(
            $service,
            $workspace,
            $owner,
            $productId,
            $warehouseId,
            '2.0000',
            ['serial_numbers' => ['SERIAL-EXPLICIT-001', 'SERIAL-EXPLICIT-002']],
        );

        $sessionId = $service->createStagedStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'شمارش مرحله‌ای با تطبیق سریال',
            'rounds_required' => 1,
            'count_basis' => 'all_tracked',
            'variance_threshold_percentage' => null,
            'idempotency_key' => 'staged-serial-explicit-session-001',
        ]);
        $itemId = (int) DB::table('operations_stocktake_session_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->where('product_id', $productId)
            ->value('id');

        $service->recordStagedStocktakeCount($workspace->getKey(), $sessionId, $itemId, $owner, [
            'counted_quantity' => '1.0000',
            'idempotency_key' => 'staged-serial-explicit-count-001',
        ]);
        $session = DB::table('operations_stocktake_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $sessionId)
            ->first();
        $service->completeStagedStocktakeRound($workspace->getKey(), $sessionId, $owner, (int) $session->revision);
        $service->approveStagedStocktakeItem($workspace->getKey(), $sessionId, $itemId, $owner, [
            'revision' => 1,
            'final_quantity' => '1.0000',
            'final_note' => 'یک شماره‌سریال مشخص در شمارش فیزیکی یافت نشد',
            'serial_numbers' => ['SERIAL-EXPLICIT-002'],
            'idempotency_key' => 'staged-serial-explicit-approval-001',
        ]);
        $service->completeStagedStocktake($workspace->getKey(), $sessionId, $owner);

        $this->assertDatabaseHas('operations_stocktake_sessions', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'id' => $sessionId,
            'status' => 'completed',
            'approved_count' => 1,
        ]);
        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'quantity' => '1.0000',
        ]);

        $completedEvent = DB::table('operations_stocktake_session_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->where('event_type', 'completed')
            ->first(['payload']);
        $completedPayload = json_decode((string) $completedEvent->payload, true) ?: [];
        $stocktakeId = (int) ($completedPayload['stocktake_id'] ?? 0);
        $this->assertGreaterThan(0, $stocktakeId);

        $serialOneId = (int) DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('kind', 'serial')
            ->where('identifier', 'SERIAL-EXPLICIT-001')
            ->value('id');
        $serialTwoId = (int) DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('kind', 'serial')
            ->where('identifier', 'SERIAL-EXPLICIT-002')
            ->value('id');

        $this->assertDatabaseHas('operations_stocktake_traceability_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'stocktake_id' => $stocktakeId,
            'stocktake_item_id' => DB::table('operations_stocktake_items')
                ->where('stocktake_id', $stocktakeId)
                ->where('product_id', $productId)
                ->value('id'),
            'traceability_unit_id' => $serialOneId,
            'system_quantity' => '1.0000',
            'counted_quantity' => '0.0000',
            'difference_quantity' => '-1.0000',
        ]);
        $this->assertDatabaseHas('operations_stocktake_traceability_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'stocktake_id' => $stocktakeId,
            'traceability_unit_id' => $serialTwoId,
            'system_quantity' => '1.0000',
            'counted_quantity' => '1.0000',
            'difference_quantity' => '0.0000',
            'adjustment_movement_id' => null,
        ]);

        $adjustmentMovementId = (int) DB::table('operations_stocktake_traceability_items')
            ->where('stocktake_id', $stocktakeId)
            ->where('traceability_unit_id', $serialOneId)
            ->value('adjustment_movement_id');
        $this->assertGreaterThan(0, $adjustmentMovementId);
        $this->assertDatabaseHas('operations_inventory_movements', [
            'id' => $adjustmentMovementId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'type' => 'stocktake_adjustment',
            'reference_type' => 'stocktake',
            'reference_id' => $stocktakeId,
            'quantity' => '-1.0000',
        ]);
        $this->assertDatabaseHas('operations_inventory_movement_traceability', [
            'movement_id' => $adjustmentMovementId,
            'traceability_unit_id' => $serialOneId,
            'quantity' => '1.0000',
        ]);
    }


    public function test_staged_stocktake_posts_the_approved_lot_identity_with_its_final_delta(): void
    {
        [$owner, $tenant, $workspace] = $this->business('موجودی‌گیری مرحله‌ای بچ‌محور');
        $service = app(SharedOperationsService::class);
        $productId = $this->product($owner, $workspace, 'TRACE-STAGED-LOT', null, 'lot', true);
        $warehouseId = $this->warehouse($owner, $workspace, 'TRACE-STAGED-LOT-WH');
        $this->receiveOpeningStock(
            $service,
            $workspace,
            $owner,
            $productId,
            $warehouseId,
            '5.0000',
            ['lot_number' => 'LOT-STAGED-BASE', 'expires_on' => '2027-06-30'],
        );

        $sessionId = $service->createStagedStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'شمارش فیزیکی بچ جدید',
            'rounds_required' => 1,
            'count_basis' => 'all_tracked',
            'idempotency_key' => 'trace-staged-lot-session-001',
        ]);
        $itemId = (int) DB::table('operations_stocktake_session_items')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->where('product_id', $productId)
            ->value('id');

        $service->recordStagedStocktakeCount($workspace->getKey(), $sessionId, $itemId, $owner, [
            'counted_quantity' => '7.0000',
            'idempotency_key' => 'trace-staged-lot-count-001',
        ]);
        $session = DB::table('operations_stocktake_sessions')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $sessionId)
            ->first();
        $service->completeStagedStocktakeRound($workspace->getKey(), $sessionId, $owner, (int) $session->revision);
        $service->approveStagedStocktakeItem($workspace->getKey(), $sessionId, $itemId, $owner, [
            'revision' => 1,
            'final_quantity' => '7.0000',
            'final_note' => 'تمام مقدار نهایی در بچ تأییدشده ثبت شد',
            'lot_number' => 'LOT-STAGED-ADJUSTMENT',
            'expires_on' => '2028-12-31',
            'idempotency_key' => 'trace-staged-lot-approval-001',
        ]);
        $service->completeStagedStocktake($workspace->getKey(), $sessionId, $owner);

        $this->assertDatabaseHas('operations_stock_balances', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'quantity' => '7.0000',
        ]);

        $completedEvent = DB::table('operations_stocktake_session_events')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('session_id', $sessionId)
            ->where('event_type', 'completed')
            ->first(['payload']);
        $completedPayload = json_decode((string) $completedEvent->payload, true) ?: [];
        $stocktakeId = (int) ($completedPayload['stocktake_id'] ?? 0);
        $this->assertGreaterThan(0, $stocktakeId);

        $baseLotId = (int) DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('kind', 'lot')
            ->where('identifier', 'LOT-STAGED-BASE')
            ->value('id');
        $adjustmentLotId = (int) DB::table('operations_inventory_traceability_units')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('product_id', $productId)
            ->where('kind', 'lot')
            ->where('identifier', 'LOT-STAGED-ADJUSTMENT')
            ->value('id');

        $this->assertDatabaseHas('operations_inventory_traceability_units', [
            'id' => $adjustmentLotId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'kind' => 'lot',
            'identifier' => 'LOT-STAGED-ADJUSTMENT',
            'lot_code' => 'LOT-STAGED-ADJUSTMENT',
            'expiry_ai' => '281231',
        ]);
        $this->assertDatabaseHas('operations_stocktake_traceability_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'stocktake_id' => $stocktakeId,
            'traceability_unit_id' => $baseLotId,
            'system_quantity' => '5.0000',
            'counted_quantity' => '0.0000',
            'difference_quantity' => '-5.0000',
        ]);
        $this->assertDatabaseHas('operations_stocktake_traceability_items', [
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'stocktake_id' => $stocktakeId,
            'traceability_unit_id' => $adjustmentLotId,
            'system_quantity' => '0.0000',
            'counted_quantity' => '7.0000',
            'difference_quantity' => '7.0000',
        ]);

        $adjustmentMovementId = (int) DB::table('operations_stocktake_traceability_items')
            ->where('stocktake_id', $stocktakeId)
            ->where('traceability_unit_id', $adjustmentLotId)
            ->value('adjustment_movement_id');
        $this->assertGreaterThan(0, $adjustmentMovementId);
        $this->assertDatabaseHas('operations_inventory_movements', [
            'id' => $adjustmentMovementId,
            'tenant_id' => $tenant->getKey(),
            'workspace_id' => $workspace->getKey(),
            'product_id' => $productId,
            'type' => 'stocktake_adjustment',
            'reference_type' => 'stocktake',
            'reference_id' => $stocktakeId,
            'quantity' => '7.0000',
        ]);
        $this->assertDatabaseHas('operations_inventory_movement_traceability', [
            'movement_id' => $adjustmentMovementId,
            'traceability_unit_id' => $adjustmentLotId,
            'quantity' => '7.0000',
        ]);
    }


    public function test_staged_stocktake_scans_the_barcode_snapshot_and_falls_back_to_sku(): void
    {
        [$owner, $tenant, $workspace] = $this->business('اسکن بارکد موجودی‌برداری');
        $service = app(SharedOperationsService::class);
        $barcodeProduct = $this->product($owner, $workspace, 'STAGED-BARCODE-001', '6291234567890');
        $skuProduct = $this->product($owner, $workspace, 'STAGED-BARCODE-002');
        $warehouseId = $this->warehouse($owner, $workspace, 'STAGED-BARCODE-WH');

        $sessionId = $service->createStagedStocktake($workspace->getKey(), $owner, [
            'warehouse_id' => $warehouseId,
            'reason' => 'آزمون ورودی بارکد و SKU',
            'rounds_required' => 1,
            'count_basis' => 'all_tracked',
            'variance_threshold_percentage' => null,
            'idempotency_key' => 'staged-session-barcode-scan-0001',
        ]);

        $this->assertDatabaseHas('operations_stocktake_session_items', [
            'session_id' => $sessionId,
            'product_id' => $barcodeProduct,
            'barcode_snapshot' => '6291234567890',
        ]);

        $barcodeResult = $service->stagedStocktakeShowData(
            $workspace->getKey(),
            $sessionId,
            $owner,
            '6291234567890',
        );
        $this->assertTrue($barcodeResult['scanFound']);
        $this->assertSame(1, $barcodeResult['items']->total());
        $this->assertSame($barcodeProduct, $barcodeResult['items']->items()[0]['productId']);
        $this->assertSame('6291234567890', $barcodeResult['items']->items()[0]['barcode']);

        $generatedSku = (string) DB::table('operations_products')
            ->where('tenant_id', $tenant->getKey())
            ->where('workspace_id', $workspace->getKey())
            ->where('id', $skuProduct)
            ->value('sku');
        $this->assertNotSame('', $generatedSku);
        $skuResult = $service->stagedStocktakeShowData(
            $workspace->getKey(),
            $sessionId,
            $owner,
            $generatedSku,
        );
        $this->assertTrue($skuResult['scanFound']);
        $this->assertSame(1, $skuResult['items']->total());
        $this->assertSame($skuProduct, $skuResult['items']->items()[0]['productId']);

        $missingResult = $service->stagedStocktakeShowData(
            $workspace->getKey(),
            $sessionId,
            $owner,
            '0000000000000',
        );
        $this->assertFalse($missingResult['scanFound']);
        $this->assertSame(0, $missingResult['items']->total());
    }


}
