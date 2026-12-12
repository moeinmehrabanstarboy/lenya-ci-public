<?php

namespace App\\Http\\Controllers\\Growth;

use App\\Http\\Controllers\\Controller;
use App\\Models\\Growth\\GrowthAuditLog;
use App\\Models\\Growth\\GrowthCampaign;
use App\\Models\\Growth\\GrowthLead;
use App\\Models\\Growth\\GrowthLeadActivity;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;

class GrowthLeadSubmissionController extends Controller
{
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        // Honeypot field: bots are silently rejected without creating a lead.
        if (filled($request->input('website'))) {
            return $this->successResponse($request);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'email' => ['nullable', 'email:rfc', 'max:190', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+() .-]{7,40}$/', 'required_without:email'],
            'company' => ['nullable', 'string', 'max:180'],
            'industry_id' => ['required', 'integer', 'exists:growth_industries,id'],
            'campaign' => ['nullable', 'string', 'max:180'],
            'message' => ['nullable', 'string', 'max:3000'],
        ]);

        $campaignSlug = $validated['campaign'] ?? $request->query('utm_campaign');
        $campaign = is_string($campaignSlug) && $campaignSlug !== ''
            ? GrowthCampaign::query()
                ->where('status', 'active')
                ->where(fn ($query) => $query->where('slug', $campaignSlug)->orWhere('utm_campaign', $campaignSlug))
                ->first()
            : null;

        DB::transaction(function () use ($validated, $campaign, $request): GrowthLead {
            $lead = GrowthLead::query()->create([
                'industry_id' => $validated['industry_id'],
                'campaign_id' => $campaign?->id,
                'name' => $validated['name'],
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'company' => $validated['company'] ?? null,
                'source' => 'landing_page',
                'stage' => 'new',
                'status' => 'open',
                'attribution' => [
                    'utm_source' => $request->query('utm_source'),
                    'utm_medium' => $request->query('utm_medium'),
                    'utm_campaign' => $request->query('utm_campaign'),
                    'landing_path' => $request->path(),
                ],
            ]);

            GrowthLeadActivity::query()->create([
                'lead_id' => $lead->id,
                'type' => 'created',
                'description' => 'سرنخ از صفحه معرفی صنعت ثبت شد.',
            ]);

            if (filled($validated['message'] ?? null)) {
                $lead->notes()->create(['body' => $validated['message']]);
            }

            GrowthAuditLog::query()->create([
                'action' => 'lead.created.public',
                'subject_type' => GrowthLead::class,
                'subject_id' => $lead->id,
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);

            return $lead;
        });

        return $this->successResponse($request);
    }

    private function successResponse(Request $request): JsonResponse|RedirectResponse
    {
        $payload = [
            'success' => true,
            'title' => 'سپاس از اعتمادتان',
            'message' => 'درخواست شما با موفقیت ثبت شد.',
            'detail' => 'از اینکه برای آشنایی با راهکارهای لنیا وقت گذاشتید، سپاسگزاریم. اطلاعات شما دریافت شد و برای ادامه گفت‌وگو از راه ارتباطی ثبت‌شده با شما در تماس خواهیم بود.',
        ];

        if ($request->expectsJson()) {
            return response()->json($payload, 201);
        }

        $response = back()->with('success', $payload['message']);
        $response->setTargetUrl($response->getTargetUrl().'#request-demo');

        return $response;
    }
}
