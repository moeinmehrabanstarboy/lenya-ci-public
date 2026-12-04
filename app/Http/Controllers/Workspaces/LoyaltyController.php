<?php

namespace App\Http\Controllers\Workspaces;

use App\Http\Controllers\Controller;
use App\Services\Loyalty\LoyaltyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class LoyaltyController extends Controller
{
    public function __construct(private readonly LoyaltyService $loyalty) {}

    public function index(Request $request, int $workspace): Response
    {
        return Inertia::render('workspaces/loyalty/index', $this->loyalty->dashboard($workspace, $request->user()));
    }

    public function configure(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'points_per_base_amount' => ['required', 'integer', 'min:1', 'max:100000'],
            'base_amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'point_value_amount' => ['nullable', 'numeric', 'gte:0', 'max:999999999999'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'points_expire_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'is_active' => ['required', 'boolean'],
        ]);

        $this->loyalty->configureProgram($workspace, $request->user(), $data);

        return back()->with('success', 'تنظیمات باشگاه مشتریان ذخیره شد.');
    }

    public function storeTier(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:100'],
            'minimum_points' => ['required', 'integer', 'min:0'],
            'minimum_lifetime_spend' => ['nullable', 'numeric', 'gte:0', 'max:999999999999'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'benefits' => ['nullable', 'array', 'max:20'],
            'benefits.*' => ['string', 'max:160'],
            'is_active' => ['required', 'boolean'],
        ]);

        $this->loyalty->storeTier($workspace, $request->user(), $data);

        return back()->with('success', 'سطح وفاداری ایجاد شد.');
    }

    public function enroll(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate(['party_id' => ['required', 'integer', 'min:1']]);
        $this->loyalty->enroll($workspace, (int) $data['party_id'], $request->user());

        return back()->with('success', 'عضویت مشتری در باشگاه ثبت شد.');
    }
}
