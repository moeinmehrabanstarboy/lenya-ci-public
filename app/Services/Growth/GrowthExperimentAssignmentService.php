<?php

namespace App\Services\Growth;

use App\Models\Growth\GrowthExperiment;
use App\Models\Growth\GrowthExperimentAssignment;
use App\Models\Growth\GrowthExperimentVariant;
use Illuminate\Support\Facades\DB;

class GrowthExperimentAssignmentService
{
    public function assign(string $slug, string $visitorKey): ?GrowthExperimentVariant
    {
        $visitorHash = hash_hmac('sha256', $visitorKey, (string) config('app.key'));

        return DB::transaction(function () use ($slug, $visitorHash): ?GrowthExperimentVariant {
            $experiment = GrowthExperiment::query()
                ->with('variants')
                ->where('slug', $slug)
                ->where('status', 'running')
                ->lockForUpdate()
                ->first();

            if (! $experiment
                || ($experiment->starts_at && $experiment->starts_at->isFuture())
                || ($experiment->ends_at && $experiment->ends_at->isPast())) {
                return null;
            }

            $existing = GrowthExperimentAssignment::query()
                ->with('variant')
                ->where('experiment_id', $experiment->id)
                ->where('visitor_key', $visitorHash)
                ->first();

            if ($existing) {
                return $existing->variant;
            }

            $variants = $experiment->variants->sortBy('id')->values();
            $totalWeight = (int) $variants->sum('allocation_basis_points');

            if ($variants->isEmpty() || $totalWeight < 1 || $experiment->traffic_allocation < 1) {
                return null;
            }

            $bucket = hexdec(substr(hash('sha256', $experiment->id.':'.$visitorHash), 0, 8)) % 10000;
            if ($bucket >= min(10000, $experiment->traffic_allocation)) {
                return null;
            }

            $variantBucket = hexdec(substr(hash('sha256', 'variant:'.$experiment->id.':'.$visitorHash), 0, 8)) % $totalWeight;
            $cursor = 0;
            $selected = $variants->last();

            foreach ($variants as $variant) {
                $cursor += $variant->allocation_basis_points;
                if ($variantBucket < $cursor) {
                    $selected = $variant;
                    break;
                }
            }

            GrowthExperimentAssignment::query()->create([
                'experiment_id' => $experiment->id,
                'variant_id' => $selected->id,
                'visitor_key' => $visitorHash,
                'assigned_at' => now(),
            ]);

            return $selected;
        }, attempts: 3);
    }
}
