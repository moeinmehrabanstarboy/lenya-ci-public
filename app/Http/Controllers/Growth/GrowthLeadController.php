<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthLead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Illuminate\Validation\Rule;

class GrowthLeadController extends Controller
{
    private const STAGES = [
        'new', 'contacted', 'qualified', 'demo', 'trial', 'negotiation', 'won', 'lost',
    ];

    public function index(Request $request): InertiaResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'stage' => ['nullable', Rule::in(self::STAGES)],
            'industry_id' => ['nullable', 'integer', 'exists:growth_industries,id'],
        ]);

        $presentLead = fn (GrowthLead $lead): array => [
            'id' => $lead->id,
            'name' => $lead->name,
            'email' => $lead->email,
            'phone' => $lead->phone,
            'company' => $lead->company,
            'stage' => $lead->stage,
            'status' => $lead->status,
            'score' => $lead->score,
            'source' => $lead->source,
            'next_follow_up_at' => $lead->next_follow_up_at?->toIso8601String(),
            'industry' => $lead->industry?->name_fa,
            'campaign' => $lead->campaign?->name,
            'assignee' => $lead->assignee?->name,
            'created_at' => $lead->created_at?->toIso8601String(),
        ];

        $leads = GrowthLead::query()
            ->with(['industry:id,name_fa', 'campaign:id,name', 'assignee:id,name'])
            ->when($filters['q'] ?? null, function ($query, string $term): void {
                $query->where(function ($search) use ($term): void {
                    $search->where('name', 'like', '%'.$term.'%')
                        ->orWhere('email', 'like', '%'.$term.'%')
                        ->orWhere('phone', 'like', '%'.$term.'%')
                        ->orWhere('company', 'like', '%'.$term.'%');
                });
            })
            ->when($filters['stage'] ?? null, fn ($query, string $stage) => $query->where('stage', $stage))
            ->when($filters['industry_id'] ?? null, fn ($query, int $id) => $query->where('industry_id', $id))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through($presentLead);

        $kanban = GrowthLead::query()
            ->with(['industry:id,name_fa', 'campaign:id,name', 'assignee:id,name'])
            ->when($filters['q'] ?? null, function ($query, string $term): void {
                $query->where(function ($search) use ($term): void {
                    $search->where('name', 'like', '%'.$term.'%')
                        ->orWhere('email', 'like', '%'.$term.'%')
                        ->orWhere('phone', 'like', '%'.$term.'%')
                        ->orWhere('company', 'like', '%'.$term.'%');
                });
            })
            ->when($filters['stage'] ?? null, fn ($query, string $stage) => $query->where('stage', $stage))
            ->when($filters['industry_id'] ?? null, fn ($query, int $id) => $query->where('industry_id', $id))
            ->latest()
            ->limit(200)
            ->get()
            ->map($presentLead)
            ->groupBy('stage');

        return Inertia::render('admin/growth/leads/index', [
            'leads' => $leads,
            'kanban' => $kanban,
            'filters' => $filters,
            'stages' => self::STAGES,
        ]);
    }

    public function updateStage(Request $request, GrowthLead $lead): RedirectResponse
    {
        $validated = $request->validate([
            'stage' => ['required', Rule::in(self::STAGES)],
            'lost_reason' => ['nullable', 'string', 'max:500', 'required_if:stage,lost'],
        ]);

        DB::transaction(function () use ($request, $lead, $validated): void {
            $lockedLead = GrowthLead::query()->lockForUpdate()->findOrFail($lead->id);
            $previous = $lockedLead->stage;
            $next = $validated['stage'];

            $lockedLead->forceFill([
                'stage' => $next,
                'status' => in_array($next, ['won', 'lost'], true) ? $next : 'open',
                'lost_reason' => $next === 'lost' ? $validated['lost_reason'] : null,
                'qualified_at' => $next === 'qualified' ? ($lockedLead->qualified_at ?? now()) : $lockedLead->qualified_at,
                'won_at' => $next === 'won' ? ($lockedLead->won_at ?? now()) : null,
                'lost_at' => $next === 'lost' ? ($lockedLead->lost_at ?? now()) : null,
            ])->save();

            $lockedLead->activities()->create([
                'actor_id' => $request->user()->id,
                'type' => 'stage_changed',
                'from_stage' => $previous,
                'to_stage' => $next,
                'description' => $next === 'lost' ? $validated['lost_reason'] : null,
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'lead.stage_changed',
                'subject_type' => GrowthLead::class,
                'subject_id' => $lockedLead->id,
                'before' => ['stage' => $previous],
                'after' => ['stage' => $next],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'مرحله سرنخ به‌روزرسانی شد.');
    }

    public function addNote(Request $request, GrowthLead $lead): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:5000'],
        ]);

        DB::transaction(function () use ($request, $lead, $validated): void {
            $note = $lead->notes()->create([
                'author_id' => $request->user()->id,
                'body' => $validated['body'],
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'lead.note_created',
                'subject_type' => GrowthLead::class,
                'subject_id' => $lead->id,
                'after' => ['note_id' => $note->id],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'یادداشت ثبت شد.');
    }
}
