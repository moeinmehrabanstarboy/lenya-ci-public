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

        return view('growth.landing-page', [
            'page' => $page,
            'industry' => $page->industry,
        ]);
    }
}
