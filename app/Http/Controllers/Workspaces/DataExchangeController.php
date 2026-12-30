<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\DataExchange\DataExportService;
use App\Services\DataExchange\DataImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class DataExchangeController extends Controller
{
    public function __construct(
        private readonly DataImportService $imports,
        private readonly DataExportService $exports,
    ) {}

    public function index(Request $request, int $workspace): InertiaResponse
    {
        $imports = $this->imports->dashboard($workspace, $request->user());
        $exports = $this->exports->dashboard($workspace, $request->user());

        return Inertia::render('workspaces/data-exchange/index', [
            ...$imports,
            'exportResources' => $exports['exportResources'],
            'branches' => $exports['branches'],
            'exports' => $exports['exports'],
        ]);
    }

    public function store(Request $request, int $workspace): RedirectResponse
    {
        $resourceKeys = array_keys($this->imports->resourceCatalog());
        $data = $request->validate([
            'resource_key' => ['required', 'string', Rule::in($resourceKeys)],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:120', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $id = $this->imports->upload(
            $workspace,
            $request->user(),
            $data['file'],
            $data['resource_key'],
            $data['idempotency_key'],
        );

        return redirect()
            ->route('workspaces.data-exchange.imports.show', [$workspace, $id])
            ->with('success', 'فایل در فضای خصوصی بارگذاری شد. ستون‌ها را نگاشت و Dry Run را اجرا کنید.');
    }

    public function show(Request $request, int $workspace, int $import): InertiaResponse
    {
        return Inertia::render('workspaces/data-exchange/import', [
            ...$this->imports->show($workspace, $import, $request->user()),
            'flash' => ['success' => $request->session()->get('success')],
        ]);
    }

    public function mapping(Request $request, int $workspace, int $import): RedirectResponse
    {
        $data = $request->validate([
            'mapping' => ['required', 'array', 'min:1', 'max:20'],
            'mapping.*' => ['required', 'string', 'max:180'],
            'duplicate_policy' => ['required', Rule::in(['skip', 'update', 'reject'])],
        ]);

        $this->imports->updateMapping(
            $workspace,
            $import,
            $request->user(),
            $data['mapping'],
            $data['duplicate_policy'],
        );

        return back()->with('success', 'نگاشت ذخیره شد؛ اعتبارسنجی آزمایشی در صف قرار گرفت.');
    }

    public function confirm(Request $request, int $workspace, int $import): RedirectResponse
    {
        $this->imports->confirm($workspace, $import, $request->user());

        return back()->with('success', 'Import تأیید شد و پردازش در صف قرار گرفت.');
    }

    public function createExport(Request $request, int $workspace): RedirectResponse
    {
        $resourceKeys = array_keys($this->exports->resourceCatalog());
        $data = $request->validate([
            'resource_key' => ['required', 'string', Rule::in($resourceKeys)],
            'format' => ['required', Rule::in(['csv', 'xlsx'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'string', 'max:32'],
            'direction' => ['nullable', Rule::in(['incoming', 'outgoing'])],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', Rule::in(['income', 'expense'])],
            'kind' => ['nullable', Rule::in(['asset', 'liability'])],
            'is_active' => ['nullable', 'boolean'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'category_name' => ['nullable', 'string', 'max:180'],
            'base_currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'quote_currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'source' => ['nullable', Rule::in(\App\Services\Financial\ManageWorkspaceExchangeRates::SOURCES)],
            'columns' => ['nullable', 'array', 'max:40'],
            'columns.*' => ['required', 'string', 'max:80'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:120', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $id = $this->exports->create(
            $workspace,
            $request->user(),
            $data['resource_key'],
            $data['format'],
            [
                'from' => $data['from'] ?? null,
                'to' => $data['to'] ?? null,
                'status' => $data['status'] ?? null,
                'direction' => $data['direction'] ?? null,
                'branch_id' => $data['branch_id'] ?? null,
                'search' => $data['search'] ?? null,
                'type' => $data['type'] ?? null,
                'kind' => $data['kind'] ?? null,
                'is_active' => $data['is_active'] ?? null,
                'currency' => $data['currency'] ?? null,
                'category_name' => $data['category_name'] ?? null,
                'base_currency' => $data['base_currency'] ?? null,
                'quote_currency' => $data['quote_currency'] ?? null,
                'source' => $data['source'] ?? null,
            ],
            $data['columns'] ?? [],
            $data['idempotency_key'],
        );

        return back()->with('success', 'ساخت خروجی در صف قرار گرفت. شناسه: '.$id);
    }

    public function exportDownload(Request $request, int $workspace, int $export): BinaryFileResponse
    {
        $path = $this->exports->download($workspace, $export, $request->user());
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return response()->download($path, 'lenya-export-'.$export.'.'.$extension, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function errorReport(Request $request, int $workspace, int $import): BinaryFileResponse
    {
        $path = $this->imports->errorReport($workspace, $import, $request->user());

        return response()->download($path, 'lenya-import-errors.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }
}
