<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthAuditLog;
use App\Models\Growth\GrowthConversion;
use App\Models\Growth\GrowthLead;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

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
            'kanban_page' => ['nullable', 'integer', 'min:1'],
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
            'assigned_to' => $lead->assigned_to === null ? null : (int) $lead->assigned_to,
            'created_at' => $lead->created_at?->toIso8601String(),
            'paid_conversions' => $lead->conversions->map(function (GrowthConversion $conversion): array {
                $reversedMinor = (int) $conversion->reversals->sum('amount_minor');

                return [
                    'id' => $conversion->id,
                    'amount_minor' => (int) $conversion->value_minor,
                    'reversed_minor' => $reversedMinor,
                    'remaining_minor' => max(0, (int) $conversion->value_minor - $reversedMinor),
                    'currency' => $conversion->currency,
                    'converted_at' => $conversion->converted_at?->toIso8601String(),
                    'reference' => $conversion->reference,
                ];
            })->values()->all(),
        ];

        $leads = GrowthLead::query()
            ->with(['industry:id,name_fa', 'campaign:id,name', 'assignee:id,name', 'conversions' => fn ($query) => $query->where('conversion_type', 'paid')->with('reversals')->latest()->limit(5)])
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

        $kanbanPage = GrowthLead::query()
            ->with(['industry:id,name_fa', 'campaign:id,name', 'assignee:id,name', 'conversions' => fn ($query) => $query->where('conversion_type', 'paid')->with('reversals')->latest()->limit(5)])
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
            ->paginate(200, ['*'], 'kanban_page', (int) ($filters['kanban_page'] ?? 1))
            ->withQueryString();

        $kanban = $kanbanPage->getCollection()
            ->map($presentLead)
            ->groupBy('stage');

        $assignableAdminIds = array_values(array_unique(array_filter(
            array_map('intval', config('growth.platform_admin_ids', [])),
            static fn (int $id): bool => $id > 0,
        )));

        return Inertia::render('admin/growth/leads/index', [
            'leads' => $leads,
            'kanban' => $kanban,
            'kanban_pagination' => [
                'current_page' => $kanbanPage->currentPage(),
                'last_page' => $kanbanPage->lastPage(),
                'total' => $kanbanPage->total(),
                'per_page' => $kanbanPage->perPage(),
            ],
            'filters' => $filters,
            'stages' => self::STAGES,
            'assignable_users' => User::query()
                ->whereIn('id', $assignableAdminIds)
                ->orderBy('name')
                ->get(['id', 'name']),
            'follow_up_reminders' => $request->user()->notifications()
                ->where('data->kind', 'growth_lead_follow_up_due')
                ->latest()
                ->limit(20)
                ->get()
                ->map(fn ($notification): array => [
                    'id' => $notification->id,
                    'title' => $notification->data['title'] ?? 'یادآوری پیگیری',
                    'message' => $notification->data['message'] ?? '',
                    'lead_id' => (int) ($notification->data['lead_id'] ?? 0),
                    'lead_name' => $notification->data['lead_name'] ?? '',
                    'follow_up_at' => $notification->data['follow_up_at'] ?? null,
                    'read_at' => $notification->read_at?->toIso8601String(),
                    'created_at' => $notification->created_at?->toIso8601String(),
                ])
                ->all(),
        ]);
    }

    public function assign(Request $request, GrowthLead $lead): RedirectResponse
    {
        $validated = $request->validate([
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $assignedTo = isset($validated['assigned_to']) ? (int) $validated['assigned_to'] : null;
        $allowedIds = array_map('intval', config('growth.platform_admin_ids', []));
        abort_unless($assignedTo === null || in_array($assignedTo, $allowedIds, true), 422, 'The selected assignee is not authorized for Growth administration.');

        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $lead, $assignedTo, $actorId): void {
            app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
            $lockedLead = GrowthLead::query()->lockForUpdate()->findOrFail($lead->id);
            $previous = $lockedLead->assigned_to === null ? null : (int) $lockedLead->assigned_to;

            if ($previous === $assignedTo) {
                return;
            }

            $lockedLead->forceFill(['assigned_to' => $assignedTo])->save();

            $lockedLead->activities()->create([
                'actor_id' => $request->user()->id,
                'type' => 'assigned',
                'description' => $assignedTo === null ? 'مسئول پیگیری حذف شد.' : 'مسئول پیگیری تغییر کرد.',
                'metadata' => ['from_user_id' => $previous, 'to_user_id' => $assignedTo],
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'lead.assigned',
                'subject_type' => GrowthLead::class,
                'subject_id' => $lockedLead->id,
                'before' => ['assigned_to' => $previous],
                'after' => ['assigned_to' => $assignedTo],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'مسئول پیگیری به‌روزرسانی شد.');
    }

    public function scheduleFollowUp(Request $request, GrowthLead $lead): RedirectResponse
    {
        $validated = $request->validate([
            'next_follow_up_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $lead, $validated, $actorId): void {
            app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
            $lockedLead = GrowthLead::query()->lockForUpdate()->findOrFail($lead->id);
            abort_if(in_array($lockedLead->stage, ['won', 'lost'], true), 422, 'Closed leads cannot have a pending follow-up.');

            $previous = $lockedLead->next_follow_up_at?->toIso8601String();
            $next = $validated['next_follow_up_at'] ?? null;
            if ($previous === $next) {
                return;
            }

            $lockedLead->forceFill(['next_follow_up_at' => $next])->save();

            $lockedLead->activities()->create([
                'actor_id' => $request->user()->id,
                'type' => $next === null ? 'follow_up_cleared' : 'follow_up_scheduled',
                'description' => $validated['note'] ?? null,
                'metadata' => ['from' => $previous, 'to' => $next],
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => $next === null ? 'lead.follow_up_cleared' : 'lead.follow_up_scheduled',
                'subject_type' => GrowthLead::class,
                'subject_id' => $lockedLead->id,
                'before' => ['next_follow_up_at' => $previous],
                'after' => ['next_follow_up_at' => $next],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'زمان پیگیری به‌روزرسانی شد.');
    }

    public function completeFollowUp(Request $request, GrowthLead $lead): RedirectResponse
    {
        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $lead, $actorId): void {
            app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
            $lockedLead = GrowthLead::query()->lockForUpdate()->findOrFail($lead->id);
            $previous = $lockedLead->next_follow_up_at?->toIso8601String();
            abort_if($previous === null, 422, 'There is no pending follow-up to complete.');

            $lockedLead->forceFill(['next_follow_up_at' => null])->save();
            $lockedLead->activities()->create([
                'actor_id' => $request->user()->id,
                'type' => 'follow_up_completed',
                'description' => 'پیگیری انجام شد.',
                'metadata' => ['completed_at' => now()->toIso8601String(), 'scheduled_for' => $previous],
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'lead.follow_up_completed',
                'subject_type' => GrowthLead::class,
                'subject_id' => $lockedLead->id,
                'before' => ['next_follow_up_at' => $previous],
                'after' => ['next_follow_up_at' => null],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'پیگیری انجام‌شده ثبت شد.');
    }

    public function markReminderRead(Request $request, string $notificationId): RedirectResponse
    {
        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $notificationId, $actorId): void {
            app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);

            $notification = $request->user()->notifications()
                ->whereKey($notificationId)
                ->where('data->kind', 'growth_lead_follow_up_due')
                ->lockForUpdate()
                ->firstOrFail();

            if ($notification->read_at === null) {
                $notification->markAsRead();
            }
        });

        return back()->with('success', 'یادآوری خوانده‌شده علامت خورد.');
    }

    public function updateStage(Request $request, GrowthLead $lead): RedirectResponse
    {
        $validated = $request->validate([
            'stage' => ['required', Rule::in(self::STAGES)],
            'lost_reason' => ['nullable', 'string', 'max:500', 'required_if:stage,lost'],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $lead, $validated, $actorId): void {
            app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
            $lockedLead = GrowthLead::query()->lockForUpdate()->findOrFail($lead->id);
            $previous = $lockedLead->stage;
            $next = $validated['stage'];
            $previousFollowUp = $lockedLead->next_follow_up_at?->toIso8601String();
            $closesLead = in_array($next, ['won', 'lost'], true);

            $lockedLead->forceFill([
                'stage' => $next,
                'status' => in_array($next, ['won', 'lost'], true) ? $next : 'open',
                'lost_reason' => $next === 'lost' ? $validated['lost_reason'] : null,
                'qualified_at' => $next === 'qualified' ? ($lockedLead->qualified_at ?? now()) : $lockedLead->qualified_at,
                'won_at' => $next === 'won' ? ($lockedLead->won_at ?? now()) : null,
                'lost_at' => $next === 'lost' ? ($lockedLead->lost_at ?? now()) : null,
                'next_follow_up_at' => $closesLead ? null : $lockedLead->next_follow_up_at,
            ])->save();

            $lockedLead->activities()->create([
                'actor_id' => $request->user()->id,
                'type' => 'stage_changed',
                'from_stage' => $previous,
                'to_stage' => $next,
                'description' => $next === 'lost' ? $validated['lost_reason'] : null,
                'metadata' => ['cleared_follow_up_at' => $closesLead ? $previousFollowUp : null],
            ]);

            GrowthAuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'lead.stage_changed',
                'subject_type' => GrowthLead::class,
                'subject_id' => $lockedLead->id,
                'before' => ['stage' => $previous, 'next_follow_up_at' => $previousFollowUp],
                'after' => ['stage' => $next, 'next_follow_up_at' => $closesLead ? null : $previousFollowUp],
                'ip_address' => $request->ip(),
                'request_id' => $request->header('X-Request-Id'),
            ]);
        });

        return back()->with('success', 'مرحله سرنخ به‌روزرسانی شد.');
    }

    public function bulkUpdate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'lead_ids' => ['required', 'array', 'min:1', 'max:100'],
            'lead_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'action' => ['required', Rule::in(['assign', 'stage'])],
            'assigned_to' => ['present_if:action,assign', 'nullable', 'integer', 'exists:users,id'],
            'stage' => ['nullable', Rule::in(self::STAGES), 'required_if:action,stage'],
            'lost_reason' => ['nullable', 'string', 'max:500', 'required_if:stage,lost'],
        ]);

        $leadIds = array_values(array_unique(array_map('intval', $validated['lead_ids'])));
        abort_unless(count($leadIds) === count($validated['lead_ids']), 422, 'Duplicate lead IDs are not allowed.');

        $assignedTo = isset($validated['assigned_to']) ? (int) $validated['assigned_to'] : null;
        if ($validated['action'] === 'assign') {
            $allowedIds = array_map('intval', config('growth.platform_admin_ids', []));
            abort_unless($assignedTo === null || in_array($assignedTo, $allowedIds, true), 422, 'The selected assignee is not authorized for Growth administration.');
        }

        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $validated, $leadIds, $assignedTo, $actorId): void {
            app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
            $leads = GrowthLead::query()
                ->whereIn('id', $leadIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            abort_unless($leads->count() === count($leadIds), 404, 'One or more selected leads no longer exist.');

            foreach ($leads as $lead) {
                if ($validated['action'] === 'assign') {
                    $previous = $lead->assigned_to === null ? null : (int) $lead->assigned_to;
                    if ($previous === $assignedTo) {
                        continue;
                    }

                    $lead->forceFill(['assigned_to' => $assignedTo])->save();
                    $lead->activities()->create([
                        'actor_id' => $request->user()->id,
                        'type' => 'assigned',
                        'description' => $assignedTo === null ? 'مسئول پیگیری حذف شد (عملیات گروهی).' : 'مسئول پیگیری در عملیات گروهی تغییر کرد.',
                        'metadata' => ['from_user_id' => $previous, 'to_user_id' => $assignedTo, 'bulk' => true],
                    ]);
                    $action = 'lead.assigned';
                    $before = ['assigned_to' => $previous];
                    $after = ['assigned_to' => $assignedTo];
                } else {
                    $next = $validated['stage'];
                    $previous = $lead->stage;
                    $previousFollowUp = $lead->next_follow_up_at?->toIso8601String();
                    $closesLead = in_array($next, ['won', 'lost'], true);
                    if ($previous === $next && ! ($closesLead && $previousFollowUp !== null)) {
                        continue;
                    }

                    $lead->forceFill([
                        'stage' => $next,
                        'status' => $closesLead ? $next : 'open',
                        'lost_reason' => $next === 'lost' ? $validated['lost_reason'] : null,
                        'qualified_at' => $next === 'qualified' ? ($lead->qualified_at ?? now()) : $lead->qualified_at,
                        'won_at' => $next === 'won' ? ($lead->won_at ?? now()) : null,
                        'lost_at' => $next === 'lost' ? ($lead->lost_at ?? now()) : null,
                        'next_follow_up_at' => $closesLead ? null : $lead->next_follow_up_at,
                    ])->save();
                    $lead->activities()->create([
                        'actor_id' => $request->user()->id,
                        'type' => 'stage_changed',
                        'from_stage' => $previous,
                        'to_stage' => $next,
                        'description' => $next === 'lost' ? $validated['lost_reason'] : 'تغییر مرحله گروهی.',
                        'metadata' => ['cleared_follow_up_at' => $closesLead ? $previousFollowUp : null, 'bulk' => true],
                    ]);
                    $action = 'lead.stage_changed';
                    $before = ['stage' => $previous, 'next_follow_up_at' => $previousFollowUp];
                    $after = ['stage' => $next, 'next_follow_up_at' => $closesLead ? null : $previousFollowUp];
                }

                GrowthAuditLog::query()->create([
                    'actor_id' => $request->user()->id,
                    'action' => $action,
                    'subject_type' => GrowthLead::class,
                    'subject_id' => $lead->id,
                    'before' => $before,
                    'after' => $after + ['bulk' => true],
                    'ip_address' => $request->ip(),
                    'request_id' => $request->header('X-Request-Id'),
                ]);
            }
        });

        return back()->with('success', 'عملیات گروهی با ثبت تاریخچه و گزارش حسابرسی انجام شد.');
    }

    public function addNote(Request $request, GrowthLead $lead): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:5000'],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $lead, $validated, $actorId): void {
            app(\App\Services\Growth\PlatformAdminAuthorization::class)->assertEnabled($actorId, true);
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
