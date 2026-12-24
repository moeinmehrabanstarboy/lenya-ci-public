<?php

namespace App\Console\Commands;

use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthLandingPage;
use App\Models\Growth\GrowthMediaAsset;
use App\Models\PlatformArticle;
use App\Services\PlatformAdmin\RecordRetentionRunStatus;
use App\Services\Storage\ServerUploadQuota;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class PruneGrowthMediaAssets extends Command
{
    protected $signature = 'growth:media-prune {--limit=100} {--dry-run : Inspect eligible assets without deleting files or records}';

    protected $description = 'Delete expired private Growth media assets and record the retention audit.';

    public function handle(
        ServerUploadQuota $uploadQuota,
        RecordRetentionRunStatus $runStatus,
    ): int {
        $limit = max(1, min(500, (int) $this->option('limit')));
        $dryRun = (bool) $this->option('dry-run');
        $runToken = $runStatus->start('growth_media_assets', $dryRun, null, $limit);
        $candidateCount = 0;
        $eligible = 0;
        $pruned = 0;

        try {
            $assetIds = GrowthMediaAsset::query()
                ->whereNotNull('retention_until')
                ->where('retention_until', '<=', now())
                ->orderBy('id')
                ->limit($limit)
                ->pluck('id');
            $candidateCount = $assetIds->count();

            if ($dryRun) {
                foreach ($assetIds as $assetId) {
                    $runStatus->heartbeat($runToken);
                    $asset = GrowthMediaAsset::query()->find($assetId);
                    if (! $asset
                        || $asset->retention_until === null
                        || $asset->retention_until->isFuture()
                        || ! $this->isPrivateMediaPath($asset)
                        || $this->hasPublishedReference($asset)) {
                        continue;
                    }

                    $eligible++;
                }

                $runStatus->complete($runToken, $candidateCount, $eligible, 0);
                $this->info("Dry run: {$eligible} of {$candidateCount} selected expired Growth media asset(s) are eligible for pruning; no files or records were deleted.");

                return self::SUCCESS;
            }

            foreach ($assetIds as $assetId) {
                $runStatus->heartbeat($runToken);

                DB::transaction(function () use ($assetId, &$pruned, &$eligible, $uploadQuota, $runStatus, $runToken): void {
                    $uploadQuota->lockForMutation();
                    $asset = GrowthMediaAsset::query()->lockForUpdate()->find($assetId);
                    if (! $asset || $asset->retention_until === null || $asset->retention_until->isFuture()) {
                        return;
                    }

                    if ($this->hasPublishedReference($asset)) {
                        $this->warn("Skipped asset {$asset->id}: it is referenced by a published landing page or an article.");

                        return;
                    }

                    if (! $this->isPrivateMediaPath($asset)) {
                        $this->warn("Skipped asset {$asset->id}: storage path is outside the private media directory.");

                        return;
                    }

                    $eligible++;
                    $runStatus->heartbeat($runToken);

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
                    $runStatus->heartbeat($runToken);
                }, 3);
            }

            $runStatus->complete($runToken, $candidateCount, $eligible, $pruned);
            $this->info("Pruned {$pruned} expired Growth media asset(s).");

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $runStatus->fail($runToken, $exception, $candidateCount, $eligible, $pruned);

            throw $exception;
        }
    }

    private function hasPublishedReference(GrowthMediaAsset $asset): bool
    {
        $isPublishedLandingPageReference = GrowthLandingPage::query()
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->get(['sections'])
            ->contains(fn (GrowthLandingPage $page): bool => collect($page->sections ?? [])
                ->contains(fn ($section): bool => is_array($section)
                    && isset($section['media_asset_id'])
                    && (int) $section['media_asset_id'] === (int) $asset->id
                ));

        $isCurrentArticleReference = Schema::hasTable('platform_articles')
            && Schema::hasColumn('platform_articles', 'cover_media_asset_id')
            && PlatformArticle::query()
                ->where(function ($query) use ($asset): void {
                    $query->where('cover_media_asset_id', $asset->id)
                        ->orWhere('body', 'like', '%/growth/media/'.$asset->id.'/published-preview%');
                })
                ->exists();

        $isRevisionReference = Schema::hasTable('platform_article_revision_media')
            && DB::table('platform_article_revision_media')
                ->where('media_asset_id', $asset->id)
                ->exists();

        return $isPublishedLandingPageReference || $isCurrentArticleReference || $isRevisionReference;
    }

    private function isPrivateMediaPath(GrowthMediaAsset $asset): bool
    {
        return $asset->disk === 'local'
            && str_starts_with((string) $asset->path, 'growth/media/');
    }
}
