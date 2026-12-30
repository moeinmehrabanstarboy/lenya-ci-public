<?php

namespace App\Http\Controllers\Workspaces\Operations;

use App\Http\Controllers\Controller;
use App\Services\Operations\SharedOperationsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UniversalScannerController extends Controller
{
    public function __construct(
        private readonly SharedOperationsService $operations,
    ) {}

    public function resolve(Request $request, int $workspace): JsonResponse
    {
        $data = $request->validate([
            'value' => ['required', 'string', 'max:512'],
            'format' => ['nullable', 'string', 'max:32'],
        ]);

        return response()->json(
            $this->operations->resolveProductBarcode(
                $workspace,
                $request->user(),
                $data['value'],
                $data['format'] ?? null,
            ),
        );
    }

    public function index(Request $request, int $workspace, int $product): JsonResponse
    {
        return response()->json([
            'barcodes' => $this->operations->productBarcodes(
                $workspace,
                $product,
                $request->user(),
            ),
        ]);
    }

    public function store(Request $request, int $workspace, int $product): JsonResponse
    {
        $data = $request->validate([
            'value' => ['required', 'string', 'max:512'],
            'format' => ['nullable', 'string', 'max:32'],
            'is_primary' => ['sometimes', 'boolean'],
            'idempotency_key' => ['required', 'string', 'regex:/^[A-Za-z0-9._:-]{16,100}$/'],
        ]);

        $id = $this->operations->addProductBarcode(
            $workspace,
            $product,
            $request->user(),
            $data,
        );

        return response()->json(['id' => $id], 201);
    }

    public function destroy(Request $request, int $workspace, int $product, int $barcode): JsonResponse
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'regex:/^[A-Za-z0-9._:-]{16,100}$/'],
        ]);

        $this->operations->removeProductBarcode(
            $workspace,
            $product,
            $barcode,
            $request->user(),
            $data['idempotency_key'],
        );

        return response()->json(['status' => 'removed']);
    }
}
