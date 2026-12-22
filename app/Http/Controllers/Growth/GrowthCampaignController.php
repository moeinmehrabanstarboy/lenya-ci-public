<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthCampaign;
use App\Models\Growth\GrowthCampaignSpend;
use App\Models\Growth\GrowthCampaignSpendReceipt;
use App\Models\Growth\GrowthCampaignSpendReversal;
use App\Models\Growth\GrowthIndustry;
use App\Services\Growth\PlatformAdminAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GrowthCampaignController extends Controller
{
    public function index(): InertiaResponse
    {
        return Inertia::render('admin/growth/campaigns/index', [
            'campaigns' => GrowthCampaign::query()
                ->with('industry:id,name_fa')
                ->with(['spends' => fn ($query) => $query
                    ->latest()
                    ->limit(10)
                    ->withSum('reversals as reversed_minor', 'amount_minor')
                    ->with(['receipts:id,campaign_spend_id,original_name,mime_type,size_bytes,description,created_at'])])
                ->withCount(['leads', 'trackingEvents', 'conversions'])
                ->withSum('spends as gross_spend_minor', 'amount_minor')
                ->withSum('spendReversals as reversed_spend_minor', 'amount_minor')
                ->latest()
                ->paginate(15)
                ->withQueryString()
                ->through(fn (GrowthCampaign $campaign): array => [
                    'id' => $campaign->id,
                    'name' => $campaign->name,
                    'slug' => $campaign->slug,
                    'industry' => $campaign->industry?->name_fa,
                    'channel' => $campaign->channel,
                    'objective' => $campaign->objective,
                    'status' => $campaign->status,
                    'budget_minor' => $campaign->budget_minor,
                    'gross_spend_minor' => (int) ($campaign->gross_spend_minor ?? 0),
                    'reversed_spend_minor' => (int) ($campaign->reversed_spend_minor ?? 0),
                    'actual_spend_minor' => max(0, (int) ($campaign->gross_spend_minor ?? 0) - (int) ($campaign->reversed_spend_minor ?? 0)),
                    'spends' => $campaign->spends->map(fn (GrowthCampaignSpend $spend): array => [
                        'id' => $spend->id,
                        'amount_minor' => (int) $spend->amount_minor,
                        'currency' => $spend->currency,
                        'spent_at' => $spend->spent_at?->toIso8601String(),
                        'description' => $spend->description,
                        'reference' => $spend->reference,
                        'reversed_minor' => (int) ($spend->reversed_minor ?? 0),
                        'remaining_minor' => max(0, (int) $spend->amount_minor - (int) ($spend->reversed_minor ?? 0)),
                        'receipts' => $spend->receipts->map(fn (GrowthCampaignSpendReceipt $receipt): array => [
                            'id' => $receipt->id,
                            'original_name' => $receipt->original_name,
                            'mime_type' => $receipt->mime_type,
                            'size_bytes' => (int) $receipt->size_bytes,
                            'description' => $receipt->description,
                            'created_at' => $receipt->created_at?->toIso8601String(),
                            'download_url' => '/admin/growth/campaigns/'.$campaign->id.'/spends/'.$spend->id.'/receipts/'.$receipt->id.'/download',
                        ])->all(),
                    ])->all(),
                    'currency' => $campaign->currency,
                    'leads_count' => $campaign->leads_count,
                    'events_count' => $campaign->tracking_events_count,
                    'conversions_count' => $campaign->conversions_count,
                    'starts_at' => $campaign->starts_at?->toDateString(),
                    'ends_at' => $campaign->ends_at?->toDateString(),
                ]),
            'industries' => GrowthIndustry::query()->orderBy('sort_order')->get(['id', 'name_fa']),
        ]);
    }

    public function store(Request $request, PlatformAdminAuthorization $platformAdmins): RedirectResponse
    {
        $platformAdmins->assertEnabled($request->user());
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:180'],
            'industry_id' => ['nullable', 'integer', 'exists:growth_industries,id'],
            'objective' => ['required', 'string', 'max:80'],
            'channel' => ['required', 'string', 'max:80'],
            'budget_minor' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'currency' => ['required', 'string', 'size:3'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'utm_source' => ['nullable', 'string', 'max:120'],
            'utm_medium' => ['nullable', 'string', 'max:120'],
            'utm_campaign' => ['nullable', 'string', 'max:180'],
            'utm_term' => ['nullable', 'string', 'max:180'],
            'utm_content' => ['nullable', 'string', 'max:180'],
        ]);

        $slug = Str::slug($validated['name']);
        if ($slug === '') {
            $slug = 'campaign';
        }
        $baseSlug = $slug;
        $suffix = 2;
        while (GrowthCampaign::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        $actorId = (int) $request->user()->getAuthIdentifier();
        DB::transaction(function () use ($request, $validated, $slug, $platformAdmins, $actorId): void {
            $platformAdmins->assertEnabled($actorId, true);
            $campaign = GrowthCampaign::query()->create([
                ...$validated,
                'slug' => $slug,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'campaign.created',
                'subject_type' => GrowthCampaign::class,
                'subject_id' => $campaign->id,
                'after' => ['name' => $campaign->name, 'status' => $campaign->status],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'کمپین ایجاد شد و در وضعیت پیش‌نویس قرار گرفت.');
    }

    public function recordSpend(Request $request, GrowthCampaign $campaign, PlatformAdminAuthorization $platformAdmins): RedirectResponse
    {
        $platformAdmins->assertEnabled($request->user());
        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'spent_at' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:500'],
            'reference' => ['nullable', 'string', 'max:160'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();
        DB::transaction(function () use ($request, $campaign, $validated, $platformAdmins, $actorId): void {
            $platformAdmins->assertEnabled($actorId, true);
            $locked = GrowthCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
            $existing = GrowthCampaignSpend::query()
                ->where('idempotency_key', $validated['idempotency_key'])
                ->first();

            if ($existing) {
                abort_unless(
                    (int) $existing->campaign_id === (int) $locked->id
                    && (int) $existing->amount_minor === (int) $validated['amount_minor']
                    && $existing->spent_at?->toDateString() === substr((string) $validated['spent_at'], 0, 10)
                    && $existing->description === ($validated['description'] ?? null)
                    && $existing->reference === ($validated['reference'] ?? null),
                    409,
                );

                return;
            }

            $spend = $locked->spends()->create([
                'amount_minor' => $validated['amount_minor'],
                'currency' => $locked->currency,
                'spent_at' => $validated['spent_at'],
                'description' => $validated['description'] ?? null,
                'reference' => $validated['reference'] ?? null,
                'idempotency_key' => $validated['idempotency_key'],
                'recorded_by' => $request->user()->id,
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'campaign.spend_recorded',
                'subject_type' => GrowthCampaignSpend::class,
                'subject_id' => $spend->id,
                'after' => [
                    'campaign_id' => $locked->id,
                    'amount_minor' => $spend->amount_minor,
                    'currency' => $spend->currency,
                    'spent_at' => $spend->spent_at?->toIso8601String(),
                    'reference' => $spend->reference,
                ],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'هزینه کمپین ثبت شد.');
    }

    public function uploadSpendReceipt(Request $request, GrowthCampaign $campaign, GrowthCampaignSpend $spend, PlatformAdminAuthorization $platformAdmins): RedirectResponse
    {
        $platformAdmins->assertEnabled($request->user());
        $validated = $request->validate([
            'receipt' => [
                'required',
                'file',
                'max:10240',
                'mimes:pdf,jpg,jpeg,png',
                'mimetypes:application/pdf,image/jpeg,image/png',
            ],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $file = $request->file('receipt');
        $mimeType = (string) $file->getMimeType();
        $extension = match ($mimeType) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => abort(422, 'The uploaded receipt type is not supported.'),
        };

        GrowthCampaignSpend::query()
            ->where('campaign_id', $campaign->id)
            ->whereKey($spend->id)
            ->firstOrFail();

        $storedPath = Storage::disk('local')->putFileAs(
            'growth/receipts/'.$campaign->id.'/'.$spend->id,
            $file,
            Str::uuid().'.'.$extension,
        );

        abort_unless(is_string($storedPath), 500, 'The receipt could not be stored.');

        $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $originalName = mb_substr($originalName !== '' ? $originalName : 'receipt.'.$extension, 0, 255);
        $sha256 = hash_file('sha256', $file->getRealPath());

        if (is_string($sha256) === false) {
            Storage::disk('local')->delete($storedPath);
            abort(500, 'The uploaded receipt could not be verified.');
        }

        try {
            $actorId = (int) $request->user()->getAuthIdentifier();
            DB::transaction(function () use ($request, $campaign, $spend, $file, $validated, $mimeType, $storedPath, $originalName, $sha256, $platformAdmins, $actorId): void {
                $platformAdmins->assertEnabled($actorId, true);
                $lockedSpend = GrowthCampaignSpend::query()
                    ->where('campaign_id', $campaign->id)
                    ->whereKey($spend->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $receipt = $lockedSpend->receipts()->create([
                    'original_name' => $originalName,
                    'stored_path' => $storedPath,
                    'mime_type' => $mimeType,
                    'size_bytes' => (int) $file->getSize(),
                    'sha256' => $sha256,
                    'description' => $validated['description'] ?? null,
                    'uploaded_by' => $request->user()->id,
                ]);

                GrowthAuditLog::query()->create([
                    'actor_id' => $request->user()->id,
                    'action' => 'campaign.spend_receipt_uploaded',
                    'subject_type' => GrowthCampaignSpendReceipt::class,
                    'subject_id' => $receipt->id,
                    'after' => [
                        'campaign_id' => $campaign->id,
                        'spend_id' => $lockedSpend->id,
                        'mime_type' => $receipt->mime_type,
                        'size_bytes' => $receipt->size_bytes,
                        'sha256' => $receipt->sha256,
                    ],
                    'ip_address' => $request->ip(),
                    'request_id' => $request->header('X-Request-Id'),
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($storedPath);

            throw $exception;
        }

        return back()->with('success', 'رسید به‌صورت خصوصی ذخیره شد.');
    }

    public function downloadSpendReceipt(
        GrowthCampaign $campaign,
        GrowthCampaignSpend $spend,
        GrowthCampaignSpendReceipt $receipt,
    ): StreamedResponse {
        $storedReceipt = GrowthCampaignSpendReceipt::query()
            ->whereKey($receipt->id)
            ->where('campaign_spend_id', $spend->id)
            ->whereHas('spend', fn ($query) => $query->where('campaign_id', $campaign->id))
            ->firstOrFail();

        $disk = Storage::disk('local');
        abort_unless($disk->exists($storedReceipt->stored_path), 404);

        $response = $disk->download($storedReceipt->stored_path, $storedReceipt->original_name, [
            'Content-Type' => $storedReceipt->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function reverseSpend(Request $request, GrowthCampaign $campaign, GrowthCampaignSpend $spend, PlatformAdminAuthorization $platformAdmins): RedirectResponse
    {
        $platformAdmins->assertEnabled($request->user());
        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'reference' => ['nullable', 'string', 'max:160'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();
        DB::transaction(function () use ($request, $campaign, $spend, $validated, $platformAdmins, $actorId): void {
            $platformAdmins->assertEnabled($actorId, true);
            $lockedSpend = GrowthCampaignSpend::query()
                ->where('campaign_id', $campaign->id)
                ->whereKey($spend->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = GrowthCampaignSpendReversal::query()
                ->where('idempotency_key', $validated['idempotency_key'])
                ->first();

            if ($existing) {
                abort_unless(
                    (int) $existing->campaign_spend_id === (int) $lockedSpend->id
                    && (int) $existing->amount_minor === (int) $validated['amount_minor']
                    && $existing->reason === $validated['reason']
                    && $existing->reference === ($validated['reference'] ?? null),
                    409,
                );

                return;
            }

            $reversedMinor = (int) $lockedSpend->reversals()->sum('amount_minor');
            $remainingMinor = (int) $lockedSpend->amount_minor - $reversedMinor;
            abort_if((int) $validated['amount_minor'] > $remainingMinor, 422, 'The reversal exceeds the remaining spend amount.');

            $reversal = $lockedSpend->reversals()->create([
                'amount_minor' => $validated['amount_minor'],
                'currency' => $lockedSpend->currency,
                'reason' => $validated['reason'],
                'reference' => $validated['reference'] ?? null,
                'idempotency_key' => $validated['idempotency_key'],
                'recorded_by' => $request->user()->id,
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'campaign.spend_reversed',
                'subject_type' => GrowthCampaignSpendReversal::class,
                'subject_id' => $reversal->id,
                'before' => [
                    'spend_id' => $lockedSpend->id,
                    'remaining_minor' => $remainingMinor,
                ],
                'after' => [
                    'spend_id' => $lockedSpend->id,
                    'amount_minor' => $reversal->amount_minor,
                    'currency' => $reversal->currency,
                    'remaining_minor' => $remainingMinor - $reversal->amount_minor,
                    'reference' => $reversal->reference,
                ],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'اصلاح هزینه کمپین ثبت شد.');
    }

    public function updateStatus(Request $request, GrowthCampaign $campaign, PlatformAdminAuthorization $platformAdmins): RedirectResponse
    {
        $platformAdmins->assertEnabled($request->user());
        $validated = $request->validate([
            'status' => ['required', Rule::in(['draft', 'active', 'paused', 'completed', 'archived'])],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();
        DB::transaction(function () use ($request, $campaign, $validated, $platformAdmins, $actorId): void {
            $platformAdmins->assertEnabled($actorId, true);
            $locked = GrowthCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
            $previous = $locked->status;
            $locked->update(['status' => $validated['status']]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'campaign.status_changed',
                'subject_type' => GrowthCampaign::class,
                'subject_id' => $locked->id,
                'before' => ['status' => $previous],
                'after' => ['status' => $locked->status],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'وضعیت کمپین به‌روزرسانی شد.');
    }
}
