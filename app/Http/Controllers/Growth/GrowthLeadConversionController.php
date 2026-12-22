<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthConversion;
use App\Models\Growth\GrowthConversionReversal;
use App\Models\Growth\GrowthLead;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GrowthLeadConversionController extends Controller
{
    public function store(Request $request, GrowthLead $lead): RedirectResponse
    {
        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'converted_at' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:160'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        try {
            $actorId = (int) $request->user()->getAuthIdentifier();

            DB::transaction(function () use ($request, $lead, $validated, $actorId): void {
                app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
                $lockedLead = GrowthLead::query()->lockForUpdate()->findOrFail($lead->id);
                $existing = GrowthConversion::query()->where('idempotency_key', $validated['idempotency_key'])->first();
                if ($existing) {
                    abort_unless($this->matchesExistingConversion($existing, $lockedLead, $validated), 409);

                    return;
                }

                $conversion = GrowthConversion::query()->create([
                    'lead_id' => $lockedLead->id,
                    'campaign_id' => $lockedLead->campaign_id,
                    'conversion_type' => 'paid',
                    'value_minor' => $validated['amount_minor'],
                    'currency' => $validated['currency'],
                    'converted_at' => $validated['converted_at'],
                    'reference' => $validated['reference'] ?? null,
                    'idempotency_key' => $validated['idempotency_key'],
                    'recorded_by' => $request->user()->id,
                    'attribution' => [
                        ...($lockedLead->attribution ?? []),
                        'recording_method' => 'manual_growth_crm',
                        'lead_source' => $lockedLead->source,
                        'industry_id' => $lockedLead->industry_id,
                        'campaign_id' => $lockedLead->campaign_id,
                    ],
                ]);

                if ($lockedLead->stage !== 'won') {
                    $previousStage = $lockedLead->stage;
                    $previousFollowUp = $lockedLead->next_follow_up_at?->toIso8601String();
                    $lockedLead->forceFill([
                        'stage' => 'won',
                        'status' => 'won',
                        'won_at' => $lockedLead->won_at ?? CarbonImmutable::parse($validated['converted_at']),
                        'lost_at' => null,
                        'lost_reason' => null,
                        'next_follow_up_at' => null,
                    ])->save();

                    $lockedLead->activities()->create([
                        'actor_id' => $request->user()->id,
                        'type' => 'stage_changed',
                        'from_stage' => $previousStage,
                        'to_stage' => 'won',
                        'description' => 'پس از ثبت پرداخت واقعی، سرنخ به مشتری موفق تبدیل شد.',
                        'metadata' => ['conversion_id' => $conversion->id, 'cleared_follow_up_at' => $previousFollowUp],
                    ]);
                }

                $lockedLead->activities()->create([
                    'actor_id' => $request->user()->id,
                    'type' => 'paid_conversion_recorded',
                    'description' => 'پرداخت واقعی مشتری در دفتر مالی رشد ثبت شد.',
                    'metadata' => [
                        'conversion_id' => $conversion->id,
                        'amount_minor' => (int) $conversion->value_minor,
                        'currency' => $conversion->currency,
                        'reference' => $conversion->reference,
                    ],
                ]);

                GrowthAuditLog::query()->create([
                    'actor_id' => $request->user()->id,
                    'action' => 'conversion.paid_recorded',
                    'subject_type' => GrowthConversion::class,
                    'subject_id' => $conversion->id,
                    'after' => [
                        'lead_id' => $lockedLead->id,
                        'campaign_id' => $lockedLead->campaign_id,
                        'amount_minor' => (int) $conversion->value_minor,
                        'currency' => $conversion->currency,
                        'converted_at' => $conversion->converted_at?->toIso8601String(),
                        'reference' => $conversion->reference,
                    ],
                    'ip_address' => $request->ip(),
                    'request_id' => $request->header('X-Request-Id'),
                ]);
            });
        } catch (QueryException $exception) {
            $existing = GrowthConversion::query()->where('idempotency_key', $validated['idempotency_key'])->first();
            if (empty($existing)) {
                throw $exception;
            }
            abort_unless($this->matchesExistingConversion($existing, $lead, $validated), 409);
        }

        return back()->with('success', 'پرداخت واقعی مشتری ثبت شد.');
    }

    public function reverse(Request $request, GrowthLead $lead, GrowthConversion $conversion): RedirectResponse
    {
        $validated = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'reference' => ['nullable', 'string', 'max:160'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        try {
            $actorId = (int) $request->user()->getAuthIdentifier();

            DB::transaction(function () use ($request, $lead, $conversion, $validated, $actorId): void {
                app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
                $lockedLead = GrowthLead::query()->lockForUpdate()->findOrFail($lead->id);
                $lockedConversion = GrowthConversion::query()
                    ->where('lead_id', $lockedLead->id)
                    ->whereKey($conversion->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $existing = GrowthConversionReversal::query()->where('idempotency_key', $validated['idempotency_key'])->first();
                if ($existing) {
                    abort_unless(
                        (int) $existing->growth_conversion_id === (int) $lockedConversion->id
                        && (int) $existing->amount_minor === (int) $validated['amount_minor']
                        && $existing->reason === $validated['reason']
                        && $existing->reference === ($validated['reference'] ?? null),
                        409,
                    );

                    return;
                }

                $reversedMinor = (int) $lockedConversion->reversals()->sum('amount_minor');
                $remainingMinor = (int) $lockedConversion->value_minor - $reversedMinor;
                abort_if((int) $validated['amount_minor'] > $remainingMinor, 422, 'The refund exceeds the remaining paid amount.');

                $reversal = $lockedConversion->reversals()->create([
                    'amount_minor' => $validated['amount_minor'],
                    'currency' => $lockedConversion->currency,
                    'reason' => $validated['reason'],
                    'reference' => $validated['reference'] ?? null,
                    'idempotency_key' => $validated['idempotency_key'],
                    'recorded_by' => $request->user()->id,
                ]);

                $lockedLead->activities()->create([
                    'actor_id' => $request->user()->id,
                    'type' => 'paid_conversion_reversed',
                    'description' => 'برگشت وجه از پرداخت مشتری ثبت شد.',
                    'metadata' => [
                        'conversion_id' => $lockedConversion->id,
                        'reversal_id' => $reversal->id,
                        'amount_minor' => (int) $reversal->amount_minor,
                        'currency' => $reversal->currency,
                        'reason' => $reversal->reason,
                    ],
                ]);

                GrowthAuditLog::query()->create([
                    'actor_id' => $request->user()->id,
                    'action' => 'conversion.paid_reversed',
                    'subject_type' => GrowthConversionReversal::class,
                    'subject_id' => $reversal->id,
                    'before' => ['conversion_id' => $lockedConversion->id, 'remaining_minor' => $remainingMinor],
                    'after' => [
                        'conversion_id' => $lockedConversion->id,
                        'amount_minor' => (int) $reversal->amount_minor,
                        'currency' => $reversal->currency,
                        'remaining_minor' => $remainingMinor - (int) $reversal->amount_minor,
                        'reason' => $reversal->reason,
                        'reference' => $reversal->reference,
                    ],
                    'ip_address' => $request->ip(),
                    'request_id' => $request->header('X-Request-Id'),
                ]);
            });
        } catch (QueryException $exception) {
            $existing = GrowthConversionReversal::query()->where('idempotency_key', $validated['idempotency_key'])->first();
            if (empty($existing)) {
                throw $exception;
            }
            abort_unless(
                (int) $existing->growth_conversion_id === (int) $conversion->id
                && (int) $existing->amount_minor === (int) $validated['amount_minor']
                && $existing->reason === $validated['reason']
                && $existing->reference === ($validated['reference'] ?? null),
                409,
            );
        }

        return back()->with('success', 'برگشت وجه به‌عنوان رویداد مستقل ثبت شد.');
    }

    private function matchesExistingConversion(GrowthConversion $existing, GrowthLead $lead, array $validated): bool
    {
        return (int) $existing->lead_id === (int) $lead->id
            && (int) $existing->value_minor === (int) $validated['amount_minor']
            && $existing->currency === $validated['currency']
            && $existing->converted_at?->equalTo(CarbonImmutable::parse($validated['converted_at'])) === true
            && $existing->reference === ($validated['reference'] ?? null);
    }
}
