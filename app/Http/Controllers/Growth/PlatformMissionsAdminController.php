<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlatformMission;
use App\Models\PlatformMissionAuditEvent;
use App\Models\PlatformReward;
use App\Models\User;
use App\Models\UserMissionProgress;
use App\Models\UserPointsLedger;
use App\Services\PlatformMissions\MissionEvaluator;
use App\Services\PlatformMissions\MissionSubmissionService;
use App\Services\PlatformMissions\PointsLedgerService;
use App\Services\Growth\PlatformAdminAuthorization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

final class PlatformMissionsAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $missions = PlatformMission::query()
            ->withCount(['progress as submitted_count' => fn ($query) => $query->where('status', 'submitted')])
            ->withCount('progress')
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->withQueryString()
            ->through(static fn (PlatformMission $mission): array => [
                ...$mission->toArray(),
                'starts_at_local' => $mission->starts_at?->timezone(config('app.timezone'))->format('Y-m-d\\TH:i'),
                'ends_at_local' => $mission->ends_at?->timezone(config('app.timezone'))->format('Y-m-d\\TH:i'),
            ]);

        $rewards = PlatformReward::query()
            ->with('targetPlan:id,name,code')
            ->withCount('redemptions')
            ->orderByDesc('updated_at')
            ->get()
            ->map(static fn (PlatformReward $reward): array => [
                ...$reward->toArray(),
                'starts_at_local' => $reward->starts_at?->timezone(config('app.timezone'))->format('Y-m-d\\TH:i'),
                'ends_at_local' => $reward->ends_at?->timezone(config('app.timezone'))->format('Y-m-d\\TH:i'),
            ]);

        $submissionSearch = trim((string) $request->input('submission_search', ''));
        $submissionsQuery = UserMissionProgress::query()
            ->with(['user:id,name,email', 'mission:id,title,points_reward,requirements,evidence_required'])
            ->where('status', 'submitted');

        if ($submissionSearch !== '') {
            $submissionsQuery->where(fn ($query) => $query
                ->whereHas('user', fn ($userQuery) => $userQuery
                    ->where('name', 'like', '%'.$submissionSearch.'%')
                    ->orWhere('email', 'like', '%'.$submissionSearch.'%'))
                ->orWhereHas('mission', fn ($missionQuery) => $missionQuery
                    ->where('title', 'like', '%'.$submissionSearch.'%')));
        }

        $submissions = $submissionsQuery
            ->orderBy('submitted_at')
            ->paginate(10, ['*'], 'submission_page')
            ->withQueryString();

        return Inertia::render('admin/missions/index', [
            'missions' => $missions,
            'rewards' => $rewards,
            'submissions' => $submissions,
            'plans' => Plan::query()->where('is_active', true)->whereHas('entitlements')->orderBy('level')->get(['id', 'name', 'code', 'level', 'description']),
            'eventKeys' => MissionEvaluator::EVENT_KEYS,
            'stats' => [
                'missions' => PlatformMission::query()->count(),
                'active_missions' => PlatformMission::query()->where('status', 'active')->count(),
                'pending_reviews' => UserMissionProgress::query()->where('status', 'submitted')->count(),
                'rewards' => PlatformReward::query()->where('status', 'active')->count(),
            ],
            'filters' => [
                ...$request->only(['search']),
                'submission_search' => $submissionSearch,
            ],
        ]);
    }

    public function storeMission(Request $request, PlatformAdminAuthorization $platformAdmins): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'evidence_title' => ['nullable', 'string', 'max:180'],
            'evidence_hint' => ['nullable', 'string', 'max:1000'],
            'evidence_types' => ['sometimes', 'array', 'min:1', 'max:4'],
            'evidence_types.*' => ['required', 'string', 'distinct', Rule::in(['image', 'video', 'document', 'text'])],
            'category' => ['required', 'string', 'max:60'],
            'mission_type' => ['required', Rule::in(['manual', 'event'])],
            'verification_method' => ['required', Rule::in(['manual', 'automatic'])],
            'event_key' => ['nullable', Rule::in(['auth.user_registered', 'auth.email_verified', 'user.profile_completed', 'user.personal_workspace_provisioned'])],
            'points_reward' => ['required', 'integer', 'min:1', 'max:100000000'],
            'xp_reward' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'recurrence' => ['required', Rule::in(['once', 'daily', 'weekly', 'monthly'])],
            'cooldown_hours' => ['nullable', 'integer', 'min:0', 'max:8760'],
            'per_user_limit' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'max_completions' => ['nullable', 'integer', 'min:1'],
            'points_expire_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'evidence_required' => ['required', 'boolean'],
            'evidence_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'status' => ['required', Rule::in(['draft', 'active', 'paused'])],
            'target_user_ids' => ['nullable', 'array', 'max:500'],
            'target_user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);

        $data['xp_reward'] ??= 0;

        if ($data['mission_type'] === 'event' && $data['recurrence'] !== 'once') {
            return back()->withErrors(['recurrence' => 'رویدادهای سیستمی در نسخه فعلی فقط یک‌بار برای هر کاربر پاداش می‌دهند.']);
        }

        if ($data['mission_type'] === 'event' && (! filled($data['event_key']) || $data['verification_method'] !== 'automatic')) {
            return back()->withErrors(['event_key' => 'مأموریت رویدادی باید رویداد معتبر و تأیید خودکار داشته باشد.']);
        }
        if ($data['mission_type'] === 'manual' && $data['verification_method'] === 'automatic') {
            return back()->withErrors(['verification_method' => 'تأیید خودکار فقط برای رویدادهای معتبر سیستمی فعال است.']);
        }

        $requirements = $this->buildMissionRequirements($data);
        unset($data['instructions'], $data['evidence_title'], $data['evidence_hint'], $data['evidence_types']);

        $actorId = (int) $request->user()->getAuthIdentifier();
        DB::transaction(function () use ($request, $data, $requirements, $platformAdmins, $actorId): void {
            $actor = $platformAdmins->assertEnabled($actorId, true);
            $mission = PlatformMission::query()->create([
                ...$data,
                'requirements' => $requirements,
                'code' => Str::slug($data['title']).'-'.Str::lower(Str::random(8)),
                'target_user_ids' => $data['target_user_ids'] ?? null,
                'per_user_limit' => (int) ($data['per_user_limit'] ?? ($data['recurrence'] === 'once' ? 1 : 0)),
                'published_at' => $data['status'] === 'active' ? now() : null,
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);

            $this->audit($request, 'mission.created', $mission, ['status' => $mission->status]);
        }, 3);

        return back()->with('success', 'مأموریت ایجاد شد.');
    }

    public function updateMission(Request $request, PlatformMission $mission, PlatformAdminAuthorization $platformAdmins): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'evidence_title' => ['nullable', 'string', 'max:180'],
            'evidence_hint' => ['nullable', 'string', 'max:1000'],
            'evidence_types' => ['sometimes', 'array', 'min:1', 'max:4'],
            'evidence_types.*' => ['required', 'string', 'distinct', Rule::in(['image', 'video', 'document', 'text'])],
            'category' => ['required', 'string', 'max:60'],
            'points_reward' => ['required', 'integer', 'min:1', 'max:100000000'],
            'xp_reward' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'recurrence' => ['required', Rule::in(['once', 'daily', 'weekly', 'monthly'])],
            'cooldown_hours' => ['nullable', 'integer', 'min:0', 'max:8760'],
            'per_user_limit' => ['required', 'integer', 'min:0', 'max:1000'],
            'max_completions' => ['nullable', 'integer', 'min:1'],
            'points_expire_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'evidence_required' => ['required', 'boolean'],
            'evidence_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'target_user_ids' => ['nullable', 'array', 'max:500'],
            'target_user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();
        DB::transaction(function () use ($request, $mission, $data, $platformAdmins, $actorId): void {
            $actor = $platformAdmins->assertEnabled($actorId, true);
            $lockedMission = PlatformMission::query()->lockForUpdate()->findOrFail($mission->getKey());

            if ($lockedMission->mission_type === 'event' && $data['recurrence'] !== 'once') {
                throw ValidationException::withMessages([
                    'recurrence' => 'رویدادهای چرخه عمر حساب فقط یک‌بار قابل پاداش‌دهی هستند.',
                ]);
            }

            $requirements = $this->buildMissionRequirements($data, $lockedMission->requirements ?? []);
            unset($data['instructions'], $data['evidence_title'], $data['evidence_hint'], $data['evidence_types']);
            $targetUserIds = array_key_exists('target_user_ids', $data) ? $data['target_user_ids'] : $lockedMission->target_user_ids;
            $lockedMission->fill([
                ...$data,
                'requirements' => $requirements,
                'target_user_ids' => $targetUserIds,
                'updated_by' => $actor->getKey(),
            ]);
            $lockedMission->save();
            $this->audit($request, 'mission.updated', $lockedMission);
        }, 3);

        return back()->with('success', 'مأموریت به‌روزرسانی شد.');
    }

    public function missionStatus(Request $request, PlatformMission $mission, PlatformAdminAuthorization $platformAdmins): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['draft', 'active', 'paused', 'completed', 'archived'])]]);
        $actorId = (int) $request->user()->getAuthIdentifier();
        DB::transaction(function () use ($request, $mission, $data, $platformAdmins, $actorId): void {
            $actor = $platformAdmins->assertEnabled($actorId, true);
            $lockedMission = PlatformMission::query()->lockForUpdate()->findOrFail($mission->getKey());
            $lockedMission->forceFill([
                'status' => $data['status'],
                'published_at' => $data['status'] === 'active' ? ($lockedMission->published_at ?? now()) : $lockedMission->published_at,
                'updated_by' => $actor->getKey(),
            ])->save();
            $this->audit($request, 'mission.status_changed', $lockedMission, $data);
        }, 3);

        return back()->with('success', 'وضعیت مأموریت تغییر کرد.');
    }

    public function review(Request $request, UserMissionProgress $submission, MissionSubmissionService $service, PlatformAdminAuthorization $platformAdmins): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'reason' => ['nullable', 'string', 'max:2000', 'required_if:decision,reject'],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();
        DB::transaction(function () use ($service, $submission, $request, $data, $platformAdmins, $actorId): void {
            $actor = $platformAdmins->assertEnabled($actorId, true);
            $service->review($submission, $actor, $data['decision'], $data['reason'] ?? null);
        }, 3);

        return back()->with('success', $data['decision'] === 'approve' ? 'مأموریت تأیید و امتیاز ثبت شد.' : 'درخواست مأموریت رد شد.');
    }

    public function adjustPoints(Request $request, User $user, PointsLedgerService $points, PlatformAdminAuthorization $platformAdmins): RedirectResponse
    {
        $data = $request->validate([
            'points' => ['required', 'integer', 'not_in:0', 'between:-100000000,100000000'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'operation_key' => ['required', 'string', 'min:12', 'max:120', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();
        $recorded = DB::transaction(function () use ($request, $user, $points, $data, $platformAdmins, $actorId): bool {
            $actor = $platformAdmins->assertEnabled($actorId, true);
            User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $existing = UserPointsLedger::query()
                ->where('user_id', $user->getKey())
                ->where('operation_key', $data['operation_key'])
                ->get();

            $isCredit = (int) $data['points'] > 0;
            $entryType = $isCredit ? 'manual_credit' : 'manual_debit';
            $explicitExpiry = filled($data['expires_at'] ?? null);

            if ($existing->isNotEmpty()) {
                $matches = (int) $existing->sum('points_delta') === (int) $data['points']
                    && $existing->every(fn (UserPointsLedger $entry): bool => $entry->entry_type === $entryType
                        && $entry->source_type === 'admin_adjustment'
                        && $entry->source_id === null
                        && (int) $entry->actor_user_id === (int) $actor->getKey()
                        && $entry->reason === $data['reason']);

                if ($matches && $isCredit) {
                    $matches = $existing->every(
                        fn (UserPointsLedger $entry): bool => (bool) ($entry->metadata['expires_at_explicit'] ?? false) === $explicitExpiry,
                    );

                    if ($matches && $explicitExpiry) {
                        $requestedExpiry = Carbon::parse(
                            $data['expires_at'],
                            (string) config('platform_missions.timezone', 'Asia/Tehran'),
                        )->utc()->getTimestamp();

                        $matches = $existing->every(
                            fn (UserPointsLedger $entry): bool => $entry->expires_at?->getTimestamp() === $requestedExpiry,
                        );
                    }
                }

                abort_unless($matches, 409);

                return false;
            }

            $expiryTimezone = (string) config('platform_missions.timezone', 'Asia/Tehran');
            $expiresAt = filled($data['expires_at'] ?? null)
                ? Carbon::parse($data['expires_at'], $expiryTimezone)->utc()
                : Carbon::now($expiryTimezone)
                    ->addDays((int) config('platform_missions.points_expire_days', 365))
                    ->utc();

            if ($isCredit) {
                $points->credit(
                    $user,
                    (int) $data['points'],
                    $data['reason'],
                    $data['operation_key'],
                    'admin_adjustment',
                    null,
                    $actor,
                    $expiresAt,
                    'manual_credit',
                    ['expires_at_explicit' => $explicitExpiry],
                );
            } else {
                $points->debit(
                    $user,
                    abs((int) $data['points']),
                    $data['reason'],
                    $data['operation_key'],
                    'admin_adjustment',
                    null,
                    $actor,
                    'manual_debit',
                );
            }

            PlatformMissionAuditEvent::query()->create([
                'actor_user_id' => $actor->getKey(),
                'subject_user_id' => $user->getKey(),
                'event_key' => 'points.manually_adjusted',
                'subject_type' => User::class,
                'subject_id' => $user->getKey(),
                'metadata' => ['delta' => (int) $data['points'], 'reason' => $data['reason']],
                'occurred_at' => now(),
            ]);

            return true;
        }, 3);

        return back()->with(
            'success',
            $recorded ? 'تراکنش امتیاز ثبت شد.' : 'این تراکنش قبلاً ثبت شده است.',
        );
    }

    public function storeReward(Request $request, PlatformAdminAuthorization $platformAdmins): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'target_plan_id' => ['required', 'integer', 'exists:plans,id'],
            'points_cost' => ['required', 'integer', 'min:1', 'max:100000000'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:365'],
            'max_total_redemptions' => ['nullable', 'integer', 'min:1'],
            'max_per_user' => ['required', 'integer', 'min:0', 'max:100'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'status' => ['required', Rule::in(['draft', 'active', 'paused'])],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();
        DB::transaction(function () use ($request, $data, $platformAdmins, $actorId): void {
            $actor = $platformAdmins->assertEnabled($actorId, true);
            $plan = Plan::query()->whereKey($data['target_plan_id'])->lockForUpdate()->firstOrFail();

            if (! $plan->is_active || ! $plan->entitlements()->exists()) {
                throw ValidationException::withMessages([
                    'target_plan_id' => 'پلن هدف باید فعال و دارای دست‌کم یک قابلیت معتبر باشد.',
                ]);
            }

            $reward = PlatformReward::query()->create([
                ...$data,
                'code' => Str::slug($data['title']).'-'.Str::lower(Str::random(8)),
                'reward_type' => 'temporary_plan',
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);
            $this->audit($request, 'reward.created', $reward);
        }, 3);

        return back()->with('success', 'پاداش ایجاد شد.');
    }

    public function updateReward(Request $request, PlatformReward $reward, PlatformAdminAuthorization $platformAdmins): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'target_plan_id' => ['required', 'integer', 'exists:plans,id'],
            'points_cost' => ['required', 'integer', 'min:1', 'max:100000000'],
            'duration_days' => ['required', 'integer', 'min:1', 'max:365'],
            'max_total_redemptions' => ['nullable', 'integer', 'min:1'],
            'max_per_user' => ['required', 'integer', 'min:0', 'max:100'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);

        $actorId = (int) $request->user()->getAuthIdentifier();
        DB::transaction(function () use ($request, $reward, $data, $platformAdmins, $actorId): void {
            $actor = $platformAdmins->assertEnabled($actorId, true);
            $lockedReward = PlatformReward::query()->lockForUpdate()->findOrFail($reward->getKey());
            $plan = Plan::query()->whereKey($data['target_plan_id'])->lockForUpdate()->firstOrFail();

            if (! $plan->is_active || ! $plan->entitlements()->exists()) {
                throw ValidationException::withMessages([
                    'target_plan_id' => 'پلن هدف باید فعال و دارای دست‌کم یک قابلیت معتبر باشد.',
                ]);
            }

            $lockedReward->fill([...$data, 'updated_by' => $actor->getKey()]);
            $lockedReward->save();
            $this->audit($request, 'reward.updated', $lockedReward);
        }, 3);

        return back()->with('success', 'پاداش به‌روزرسانی شد.');
    }

    public function updateRewardStatus(Request $request, PlatformReward $reward, PlatformAdminAuthorization $platformAdmins): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['draft', 'active', 'paused', 'archived'])]]);
        $actorId = (int) $request->user()->getAuthIdentifier();
        DB::transaction(function () use ($request, $reward, $data, $platformAdmins, $actorId): void {
            $actor = $platformAdmins->assertEnabled($actorId, true);
            $lockedReward = PlatformReward::query()->lockForUpdate()->findOrFail($reward->getKey());
            $lockedReward->forceFill([
                'status' => $data['status'],
                'updated_by' => $actor->getKey(),
            ])->save();
            $this->audit($request, 'reward.status_changed', $lockedReward, $data);
        }, 3);

        return back()->with('success', 'وضعیت پاداش تغییر کرد.');
    }

    public function users(Request $request): Response
    {
        $query = User::query()->select(['id', 'name', 'email'])->withSum([
            'pointsLedger as earned_points' => fn ($ledger) => $ledger->where('points_delta', '>', 0),
        ], 'points_delta');

        if ($search = trim((string) $request->query('search'))) {
            $query->where(fn ($builder) => $builder
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('email', 'like', '%'.$search.'%'));
        }

        return Inertia::render('admin/missions/users', [
            'users' => $query->orderBy('name')->paginate(20)->withQueryString(),
            'filters' => $request->only('search'),
        ]);
    }

    public function userDetail(User $user, PointsLedgerService $points): Response
    {
        return Inertia::render('admin/missions/user', [
            'operationKey' => 'admin-adjust:'.Str::uuid(),
            'user' => $user->only(['id', 'name', 'email']),
            'balance' => $points->balance($user),
            'ledger' => $points->history($user, 100)->map(fn ($entry) => $entry->only([
                'id', 'entry_type', 'points_delta', 'balance_after', 'reason', 'expires_at', 'occurred_at',
            ])),
            'progress' => $user->missionProgress()->with('mission:id,title,points_reward')->latest()->limit(50)->get(),
            'redemptions' => $user->rewardRedemptions()->with('reward:id,title,points_cost')->latest()->limit(50)->get(),
        ]);
    }

    public function downloadEvidence(Request $request, UserMissionProgress $submission): SymfonyResponse
    {
        $path = (string) $submission->evidence_path;
        abort_unless($path !== '' && Str::startsWith($path, 'platform-missions/evidence/') && ! str_contains($path, '..'), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        try {
            $content = Crypt::decryptString(Storage::disk('local')->get($path));
        } catch (Throwable) {
            abort(404);
        }

        $this->audit($request, 'mission.evidence_downloaded', $submission, [
            'mission_id' => $submission->platform_mission_id,
            'evidence_size_bytes' => $submission->evidence_size_bytes,
            'access_mode' => $request->boolean('inline') ? 'inline_preview' : 'download',
        ]);

        $downloadName = Str::limit(
            str_replace(
                [chr(13), chr(10), '"', chr(92)],
                '_',
                (string) ($submission->evidence_original_name ?: 'mission-evidence'),
            ),
            255,
            '',
        );

        $mimeType = strtolower((string) $submission->evidence_mime_type);
        $inlinePreviewAllowed = in_array($mimeType, [
            'image/jpeg',
            'image/png',
            'video/mp4',
            'video/webm',
            'video/quicktime',
        ], true);

        if ($request->boolean('inline') && $inlinePreviewAllowed) {
            return response($content, 200, [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'inline; filename="'.$downloadName.'"',
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
                'Referrer-Policy' => 'no-referrer',
            ]);
        }

        return response()->streamDownload(
            static function () use ($content): void {
                echo $content;
            },
            $downloadName,
            [
                'Content-Type' => $mimeType !== '' ? $mimeType : 'application/octet-stream',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    /**
     * Persist the instructions and proof contract in the existing requirements JSON column.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $existing
     * @return array<string, mixed>
     */
    private function buildMissionRequirements(array $data, array $existing = []): array
    {
        $requirements = $existing;
        $instructions = trim((string) ($data['instructions'] ?? ''));
        $evidenceTitle = trim((string) ($data['evidence_title'] ?? ''));
        $evidenceHint = trim((string) ($data['evidence_hint'] ?? ''));
        $evidenceTypes = $data['evidence_types'] ?? $requirements['evidence_types'] ?? ['image', 'video', 'document', 'text'];

        $requirements['instructions'] = $instructions !== '' ? $instructions : null;
        $requirements['evidence_title'] = $evidenceTitle !== '' ? $evidenceTitle : 'مدرک انجام مأموریت';
        $requirements['evidence_hint'] = $evidenceHint !== '' ? $evidenceHint : 'تصویر، ویدئو یا توضیحی ارسال کنید که انجام مأموریت را به‌روشنی نشان دهد.';
        $requirements['evidence_types'] = array_values(array_intersect(
            ['image', 'video', 'document', 'text'],
            array_unique($evidenceTypes),
        ));

        return $requirements;
    }

    private function audit(Request $request, string $event, Model $subject, array $metadata = []): void
    {
        PlatformMissionAuditEvent::query()->create([
            'actor_user_id' => $request->user()->getKey(),
            'event_key' => $event,
            'subject_type' => $subject::class,
            'subject_id' => $subject->getKey(),
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }
}
