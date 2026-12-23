<?php

namespace App\Http\Controllers;

use App\Services\Search\UnifiedSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class UnifiedSearchController extends Controller
{
    public function __construct(private readonly UnifiedSearchService $search) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $query = trim((string) ($validated['q'] ?? ''));

        if (mb_strlen($query, 'UTF-8') < 2) {
            return response()->json([
                'query' => $query,
                'results' => [],
                'total' => 0,
            ]);
        }

        $results = $this->search->search($request->user(), $query);

        return response()->json([
            'query' => $query,
            'results' => $results,
            'total' => count($results),
        ]);
    }
}
