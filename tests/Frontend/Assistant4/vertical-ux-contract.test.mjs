import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');
const read = (path) =>
    readFileSync(resolve(root, path), 'utf8').replace(/\s+/g, ' ');

void test('Store dashboard links to live purchase payments', () => {
    const overview = read('resources/js/pages/verticals/store/live/index.tsx');
    const financeRoutes = read('routes/business-finance.php');
    const financeController = read(
        'app/Http/Controllers/Workspaces/BusinessFinancialIntegrationController.php',
    );

    assert.ok(overview.includes("href: 'purchase-payments'"));
    assert.ok(overview.includes('پرداخت‌های خرید'));
    assert.ok(overview.includes('CreditCard'));
    assert.ok(financeRoutes.includes("Route::get('/purchase-payments'"));
    assert.ok(
        financeRoutes.includes("Route::post('/purchases/{order}/payments'"),
    );
    assert.ok(
        financeController.includes(
            'verticals/store/live/purchase-payments/index',
        ),
    );
    assert.ok(financeController.includes('recordPurchasePayment'));
});

void test('Store operations use server pagination and guarded live mutations', () => {
    const page = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );
    const service = read('app/Services/Operations/SharedOperationsService.php');

    assert.ok(service.includes('paginate(20)->withQueryString()'));
    assert.ok(page.includes('router.get('));
    assert.ok(page.includes('aria-label="صفحه‌بندی"'));
    assert.ok(page.includes('links.map'));
    assert.ok(page.includes('preserveScroll: true'));
    assert.ok(page.includes('processingRef.current'));
    assert.ok(page.includes('onError:'));
    assert.ok(page.includes('onSuccess:'));
    assert.ok(page.includes('window.confirm'));

    for (const path of ['/purchasing/', '/sales/', '/pos/sales/']) {
        assert.ok(page.includes(path), `Missing live operation: ${path}`);
    }
});

void test('Restaurant menu, floor and billing URLs render dedicated live page modes', () => {
    const routes = read('routes/restaurant.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/RestaurantController.php',
    );
    const page = read('resources/js/pages/verticals/restaurant/live/index.tsx');

    for (const [section, action] of [
        ['menu', 'menuPage'],
        ['floor', 'floorPage'],
        ['billing', 'billingPage'],
    ]) {
        assert.ok(
            routes.includes(
                `Route::get('/${section}', [RestaurantController::class, '${action}'])`,
            ),
        );
        assert.ok(controller.includes(`'pageMode' => '${section}'`));
        assert.ok(controller.includes(`verticals/restaurant/${section}/index`));
        assert.ok(
            read(
                `resources/js/pages/verticals/restaurant/${section}/index.tsx`,
            ).includes("export { default } from '../live/index'"),
        );
    }

    assert.ok(page.includes("pageMode === 'all' || pageMode === 'menu'"));
    assert.ok(page.includes("pageMode === 'all' || pageMode === 'floor'"));
    assert.ok(page.includes("pageMode === 'all' || pageMode === 'billing'"));
    assert.ok(page.includes('function toggleTableStatus('));
    assert.ok(page.includes('function createBills('));
    assert.ok(page.includes('function payBill('));
    assert.ok(routes.includes("Route::post('/orders/{order}/bills'"));
    assert.ok(
        routes.includes("Route::post('/orders/{order}/bills/{bill}/payments'"),
    );
});

