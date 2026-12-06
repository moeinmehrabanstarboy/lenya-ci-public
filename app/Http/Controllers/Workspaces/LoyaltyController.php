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

    public function setMembershipStatus(Request $request, int $workspace, int $membership): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $this->loyalty->setMembershipStatus(
            $workspace,
            $membership,
            $request->user(),
            $data['status'],
        );

        return back()->with(
            'success',
            $data['status'] === 'active' ? 'عضویت مشتری دوباره فعال شد.' : 'عضویت مشتری غیرفعال شد.',
        );
    }

    public function storeReward(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'points_cost' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'discount_amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['required', 'boolean'],
        ]);

        $this->loyalty->storeReward($workspace, $request->user(), $data);

        return back()->with('success', 'پاداش باشگاه مشتریان ایجاد شد.');
    }

    public function setRewardStatus(Request $request, int $workspace, int $reward): RedirectResponse
    {
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $this->loyalty->setRewardActive(
            $workspace,
            $reward,
            $request->user(),
            (bool) $data['is_active'],
        );

        return back()->with(
            'success',
            $data['is_active'] ? 'پاداش فعال شد.' : 'پاداش غیرفعال شد.',
        );
    }

    public function storeCampaign(Request $request, int $workspace): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:2000'],
            'bonus_points' => ['required', 'integer', 'min:1', 'max:1000000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'audience' => ['nullable', 'array'],
            'audience.tier_ids' => ['nullable', 'array', 'max:100'],
            'audience.tier_ids.*' => ['required', 'integer', 'min:1'],
            'audience.minimum_lifetime_spend' => ['nullable', 'numeric', 'gte:0', 'max:999999999999'],
            'audience.minimum_points_balance' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ]);

        $this->loyalty->storeCampaign($workspace, $request->user(), $data);

        return back()->with('success', 'کمپین در وضعیت پیش‌نویس ثبت شد.');
    }

    public function activateCampaign(Request $request, int $workspace, int $campaign): RedirectResponse
    {
        $this->loyalty->activateCampaign($workspace, $campaign, $request->user());

        return back()->with('success', 'کمپین فعال شد و اعطای امتیاز در صف قرار گرفت.');
    }

    public function cancelCampaign(Request $request, int $workspace, int $campaign): RedirectResponse
    {
        $this->loyalty->cancelCampaign($workspace, $campaign, $request->user());

        return back()->with('success', 'کمپین لغو شد؛ Worker صدور امتیاز ادامه نمی‌دهد.');
    }

    public function member(Request $request, int $workspace, int $membership): Response
    {
        return Inertia::render('workspaces/loyalty/member', $this->loyalty->memberDetails($workspace, $membership, $request->user()));
    }

    public function redeemReward(Request $request, int $workspace, int $sale): RedirectResponse
    {
        $data = $request->validate([
            'reward_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:120', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $this->loyalty->redeemForSale(
            $workspace,
            $sale,
            $request->user(),
            1,
            $data['idempotency_key'],
            (int) $data['reward_id'],
        );

        return back()->with('success', 'پاداش روی سفارش اعمال شد.');
    }
}
