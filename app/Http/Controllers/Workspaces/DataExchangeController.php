<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\DataExchange\DataImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class DataExchangeController extends Controller
{
    public function __construct(private readonly DataImportService $imports) {}

    public function index(Request $request, int $workspace): InertiaResponse
    {
        return Inertia::render('workspaces/data-exchange/index', $this->imports->dashboard($workspace, $request->user()));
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
