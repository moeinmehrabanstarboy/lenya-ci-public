<?php

namespace App\Console\Commands;

use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthMediaAsset;
use App\Models\Growth\GrowthLandingPage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PruneGrowthMediaAssets extends Command
{
    protected $signature = 'growth:media-prune {--limit=100}';

    protected $description = 'Delete expired private Growth media assets and record the retention audit.';

    public function handle(): int
    {
        $limit = max(1, min(500, (int) $this->option('limit')));
        $assetIds = GrowthMediaAsset::query()
            ->whereNotNull('retention_until')
            ->where('retention_until', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $pruned = 0;

        foreach ($assetIds as $assetId) {
            DB::transaction(function () use ($assetId, &$pruned): void {
                $asset = GrowthMediaAsset::query()->lockForUpdate()->find($assetId);
                if (! $asset || $asset->retention_until === null || $asset->retention_until->isFuture()) {
                    return;
                }

                $isPublishedReference = GrowthLandingPage::query()
                    ->where('status', 'published')
                    ->whereNotNull('published_at')
                    ->get(['sections'])
                    ->contains(fn (GrowthLandingPage $page): bool => collect($page->sections ?? [])
                        ->contains(fn ($section): bool =>
                            is_array($section)
                            && isset($section['media_asset_id'])
                            && (int) $section['media_asset_id'] === (int) $asset->id
                        ));

                if ($isPublishedReference) {
                    $this->warn("Skipped asset {$asset->id}: it is referenced by a published landing page.");

                    return;
                }

                if ($asset->disk !== 'local' || ! str_starts_with($asset->path, 'growth/media/')) {
                    $this->warn("Skipped asset {$asset->id}: storage path is outside the private media directory.");

                    return;
                }

                if (Storage::disk('local')->exists($asset->path)
                    && ! Storage::disk('local')->delete($asset->path)) {
                    $this->warn("Skipped asset {$asset->id}: file deletion failed.");

                    return;
                }

                GrowthAuditLog::query()->create([
                    'actor_id' => null,
                    'action' => 'media.asset_pruned',
                    'subject_type' => GrowthMediaAsset::class,
                    'subject_id' => $asset->id,
                    'before' => [
                        'sha256' => $asset->sha256,
                        'size_bytes' => $asset->size_bytes,
                        'retention_until' => $asset->retention_until->toIso8601String(),
                    ],
                    'after' => ['reason' => 'retention_expired'],
                ]);

                $asset->delete();
                $pruned++;
            }, 3);
        }

        $this->info("Pruned {$pruned} expired Growth media asset(s).");

        return self::SUCCESS;
    }
} 
