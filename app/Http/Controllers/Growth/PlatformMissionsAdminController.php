<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\PlatformMission;
use App\Models\PlatformMissionAuditEvent;
use App\Models\PlatformReward;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserMissionProgress;
use App\Services\PlatformMissions\MissionSubmissionService;
use App\Services\PlatformMissions\PointsLedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformMissionsAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $missions = PlatformMission::query()
            ->withCount(['progress as submitted_count' => fn ($query) => $query->where('status', 'submitted')])
            ->withCount('progress')
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->withQueryString();

        $rewards = PlatformReward::query()
            ->with('targetPlan:id,name,code')
            ->withCount('redemptions')
            ->orderByDesc('updated_at')
            ->get();

        $submissions = UserMissionProgress::query()
            ->with(['user:id,name,email', 'mission:id,title,points_reward'])
            ->where('status', 'submitted')
            ->orderBy('submitted_at')
            ->limit(30)
            ->get();

        return Inertia::render('admin/missions/index', [
            'missions' => $missions,
            'rewards' => $rewards,
            'submissions' => $submissions,
            'plans' => Plan::query()->where('code', 'business')->where('is_active', true)->orderBy('level')->get(['id', 'name', 'code']),
            'eventKeys' => \App\Services\PlatformMissions\MissionEvaluator::EVENT_KEYS,
            'stats' => [
                'missions' => PlatformMission::query()->count(),
                'active_missions' => PlatformMission::query()->where('status', 'active')->count(),
                'pending_reviews' => UserMissionProgress::query()->where('status', 'submitted')->count(),
                'rewards' => PlatformReward::query()->where('status', 'active')->count(),
            ],
            'filters' => $request->only(['search']),
        ]);
    }

    public function storeMission(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category' => ['required', 'string', 'max:60'],
            'mission_type' => ['required', Rule::in(['manual', 'event'])],
            'verification_method' => ['required', Rule::in(['manual', 'automatic'])],
            'event_key' => ['nullable', Rule::in(['auth.user_registered', 'auth.email_verified', 'user.profile_completed', 'user.personal_workspace_provisioned'])],
            'points_reward' => ['required', 'integer', 'min:1', 'max:100000000'],
            'recurrence' => ['required', Rule::in(['once', 'daily', 'weekly', 'monthly'])],
            'cooldown_hours' => ['nullable', 'integer', 'min:0', 'max:8760'],
            'per_user_limit' => ['required', 'integer', 'min:1', 'max:1000'],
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

        if ($data['mission_type'] === 'event' && (! filled($data['event_key']) || $data['verification_method'] !== 'automatic')) {
            return back()->withErrors(['event_key' => 'مأموریت رویدادی باید رویداد معتبر و تأیید خودکار داشته باشد.']);
        }
        if ($data['mission_type'] === 'manual' && $data['verification_method'] === 'automatic') {
            return back()->withErrors(['verification_method' => 'تأیید خودکار فقط برای رویدادهای معتبر سیستمی فعال است.']);
        }

        $mission = PlatformMission::query()->create([
            ...$data,
            'code' => Str::slug($data['title']).'-'.Str::lower(Str::random(8)),
            'target_user_ids' => $data['target_user_ids'] ?? null,
            'published_at' => $data['status'] === 'active' ? now() : null,
            'created_by' => $request->user()->getKey(),
            'updated_by' => $request->user()->getKey(),
        ]);

        $this->audit($request, 'mission.created', $mission, ['status' => $mission->status]);

        return back()->with('success', 'مأموریت ایجاد شد.');
    }

    public function updateMission(Request $request, PlatformMission $mission): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category' => ['required', 'string', 'max:60'],
            'points_reward' => ['required', 'integer', 'min:1', 'max:100000000'],
            'recurrence' => ['required', Rule::in(['once', 'daily', 'weekly', 'monthly'])],
            'cooldown_hours' => ['nullable', 'integer', 'min:0', 'max:8760'],
            'per_user_limit' => ['required', 'integer', 'min:1', 'max:1000'],
            'max_completions' => ['nullable', 'integer', 'min:1'],
            'points_expire_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'evidence_required' => ['required', 'boolean'],
            'evidence_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'target_user_ids' => ['nullable', 'array', 'max:500'],
            'target_user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);

        $targetUserIds = array_key_exists('target_user_ids', $data) ? $data['target_user_ids'] : $mission->target_user_ids;
        $mission->fill([...$data, 'target_user_ids' => $targetUserIds, 'updated_by' => $request->user()->getKey()]);
        $mission->save();
        $this->audit($request, 'mission.updated', $mission);

        return back()->with('success', 'مأموریت به‌روزرسانی شد.');
    }

    public function missionStatus(Request $request, PlatformMission $mission): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['draft', 'active', 'paused', 'completed', 'archived'])]]);
        $mission->forceFill([
            'status' => $data['status'],
            'published_at' => $data['status'] === 'active' ? ($mission->published_at ?? now()) : $mission->published_at,
            'updated_by' => $request->user()->getKey(),
        ])->save();
        $this->audit($request, 'mission.status_changed', $mission, $data);

        return back()->with('success', 'وضعیت مأموریت تغییر کرد.');
    }

    public function review(Request $request, UserMissionProgress $submission, MissionSubmissionService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'reason' => ['nullable', 'string', 'max:2000', 'required_if:decision,reject'],
        ]);

        $service->review($submission, $request->user(), $data['decision'], $data['reason'] ?? null);

        return back()->with('success', $data['decision'] === 'approve' ? 'مأموریت تأیید و امتیاز ثبت شد.' : 'درخواست مأموریت رد شد.');
    }

    public function downloadEvidence(Request $request, UserMissionProgress $submission): StreamedResponse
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
        ]);

        $downloadName = Str::of($submission->evidence_original_name ?: 'mission-evidence')
            ->replaceMatches('/[\r\n"\\]/', '_')
            ->toString();

        return response()->streamDownload(
            static function () use ($content): void {
                echo $content;
            },
            $downloadName,
            [
                'Content-Type' => $submission->evidence_mime_type ?: 'application/octet-stream',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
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