void test('Gaming entry point uses persisted session, station and tariff operations', () => {
    const routes = read('routes/gaming.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/GamingCenterController.php',
    );
    const service = read('app/Services/Gaming/GamingCenterService.php');
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');

    assert.ok(
        routes.includes(
            "Route::get('/', [GamingCenterController::class, 'show'])",
        ),
    );
    assert.ok(controller.includes('verticals/gaming/live/index'));
    for (const [section, method, mode] of [
        ['sessions', 'sessionsPage', 'sessions'],
        ['stations', 'stationsPage', 'stations'],
        ['tariffs', 'tariffsPage', 'tariffs'],
    ]) {
        assert.ok(
            routes.includes(
                `Route::get('/${section}', [GamingCenterController::class, '${method}'])`,
            ),
        );
        assert.ok(controller.includes(`'pageMode' => '${mode}'`));
        assert.ok(controller.includes(`verticals/gaming/${section}/index`));
    }
    assert.ok(page.includes("pageMode === 'sessions'"));
    assert.ok(page.includes("pageMode === 'stations'"));
    assert.ok(page.includes("pageMode === 'tariffs'"));
    for (const path of [
        'resources/js/pages/verticals/gaming/sessions/index.tsx',
        'resources/js/pages/verticals/gaming/stations/index.tsx',
        'resources/js/pages/verticals/gaming/tariffs/index.tsx',
    ])
        assert.ok(
            read(path).includes("export { default } from '../live/index'"),
            path,
        );

    for (const endpoint of [
        "Route::post('/stations/{station}/sessions'",
        "Route::patch('/sessions/{session}/end'",
        "Route::post('/sessions/{session}/services'",
        "Route::post('/sessions/{session}/bills/{bill}/payments'",
        "Route::post('/tariffs'",
        "Route::post('/time-packages'",
        "Route::post('/services'",
    ]) {
        assert.ok(
            routes.includes(endpoint),
            `Missing Gaming endpoint: ${endpoint}`,
        );
    }

    assert.ok(service.includes('function startSession'));
    assert.ok(service.includes('function endSession'));
    assert.ok(page.includes('router.post('));
    assert.ok(page.includes('router.patch('));
    assert.ok(page.includes('sessions: GamingSession[]'));
    assert.ok(page.includes('stations: GamingStation[]'));
});

void test('Hospitality legacy URLs use the live page and server operations', () => {
    const routes = read('routes/hospitality.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/HospitalityController.php',
    );
    const service = read('app/Services/Hospitality/HospitalityService.php');
    const page = read(
        'resources/js/pages/verticals/hospitality/live/index.tsx',
    );

    for (const [section, method, mode] of [
        ['reservations', 'reservationsPage', 'reservations'],
        ['folio', 'folioPage', 'folio'],
        ['housekeeping', 'housekeepingPage', 'housekeeping'],
    ]) {
        assert.ok(
            routes.includes(
                `Route::get('/${section}', [HospitalityController::class, '${method}'])`,
            ),
        );
        assert.ok(controller.includes(`'pageMode' => '${mode}'`));
        assert.ok(
            controller.includes(`verticals/hospitality/${section}/index`),
        );
    }
    assert.ok(
        routes.includes(
            "foreach (['rooms', 'room-types', 'rates', 'check-in'] as $section)",
        ),
    );
    assert.ok(controller.includes('verticals/hospitality/live/index'));
    assert.ok(page.includes("pageMode === 'reservations'"));
    assert.ok(page.includes("pageMode === 'folio'"));
    assert.ok(page.includes("pageMode === 'housekeeping'"));
    for (const path of [
        'resources/js/pages/verticals/hospitality/reservations/index.tsx',
        'resources/js/pages/verticals/hospitality/folio/index.tsx',
        'resources/js/pages/verticals/hospitality/housekeeping/index.tsx',
    ])
        assert.ok(
            read(path).includes("export { default } from '../live/index'"),
            path,
        );
    assert.ok(routes.includes("Route::post('/reservations'"));
    assert.ok(
        routes.includes("Route::post('/reservations/{reservation}/check-in'"),
    );
    assert.ok(routes.includes("Route::post('/stays/{stay}/check-out'"));
    assert.ok(routes.includes("Route::post('/folios/{folio}/settlement'"));
    assert.ok(
        routes.includes("Route::patch('/housekeeping/tasks/{task}/status'"),
    );
    assert.ok(service.includes('function availability'));
    assert.ok(service.includes('function checkIn'));
    assert.ok(service.includes('function checkOut'));
    assert.ok(page.includes('props.reservations'));
    assert.ok(page.includes('props.rooms'));
    assert.ok(page.includes('props.tasks'));
});

