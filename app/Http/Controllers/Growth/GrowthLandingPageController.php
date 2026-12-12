<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthExperiment;
use App\Models\Growth\GrowthLandingPage;
use App\Models\Growth\GrowthMediaAsset;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class GrowthLandingPageController extends Controller
{
    public function __invoke(string $slug): View
    {
        $page = GrowthLandingPage::query()
            ->with('industry')
            ->where('slug', $slug)
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->first();

        if (! $page) {
            throw new NotFoundHttpException;
        }

        $experiments = GrowthExperiment::query()
            ->where('landing_page_id', $page->id)
            ->where('status', 'running')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->pluck('slug');

        $mediaIds = collect($page->sections ?? [])
            ->pluck('media_asset_id')
            ->filter(fn ($id): bool => is_numeric($id) && (int) $id > 0)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $publicMedia = GrowthMediaAsset::query()
            ->whereIn('id', $mediaIds)
            ->where('disk', 'local')
            ->whereIn('mime_type', ['image/jpeg', 'image/png', 'image/webp'])
            ->get()
            ->filter(function (GrowthMediaAsset $asset): bool {
                return str_starts_with($asset->path, 'growth/media/')
                    && Storage::disk('local')->exists($asset->path);
            });

        $publicMediaUrls = $publicMedia->mapWithKeys(fn (GrowthMediaAsset $asset): array => [
            $asset->id => route('growth.media.public', ['asset' => $asset->id]),
        ])->all();

        $publicMediaAltTexts = $publicMedia->mapWithKeys(fn (GrowthMediaAsset $asset): array => [
            $asset->id => $asset->alt_text ?: $asset->original_name,
        ])->all();

        $campaignSlug = request()->query('utm_campaign');
        $campaign = is_string($campaignSlug) && $campaignSlug !== ''
            ? GrowthCampaign::query()
                ->where('status', 'active')
                ->where(fn ($query) => $query->where('slug', $campaignSlug)->orWhere('utm_campaign', $campaignSlug))
                ->first(['id', 'slug'])
            : null;

        return view('growth.landing-page', [
            'page' => $page,
            'industry' => $page->industry,
            'experiments' => $experiments,
            'campaignId' => $campaign?->id,
            'campaignSlug' => $campaign?->slug,
            'publicMediaUrls' => $publicMediaUrls,
            'publicMediaAltTexts' => $publicMediaAltTexts,
        ]);
    }
}
