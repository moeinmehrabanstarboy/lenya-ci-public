<?php

namespace App\Services\DataExchange;

use App\Models\User;
use App\Models\Workspace;

final class ReadWorkspaceDataExchangeStatus
{
    private const DEFAULT_LIMIT = 10;

    private const MAX_LIMIT = 10;

    public function __construct(
        private readonly DataImportService $imports,
        private readonly DataExportService $exports,
    ) {}

    /**
     * Read the latest bounded import/export status. Existing dashboards enforce
     * membership, WorkspaceWideAccess, operations.view, finance visibility and
     * branch-level export filtering. The returned DTO deliberately excludes
     * file names/paths, source data, column mappings, error details and IDs.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function execute(Workspace $workspace, User $actor, array $filters = []): array
    {
        $limit = isset($filters['limit'])
            ? max(1, min(self::MAX_LIMIT, (int) $filters['limit']))
            : self::DEFAULT_LIMIT;

        $workspaceId = (int) $workspace->getKey();

        // Reuse the normal dashboard authorization rather than creating a
        // second, potentially divergent permission implementation.
        $importDashboard = $this->imports->dashboard($workspaceId, $actor);
        $exportDashboard = $this->exports->dashboard($workspaceId, $actor);

        $importPage = $importDashboard['imports'];
        $exportPage = $exportDashboard['exports'];

        $recentImports = $importPage->getCollection()
            ->take($limit)
            ->map(static fn (object $row): array => [
                'resource' => mb_substr((string) ($row->resource_key ?? ''), 0, 80, 'UTF-8'),
                'format' => mb_substr((string) ($row->format ?? ''), 0, 12, 'UTF-8'),
                'status' => mb_substr((string) ($row->status ?? ''), 0, 32, 'UTF-8'),
                'rows_total' => max(0, (int) ($row->rows_total ?? 0)),
                'rows_valid' => max(0, (int) ($row->rows_valid ?? 0)),
                'rows_imported' => max(0, (int) ($row->rows_imported ?? 0)),
                'rows_rejected' => max(0, (int) ($row->rows_rejected ?? 0)),
                'rows_skipped' => max(0, (int) ($row->rows_skipped ?? 0)),
                'created_at' => self::timestamp($row->created_at ?? null),
                'completed_at' => self::timestamp($row->completed_at ?? null),
            ])
            ->values()
            ->all();

        $recentExports = $exportPage->getCollection()
            ->take($limit)
            ->map(static fn (object $row): array => [
                'resource' => mb_substr((string) ($row->resource_key ?? ''), 0, 80, 'UTF-8'),
                'format' => mb_substr((string) ($row->format ?? ''), 0, 12, 'UTF-8'),
                'status' => mb_substr((string) ($row->status ?? ''), 0, 32, 'UTF-8'),
                'rows_exported' => max(0, (int) ($row->rows_exported ?? 0)),
                'created_at' => self::timestamp($row->created_at ?? null),
                'completed_at' => self::timestamp($row->completed_at ?? null),
            ])
            ->values()
            ->all();

        return [
            'workspace_name' => mb_substr(
                (string) ($importDashboard['workspace']['name'] ?? $workspace->name),
                0,
                180,
                'UTF-8',
            ),
            'imports_total' => (int) $importPage->total(),
            'imports_returned' => count($recentImports),
            'imports_truncated' => $importPage->total() > count($recentImports),
            'imports' => $recentImports,
            'exports_total' => (int) $exportPage->total(),
            'exports_returned' => count($recentExports),
            'exports_truncated' => $exportPage->total() > count($recentExports),
            'exports' => $recentExports,
        ];
    }

    private static function timestamp(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        return mb_substr(trim((string) ($value ?? '')), 0, 40, 'UTF-8');
    }
}