void test('All four operational report pages use scoped database metrics', () => {
    const routes = read('routes/vertical-reports.php');
    const controller = read(
        'app/Http/Controllers/Workspaces/VerticalOperationalReportController.php',
    );
    const service = read(
        'app/Services/Workspaces/BuildVerticalOperationalReport.php',
    );
    const page = read(
        'resources/js/components/verticals/reports/operational-reports-page.tsx',
    );

    for (const vertical of ['store', 'restaurant', 'gaming', 'hospitality']) {
        assert.ok(routes.includes(`workspaces.${vertical}.reports`));
        assert.ok(controller.includes(`'${vertical}'`));
    }

    for (const table of [
        'operations_sales_orders as orders',
        'restaurant_orders',
        'gaming_sessions',
        'hospitality_reservations',
    ]) {
        assert.ok(service.includes(`DB::table('${table}')`));
    }

    assert.ok(service.includes("->where('tenant_id', $tenantId)"));
    assert.ok(service.includes("->where('workspace_id', $workspaceId)"));
    assert.ok(page.includes('router.get('));
    assert.ok(page.includes('preserveScroll: true'));
    assert.ok(page.includes('props.metrics.map'));
    assert.ok(page.includes('props.financialTotals'));
    assert.ok(page.includes('aria-live="polite"'));
});

