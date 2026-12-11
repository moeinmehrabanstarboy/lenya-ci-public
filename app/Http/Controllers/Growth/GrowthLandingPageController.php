<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthExperiment;
use App\Models\Growth\GrowthLandingPage;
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
        ]);
    }
}
