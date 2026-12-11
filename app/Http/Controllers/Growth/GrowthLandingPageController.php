<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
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

        $experiments = GrowthExperiment::query()\n            ->where('landing_page_id', $page->id)\n            ->where('status', 'running')\n            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))\n            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))\n            ->pluck('slug');\n        $campaign = GrowthCampaign::query()\n            ->where('slug', request()->query('utm_campaign'))\n            ->where('status', 'active')\n            ->value('id');\n\n        return view('growth.landing-page', [
            'page' => $page,
            'industry' => $page->industry,\n            'experiments' => $experiments,\n            'campaignId' => $campaign,
        ]);
    }
}