void test('Store catalog variants apply server-side filters and use backend pagination', () => {
    const page = read('resources/js/pages/verticals/store/variants/index.tsx');
    const controller = read(
        'app/Http/Controllers/Workspaces/StoreCatalogExtensionController.php',
    );
    const service = read(
        'app/Services/Operations/StoreCatalogExtensionService.php',
    );

    assert.ok(page.includes('productsPagination: ProductsPagination'));
    assert.ok(page.includes('filters: CatalogFilters'));
    assert.ok(page.includes('router.get('));
    assert.ok(page.includes('applyCatalogFilters'));
    assert.ok(page.includes('visitCatalogPage'));
    assert.ok(page.includes('aria-label="صفحه‌بندی کاتالوگ"'));
    assert.ok(page.includes('props.productsPagination.hasMorePages'));
    assert.ok(
        controller.includes(
            '$store->catalogData($workspace, $request->user(), $this->catalogFilters($request))',
        ),
    );
    assert.ok(service.includes('->paginate($perPage'));
    assert.ok(service.includes('->withQueryString()'));
    assert.ok(service.includes("'productsPagination' =>"));
    assert.ok(service.includes("'filters' =>"));
    assert.ok(service.includes("->when($search !== ''"));
    assert.ok(service.includes("->when($statusFilter !== ''"));
    assert.ok(service.includes("->when($typeFilter !== ''"));
    assert.doesNotMatch(
        page,
        /props\.products\.filter\(\(product\) =>\s*!query\.trim\(\)/,
    );
});

void test('Gaming results use the persisted API contract and fail closed until enabled', () => {
    const page = read('resources/js/pages/verticals/gaming/live/index.tsx');

    assert.match(page, /matchResultsEnabled\?: boolean/);
    assert.match(page, /canCorrectMatchResults\?: boolean/);
    assert.match(page, /result\?: GamingMatchResult \| null/);
    assert.ok(page.includes('/result/corrections'));
    assert.ok(page.includes('expected_revision: result.revision'));
    assert.ok(page.includes('winner_name: winnerName'));
    assert.ok(page.includes('loser_name: loserName'));
    assert.ok(page.includes('reason: correctionReason'));
    assert.ok(page.includes('session.result.history.map'));
    assert.ok(page.includes('station?.deviceType'));
    assert.ok(page.includes("'billiard', 'playstation'"));
    assert.ok(page.includes('props.matchResultsEnabled === true'));
    assert.ok(page.includes('props.canCorrectMatchResults === true'));
    assert.ok(
        !page.includes('props.canCorrectMatchResults ?? props.canManage'),
    );
    assert.ok(
        page.includes(
            'هیچ برنده یا بازنده‌ای از وضعیت ایستگاه، نشست یا دستگاه استنتاج نمی‌شود.',
        ),
    );
    assert.ok(
        page.includes('aria-describedby="gaming-match-results-dependency"'),
    );
    assert.ok(page.includes('value="playstation"'));
    assert.ok(page.includes('value="billiard"'));
});

void test('Customer and supplier pages distinguish intent without pretending the Backend filters the shared directory', () => {
    const customerPage = read(
        'resources/js/pages/verticals/store/live/customers/index.tsx',
    );
    const supplierPage = read(
        'resources/js/pages/verticals/store/live/suppliers/index.tsx',
    );
    const operationsPage = read(
        'resources/js/components/workspaces/operations/operations-live-page.tsx',
    );

    assert.ok(customerPage.includes('partyKind="customer"'));
    assert.ok(supplierPage.includes('partyKind="supplier"'));
    assert.ok(
        operationsPage.includes("type PartyKind = 'customer' | 'supplier'"),
    );
    assert.ok(operationsPage.includes('const defaultPartyType = partyKind ??'));
    assert.ok(operationsPage.includes("partyKind === 'customer'"));
    assert.ok(operationsPage.includes("partyKind === 'supplier'"));
    assert.ok(
        operationsPage.includes('همه طرف‌های تجاری Workspace را نمایش می‌دهد'),
    );
    assert.ok(
        operationsPage.includes('فیلتر سروری مستقل برای مشتری/تأمین‌کننده'),
    );
    assert.ok(operationsPage.includes('API ویرایش مشخصات هنوز ارائه نشده است'));
    assert.ok(operationsPage.includes('aria-live="polite"'));
});

void test('Lenya AI UI is registered only in its owned route fragment and React shell', () => {
    const page = read('resources/js/pages/ai/index.tsx');
    const uiRoutes = read('routes/ai/ui.php');
    const entry = read('resources/js/app.tsx');
    const controller = read(
        'app/Http/Controllers/Ai/Voice/AiPageController.php',
    );

    assert.ok(page.includes('<AssistantChat variant="page" />'));
    assert.ok(uiRoutes.includes("Route::get('/ai', AiPageController::class)"));
    assert.ok(controller.includes("Inertia::render('ai/index'"));
    assert.ok(entry.includes('AssistantShell'));
    assert.ok(entry.includes('AppLayout, AssistantShell'));
    assert.ok(entry.includes('SettingsLayout, AssistantShell'));
});

void test('Chat client follows v1 endpoints, same-origin session and idempotent request contract', () => {
    const client = read('resources/js/lib/ai/client.ts');
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');

    for (const endpoint of [
        "'/bootstrap'",
        "'/conversations'",
        "'/voice/transcriptions'",
        '/voice/speech',
    ]) {
        assert.ok(
            client.includes(endpoint),
            `Missing AI API route contract: ${endpoint}`,
        );
    }

    assert.ok(client.includes("private readonly basePath = '/api/ai/v1'"));
    assert.ok(client.includes('/actions/'));
    assert.ok(client.includes('/form-drafts/'));
    assert.ok(client.includes("credentials: 'same-origin'"));
    assert.ok(client.includes('client_request_id: clientRequestId'));
    for (const event of [
        'message.delta',
        'extension.started',
        'action.preview_ready',
        'citation',
        'message.completed',
        'error',
    ]) {
        assert.ok(
            client.includes(event) || hook.includes(event),
            `Missing SSE event: ${event}`,
        );
    }
    assert.ok(client.includes('reader.releaseLock()'));
});

void test('Push-to-talk requires a deliberate user event and never auto-submits recognized audio', () => {
    const voiceHook = read('resources/js/hooks/ai/use-push-to-talk.ts');
    const composer = read('resources/js/components/ai/assistant-composer.tsx');

    assert.ok(voiceHook.includes('navigator.mediaDevices.getUserMedia'));
    assert.ok(composer.includes('onPointerDown'));
    assert.ok(composer.includes('onPointerUp'));
    assert.ok(composer.includes('onPointerCancel'));
    assert.ok(composer.includes('voice.startRecording()'));
    assert.ok(voiceHook.includes('track.stop()'));
    assert.ok(voiceHook.includes('onTranscriptRef.current(cleanTranscript)'));
    assert.ok(composer.includes('setDraft((current)'));
    assert.ok(composer.includes('onSubmit(content)'));
    assert.ok(!voiceHook.includes('onSubmit('));
    assert.ok(!voiceHook.includes('fetch('));
});

void test('Assistant TTS requires a click and leaves playback under native user control', () => {
    const message = read('resources/js/components/ai/assistant-message.tsx');

    assert.ok(message.includes('onClick={() => void prepareSpeech()}'));
    assert.ok(message.includes('aiClient.synthesizeSpeech(message.content)'));
    assert.ok(message.includes('<audio'));
    assert.ok(message.includes('controls'));
    assert.ok(message.includes('preload="none"'));
    assert.ok(message.includes('URL.revokeObjectURL'));
    assert.ok(!message.includes('.play()'));
});

void test('Voice backend is local-only, bounded and does not retain uploaded audio', () => {
    const provider = read('app/Ai/Voice/LocalVoiceProvider.php');
    const controller = read(
        'app/Http/Controllers/Ai/Voice/VoiceController.php',
    );
    const routes = read('routes/ai/voice.php');
    const config = read('config/ai_voice.php');

    assert.ok(provider.includes("withOptions(['allow_redirects' => false])"));
    assert.ok(
        provider.includes('Only a private local voice endpoint is allowed.'),
    );
    assert.ok(provider.includes('isLocalHost'));
    assert.ok(provider.includes("config('ai_voice.allowed_hosts'"));
    assert.ok(config.includes("'allowed_hosts'"));
    assert.ok(!provider.includes("str_ends_with($host, '.internal')"));
    assert.ok(provider.includes('in_array($host, $allowedHosts, true)'));
    assert.ok(provider.includes("str_starts_with($contentType, 'audio/wav')"));
    assert.ok(
        controller.includes(
            "'max:'.(int) config('ai_voice.max_audio_kilobytes'",
        ),
    );
    assert.ok(
        controller.includes(
            "'Cache-Control' => 'private, no-store, max-age=0'",
        ),
    );
    assert.ok(controller.includes("'audio_retained' => false"));
    assert.ok(routes.includes("'/voice/transcriptions'"));
    assert.ok(routes.includes("'/voice/speech'"));
    assert.ok(config.includes("'asr_language' => 'fa'"));
});

void test('Action preview needs explicit confirmation and form draft stays separate from execution', () => {
    const action = read('resources/js/components/ai/action-preview-card.tsx');
    const form = read('resources/js/components/ai/form-draft-card.tsx');
    const client = read('resources/js/lib/ai/client.ts');

    assert.ok(action.includes('checked={reviewed}'));
    assert.ok(
        /if \(\s*!reviewed \|\| busy \|\| !canApprove \|\| !preview\.id\s*\)/.test(
            action,
        ),
    );
    assert.ok(action.includes('await aiClient.approveAction'));
    assert.ok(action.includes('await aiClient.executeAction'));
    assert.ok(action.includes('preview.snapshot_hash'));
    assert.ok(action.includes('canApprove'));
    assert.ok(client.includes('snapshot_hash: snapshotHash'));
    assert.ok(action.includes("responseStatus(executed) !== 'completed'"));
    assert.ok(action.includes('requiresStrongerApproval'));
    assert.ok(form.includes('aiClient.updateFormDraft'));
    assert.ok(form.includes('aiClient.previewFormDraft'));
    assert.ok(form.includes('ذخیره پیش‌نویس'));
    assert.ok(form.includes('تکمیل و پیش‌نمایش فرم، ثبت نهایی'));
    assert.ok(!form.includes('aiClient.executeAction'));
});

void test('Unknown action risk is fail-closed and API identifiers accept only safe primitives', () => {
    const types = read('resources/js/lib/ai/types.ts');
    const action = read('resources/js/components/ai/action-preview-card.tsx');
    const chat = read('resources/js/hooks/ai/use-ai-chat.ts');

    assert.ok(types.includes('risk?: string;'));
    assert.ok(action.includes('const knownRisk'));
    assert.ok(action.includes('!knownRisk || risk ==='));
    assert.ok(action.includes('!hasSnapshot'));
    assert.ok(chat.includes('function asId(value: unknown): string | null'));
    assert.ok(chat.includes('Number.isSafeInteger(value)'));
    assert.ok(chat.includes('const id = asId(value.id);'));
    assert.ok(!chat.includes('id: String(value.id)'));
});

void test('Form catalog, server drafts and preview result are exposed without client-side execution', () => {
    const client = read('resources/js/lib/ai/client.ts');
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');
    const chat = read('resources/js/components/ai/assistant-chat.tsx');
    const form = read('resources/js/components/ai/form-draft-card.tsx');

    assert.ok(client.includes("this.request<T>('/forms')"));
    assert.ok(client.includes('/forms/${encodeURIComponent(formKey)}'));
    assert.ok(
        client.includes('/form-drafts/${encodeURIComponent(id)}/preview'),
    );
    assert.ok(
        hook.includes('async function') ||
            hook.includes('const createFormDraft'),
    );
    assert.ok(hook.includes('aiClient.getFormDefinition'));
    assert.ok(hook.includes('aiClient.createFormDraft'));
    assert.ok(
        hook.indexOf('getFormDefinition<unknown>') <
            hook.indexOf('createFormDraft<unknown>'),
    );
    assert.ok(chat.includes('chat.loadForms()'));
    assert.ok(chat.includes('.createFormDraft(form.key)'));
    assert.ok(client.includes('idempotency_key: idempotencyKey'));
    assert.ok(client.includes('body: JSON.stringify({ fields })'));
    assert.ok(hook.includes('Object.entries(definition.fields)'));
    assert.ok(hook.includes('draftValues[key] ?? rawField.default'));
    assert.ok(form.includes('normalizePreview(result)'));
    assert.ok(form.includes('<ActionPreviewCard'));
    assert.ok(form.includes('نتیجه پیش‌نمایش سرور'));
    assert.ok(!form.includes('aiClient.executeAction'));
});

void test('Citation navigation is restricted to server-registered same-origin targets', () => {
    const client = read('resources/js/lib/ai/client.ts');
    const navigation = read('resources/js/lib/ai/navigation.ts');
    const message = read('resources/js/components/ai/assistant-message.tsx');

    assert.ok(client.includes("this.request<T>('/navigation/targets')"));
    assert.ok(navigation.includes('function safeInternalHref(value: unknown)'));
    assert.ok(navigation.includes("value.startsWith('//')"));
    assert.ok(navigation.includes('parsed.origin !== origin'));
    assert.ok(navigation.includes('hasControlCharacter(value)'));
    assert.ok(navigation.includes('code < 0x20'));
    assert.ok(navigation.includes('value.charCodeAt(index)'));
    assert.ok(!navigation.includes('[...value]'));
    assert.ok(!navigation.includes(String.raw`/[\\u0000-\\u001f\\u007f]/`));
    assert.ok(navigation.includes('normalizeNavigationTargets'));
    assert.ok(message.includes('navigationTargets.find'));
    assert.ok(message.includes('<Link'));
    assert.ok(message.includes('href={target.href}'));
    assert.ok(!message.includes('href={citation.href}'));
});

void test('Voice transcription preserves the captured media type and can be cancelled', () => {
    const client = read('resources/js/lib/ai/client.ts');
    const hook = read('resources/js/hooks/ai/use-push-to-talk.ts');
    const composer = read('resources/js/components/ai/assistant-composer.tsx');
    const provider = read('app/Ai/Voice/LocalVoiceProvider.php');

    assert.ok(client.includes('signal?: AbortSignal'));
    assert.ok(client.includes('signal,'));
    assert.ok(hook.includes('transcriptionControllerRef.current?.abort()'));
    assert.ok(hook.includes('controller.signal'));
    assert.ok(composer.includes("voice.status === 'transcribing'"));
    assert.ok(composer.includes('لغو تبدیل گفتار'));
    assert.ok(provider.includes("$options['mime_type'] ?? 'audio/webm'"));
    assert.ok(provider.includes("'audio/ogg' => 'ogg'"));
    assert.ok(provider.includes("'audio/mp4' => 'm4a'"));
    assert.ok(provider.includes("'Content-Type' => $mimeType"));
});

void test('Message submission locks before async conversation creation and preserves retry for stream errors', () => {
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');

    assert.ok(hook.includes('sendInProgressRef.current = true'));
    assert.ok(hook.includes('sendInProgressRef.current = false'));
    assert.ok(hook.includes("if (event.type === 'error')"));
    assert.ok(hook.includes('throw new AiApiError('));
    assert.ok(hook.includes('retryRef.current = pending'));
});

void test('Tool timeline completes with the final assistant response and floating panel supports keyboard focus', () => {
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');
    const panel = read(
        'resources/js/components/ai/assistant-floating-panel.tsx',
    );
    const host = read('resources/js/components/ai/assistant-host.tsx');

    assert.ok(hook.includes("item.status === 'running'"));
    assert.ok(hook.includes("status: 'completed'"));
    assert.ok(panel.includes("querySelector<HTMLTextAreaElement>('textarea')"));
    assert.ok(panel.includes("event.key === 'Escape'"));
    assert.ok(
        panel.includes("window.addEventListener('keydown', closeOnEscape)"),
    );
    assert.ok(
        host.includes('triggerRef.current?.focus({ preventScroll: true })'),
    );
});

void test('Assistant 2 approval and form APIs receive server snapshot and idempotency fields', () => {
    const client = read('resources/js/lib/ai/client.ts');
    const action = read('resources/js/components/ai/action-preview-card.tsx');
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');

    assert.ok(
        client.includes('JSON.stringify({ snapshot_hash: snapshotHash })'),
    );
    assert.ok(client.includes('idempotency_key: idempotencyKey'));
    assert.ok(client.includes('JSON.stringify({ fields })'));
    assert.ok(hook.includes('newId(),'));
    assert.ok(hook.includes('normalizeActionPreview(payload)'));
    assert.ok(action.includes("preview.status === 'pending_approval'"));
    assert.ok(action.includes("responseStatus(approved) !== 'approved'"));
    assert.ok(action.includes("responseStatus(executed) !== 'completed'"));
});

void test('Form field definitions support the server keyed object schema and preserve default values', () => {
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');

    assert.ok(hook.includes('Object.entries(definition.fields)'));
    assert.ok(hook.includes('draftValues[key] ?? rawField.default'));
    assert.ok(hook.includes("rawType === 'boolean' || rawType === 'checkbox'"));
    assert.ok(hook.includes('item.label ?? item.key'));
});

void test('Form fields lock after the server binds an action snapshot', () => {
    const form = read('resources/js/components/ai/form-draft-card.tsx');
    const lockedFields =
        form.match(
            /disabled=\{\s*Boolean\(preview\?\.actionPreview\)\s*\|\|\s*field\.readOnly\s*\}/g,
        ) ?? [];

    assert.ok(lockedFields.length >= 4);
    assert.ok(form.includes('Boolean(preview?.actionPreview)'));
});

void test('Memory and Knowledge API client keeps the explicit-consent contract', () => {
    const client = read('resources/js/lib/ai/client.ts');

    assert.ok(client.includes('/memory?scope='));
    assert.ok(client.includes("form.append('consent', '1')"));
    assert.ok(client.includes("this.request<T>('/knowledge/query'"));
    assert.ok(client.includes("this.request<T>('/knowledge/sources')"));
    assert.ok(client.includes('consent: true'));
});

void test('Knowledge citation provenance preserves checksum and displays chunk reference as inert text', () => {
    const types = read('resources/js/lib/ai/types.ts');
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');
    const message = read('resources/js/components/ai/assistant-message.tsx');

    assert.ok(types.includes('sourceChecksum?: string | null'));
    assert.ok(hook.includes('value.source_checksum ?? value.sourceChecksum'));
    assert.ok(message.includes('citation.chunkReference'));
    assert.ok(message.includes('مرجع بخش: {citation.chunkReference}'));
    assert.ok(!message.includes('dangerouslySetInnerHTML'));
});

void test('Knowledge citation payloads normalize source_title and snippet safely', () => {
    const hook = read('resources/js/hooks/ai/use-ai-chat.ts');
    const navigation = read('resources/js/lib/ai/navigation.ts');
    const message = read('resources/js/components/ai/assistant-message.tsx');

    assert.ok(hook.includes('value.source_title'));
    assert.ok(hook.includes('value.snippet'));
    assert.ok(hook.includes('normalizeCitation'));
    assert.ok(navigation.includes('parsed.origin !== origin'));
    assert.ok(message.includes('navigationTargets.find'));
    assert.ok(message.includes('citation.excerpt'));
});
