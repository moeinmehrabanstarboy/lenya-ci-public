<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\LenyaClubBadge;
use App\Models\LenyaClubFlameUsage;
use App\Models\LenyaClubGameAttempt;
use App\Models\LenyaClubGameScenario;
use App\Models\LenyaClubLevel;
use App\Models\LenyaClubPoster;
use App\Models\LenyaClubPosterTemplate;
use App\Models\LenyaClubQrCode;
use App\Models\LenyaClubUserBadge;
use App\Models\LenyaClubXpLedger;
use App\Models\PlatformMission;
use App\Models\PlatformMissionAuditEvent;
use App\Models\PlatformReward;
use App\Models\RewardRedemption;
use App\Models\UserMissionProgress;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class LenyaClubAdminController extends Controller
{
    public function index(): Response
    {
        $badges = LenyaClubBadge::query()
            ->withCount('awards')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (LenyaClubBadge $badge): array => [
                'id' => (int) $badge->getKey(),
                'key' => $badge->badge_key,
                'title' => $badge->title,
                'description' => $badge->description,
                'icon' => $badge->icon,
                'criteria' => $badge->criteria,
                'sortOrder' => (int) $badge->sort_order,
                'isActive' => (bool) $badge->is_active,
                'awardsCount' => (int) $badge->awards_count,
            ]);

        $levels = LenyaClubLevel::query()->orderBy('min_xp')->orderBy('sort_order')->get()
            ->map(fn (LenyaClubLevel $level): array => [
                'id' => (int) $level->getKey(), 'key' => $level->level_key,
                'title' => $level->title, 'minXp' => (int) $level->min_xp,
                'sortOrder' => (int) $level->sort_order, 'isActive' => (bool) $level->is_active,
            ]);
        $gameScenarios = LenyaClubGameScenario::query()
            ->withCount('attempts')
            ->orderBy('game_key')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (LenyaClubGameScenario $scenario): array => [
                'id' => (int) $scenario->getKey(),
                'key' => $scenario->scenario_key,
                'gameKey' => $scenario->game_key,
                'difficulty' => $scenario->difficulty,
                'title' => $scenario->title,
                'description' => $scenario->description,
                'question' => $scenario->question,
                'scenarioData' => $scenario->scenario_data,
                'steps' => $scenario->steps ?? [],
                'scenarioVersion' => (int) $scenario->scenario_version,
                'rulesetVersion' => (int) $scenario->ruleset_version,
                'options' => $scenario->options,
                'correctOption' => $scenario->correct_option,
                'explanation' => $scenario->explanation,
                'xpReward' => (int) $scenario->xp_reward,
                'isActive' => (bool) $scenario->is_active,
                'sortOrder' => (int) $scenario->sort_order,
                'attemptsCount' => (int) $scenario->attempts_count,
            ]);

        $posterTemplates = LenyaClubPosterTemplate::query()
            ->withCount('posters')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (LenyaClubPosterTemplate $template): array => [
                'id' => (int) $template->getKey(),
                'key' => $template->template_key,
                'title' => $template->title,
                'description' => $template->description,
                'accentColor' => $template->accent_color,
                'isActive' => (bool) $template->is_active,
                'sortOrder' => (int) $template->sort_order,
                'postersCount' => (int) $template->posters_count,
            ]);

        $periodNow = now(config('platform_missions.timezone', 'UTC'));
        $todayStartUtc = $periodNow->copy()->startOfDay()->utc();
        $last30DaysUtc = $periodNow->copy()->subDays(30)->utc();
        $recentActivityUsers = DB::table('lenya_club_xp_ledger')
            ->select('user_id')
            ->where('created_at', '>=', $last30DaysUtc)
            ->union(DB::table('lenya_club_game_attempts')->select('user_id')->where('created_at', '>=', $last30DaysUtc))
            ->union(DB::table('lenya_club_flame_usage')->select('user_id')->where('reserved_at', '>=', $last30DaysUtc))
            ->union(DB::table('lenya_club_qr_codes')->select('user_id')->where('created_at', '>=', $last30DaysUtc))
            ->union(DB::table('lenya_club_posters')->select('user_id')->where('created_at', '>=', $last30DaysUtc))
            ->union(DB::table('lenya_club_user_badges')->select('user_id')->where('created_at', '>=', $last30DaysUtc))
            ->union(DB::table('user_mission_progress')->select('user_id')->where('updated_at', '>=', $last30DaysUtc));

        $campaignMissions = PlatformMission::query()
            ->where('code', 'like', 'start-30d-%')
            ->orderBy('id')
            ->get()
            ->filter(fn (PlatformMission $mission): bool => data_get($mission->requirements, 'campaign') === 'start-30d-route-v1')
            ->values();
        $campaignMissionIds = $campaignMissions->modelKeys();
        $campaignProgressByMission = collect();
        $campaignParticipantCount = 0;
        $campaignCompletedParticipantCount = 0;

        if ($campaignMissionIds !== []) {
            $participantSummary = DB::table('user_mission_progress')
                ->whereIn('platform_mission_id', $campaignMissionIds)
                ->selectRaw('COUNT(DISTINCT user_id) as participants')
                ->selectRaw("COUNT(DISTINCT CASE WHEN status = 'completed' THEN user_id END) as completed_participants")
                ->first();

            $campaignParticipantCount = (int) ($participantSummary?->participants ?? 0);
            $campaignCompletedParticipantCount = (int) ($participantSummary?->completed_participants ?? 0);

            $campaignProgressByMission = DB::table('user_mission_progress')
                ->select('platform_mission_id')
                ->selectRaw('COUNT(DISTINCT user_id) as participants')
                ->selectRaw("COUNT(DISTINCT CASE WHEN status = 'completed' THEN user_id END) as completed")
                ->selectRaw("COUNT(DISTINCT CASE WHEN status = 'submitted' THEN user_id END) as submitted")
                ->selectRaw("COUNT(DISTINCT CASE WHEN status = 'available' THEN user_id END) as available")
                ->whereIn('platform_mission_id', $campaignMissionIds)
                ->groupBy('platform_mission_id')
                ->get()
                ->keyBy('platform_mission_id');
        }

        $campaignMissionRows = $campaignMissions->map(function (PlatformMission $mission) use ($campaignProgressByMission): array {
            $counts = $campaignProgressByMission->get($mission->getKey());

            return [
                'id' => (int) $mission->getKey(),
                'code' => $mission->code,
                'title' => $mission->title,
                'pointsReward' => (int) $mission->points_reward,
                'optional' => (bool) data_get($mission->requirements, 'optional', false),
                'participants' => (int) ($counts?->participants ?? 0),
                'completed' => (int) ($counts?->completed ?? 0),
                'submitted' => (int) ($counts?->submitted ?? 0),
                'available' => (int) ($counts?->available ?? 0),
            ];
        })->values()->all();

        // The immutable platform points ledger is the source of truth. Do not
        // reconstruct historical awards from today's mission configuration.
        $campaignPointsAwarded = $campaignMissionIds === []
            ? 0
            : (int) DB::table('user_points_ledger')
                ->where('source_type', 'platform_mission')
                ->whereIn('source_id', $campaignMissionIds)
                ->where('entry_type', 'mission_award')
                ->where('points_delta', '>', 0)
                ->sum('points_delta');

        $campaignReward = PlatformReward::query()
            ->where('code', 'start-30d-route-v1')
            ->first();

        $redemptionCounts = collect();
        $grantCounts = collect();

        if ($campaignReward) {
            $redemptionCounts = RewardRedemption::query()
                ->where('platform_reward_id', $campaignReward->getKey())
                ->select('status')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('status')
                ->get()
                ->mapWithKeys(static fn ($row): array => [$row->status => (int) $row->total]);

            $grantCounts = DB::table('subscription_reward_grants as grants')
                ->join('reward_redemptions as redemptions', 'redemptions.id', '=', 'grants.source_redemption_id')
                ->where('redemptions.platform_reward_id', $campaignReward->getKey())
                ->select('grants.status')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('grants.status')
                ->get()
                ->mapWithKeys(static fn ($row): array => [$row->status => (int) $row->total]);
        }

        $campaignReport = [
            'key' => 'start-30d-route-v1',
            'title' => 'دریافت ۳۰ روز پلن Start',
            'goalPoints' => 1000,
            'maxPoints' => (int) $campaignMissions->sum('points_reward'),
            'missionCount' => $campaignMissions->count(),
            'participants' => $campaignParticipantCount,
            'participantsWithCompletedMission' => $campaignCompletedParticipantCount,
            'pointsAwarded' => (int) $campaignPointsAwarded,
            'missions' => $campaignMissionRows,
            'reward' => [
                'title' => $campaignReward?->title,
                'pointsCost' => (int) ($campaignReward?->points_cost ?? 1000),
                'durationDays' => (int) ($campaignReward?->duration_days ?? 30),
                'redemptions' => [
                    'active' => (int) $redemptionCounts->get('active', 0),
                    'scheduled' => (int) $redemptionCounts->get('scheduled', 0),
                    'voucher' => (int) $redemptionCounts->get('voucher', 0),
                    'other' => (int) $redemptionCounts->except(['active', 'scheduled', 'voucher'])->sum(),
                ],
                'grants' => [
                    'active' => (int) $grantCounts->get('active', 0),
                    'scheduled' => (int) $grantCounts->get('scheduled', 0),
                    'voucher' => (int) $grantCounts->get('voucher', 0),
                    'other' => (int) $grantCounts->except(['active', 'scheduled', 'voucher'])->sum(),
                ],
            ],
        ];

        $recentEvents = PlatformMissionAuditEvent::query()
            ->where('event_key', 'like', 'club.%')
            ->latest('occurred_at')
            ->limit(20)
            ->get(['id', 'actor_user_id', 'event_key', 'subject_type', 'subject_id', 'occurred_at'])
            ->map(fn (PlatformMissionAuditEvent $event): array => [
                'id' => (int) $event->getKey(),
                'actorUserId' => (int) $event->actor_user_id,
                'eventKey' => $event->event_key,
                'subjectType' => $event->subject_type ? class_basename($event->subject_type) : null,
                'subjectId' => $event->subject_id === null ? null : (int) $event->subject_id,
                'occurredAt' => $event->occurred_at?->toIso8601String(),
            ])->values()->all();

        return Inertia::render('admin/growth/club/index', [
            'levels' => $levels,
            'badges' => $badges,
            'posterTemplates' => $posterTemplates,
            'gameScenarios' => $gameScenarios,
            'campaign' => $campaignReport,
            'settings' => [
                'enabled' => $this->setting('enabled', true),
                'dailyXpCap' => $this->setting('daily_xp_cap', 500),
                'weeklyXpCap' => $this->setting('weekly_xp_cap', 2000),
                'flameLabEnabled' => $this->setting('flame_lab_enabled', true),
                'qrEnabled' => $this->setting('qr_enabled', true),
                'posterEnabled' => $this->setting('poster_enabled', true),
                'dailyFlameLabLimit' => $this->setting('daily_flame_lab_limit', 20),
                'inventoryGameEnabled' => $this->setting('inventory_game_enabled', true),
                'financialGameEnabled' => $this->setting('financial_game_enabled', true),
            ],
            'stats' => [
                'activeUsers30d' => DB::query()->fromSub($recentActivityUsers, 'club_recent_users')->count(),
                'xpDistributed' => (int) LenyaClubXpLedger::query()->where('xp_delta', '>', 0)->sum('xp_delta'),
                'xpToday' => (int) LenyaClubXpLedger::query()->where('xp_delta', '>', 0)->where('created_at', '>=', $todayStartUtc)->sum('xp_delta'),
                'activeMissions' => PlatformMission::query()->where('status', 'active')->count(),
                'completedMissions' => UserMissionProgress::query()->where('status', 'completed')->count(),
                'gameScenarios' => LenyaClubGameScenario::query()->count(),
                'activeGameScenarios' => LenyaClubGameScenario::query()->where('is_active', true)->count(),
                'badgesAwarded' => LenyaClubUserBadge::query()->count(),
                'gameAttempts' => LenyaClubGameAttempt::query()->count(),
                'correctGameAttempts' => LenyaClubGameAttempt::query()->where('status', 'completed')->where('is_correct', true)->count(),
                'qrCodesCreated' => LenyaClubQrCode::query()->count(),
                'postersCreated' => LenyaClubPoster::query()->count(),
                'flameUsesToday' => LenyaClubFlameUsage::query()->whereDate('usage_date', $periodNow->toDateString())->count(),
            ],
            'recentEvents' => $recentEvents,
        ]);
    }

    public function storeLevel(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'min:2', 'max:80', 'regex:/^[a-z][a-z0-9_]*$/', 'unique:lenya_club_levels,level_key'],
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'min_xp' => ['required', 'integer', 'min:0', 'max:1000000000', 'unique:lenya_club_levels,min_xp'],
        ]);
        $level = LenyaClubLevel::query()->create([
            'level_key' => $data['key'], 'title' => $data['title'],
            'min_xp' => $data['min_xp'], 'sort_order' => (int) LenyaClubLevel::query()->max('sort_order') + 1,
            'is_active' => true,
        ]);
        $this->audit($request, 'club.level.created', $level, ['min_xp' => $level->min_xp]);

        return back()->with('success', 'سطح جدید به Lenya Club اضافه شد.');
    }

    public function updateLevel(Request $request, LenyaClubLevel $level): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'min_xp' => ['required', 'integer', 'min:0', 'max:1000000000', Rule::unique('lenya_club_levels', 'min_xp')->ignore($level->getKey())],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ]);
        if ((int) $level->min_xp === 0 && $data['is_active'] === false) {
            throw ValidationException::withMessages(['is_active' => 'سطح پایه با XP صفر باید فعال بماند.']);
        }
        if ((int) $level->min_xp === 0 && (int) $data['min_xp'] !== 0) {
            throw ValidationException::withMessages(['min_xp' => 'سطح پایه باید حداقل XP صفر داشته باشد.']);
        }
        $level->fill($data)->save();
        $this->audit($request, 'club.level.updated', $level, $data);

        return back()->with('success', 'تنظیمات سطح ذخیره شد.');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'daily_xp_cap' => ['required', 'integer', 'min:0', 'max:1000000'],
            'weekly_xp_cap' => ['required', 'integer', 'min:0', 'max:5000000', 'gte:daily_xp_cap'],
            'flame_lab_enabled' => ['required', 'boolean'],
            'qr_enabled' => ['required', 'boolean'],
            'poster_enabled' => ['required', 'boolean'],
            'daily_flame_lab_limit' => ['required', 'integer', 'min:0', 'max:500'],
            'inventory_game_enabled' => ['required', 'boolean'],
            'financial_game_enabled' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($data, $request): void {
            foreach ($data as $key => $value) {
                $setting = [
                    'setting_value' => json_encode($value, JSON_THROW_ON_ERROR),
                    'updated_by' => $request->user()->getKey(),
                    'updated_at' => now(),
                ];
                if (DB::table('lenya_club_settings')->where('setting_key', $key)->exists()) {
                    DB::table('lenya_club_settings')->where('setting_key', $key)->update($setting);
                } else {
                    DB::table('lenya_club_settings')->insert([
                        'setting_key' => $key,
                        ...$setting,
                        'created_at' => now(),
                    ]);
                }
            }
        });
        $this->audit($request, 'club.settings.updated', new LenyaClubLevel, $data);

        return back()->with('success', 'تنظیمات Lenya Club ذخیره شد.');
    }

    public function storePosterTemplate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'min:2', 'max:60', 'regex:/^[a-z][a-z0-9_-]*$/', 'unique:lenya_club_poster_templates,template_key'],
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['required', 'string', 'min:5', 'max:500'],
            'accent_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $template = LenyaClubPosterTemplate::query()->create([
            'template_key' => $data['key'],
            'title' => $data['title'],
            'description' => $data['description'],
            'category' => 'general',
            'accent_color' => strtoupper($data['accent_color']),
            'sort_order' => (int) LenyaClubPosterTemplate::query()->max('sort_order') + 1,
            'is_active' => true,
        ]);

        $this->audit($request, 'club.poster_template.created', $template, ['template_key' => $template->template_key]);

        return back()->with('success', 'قالب پوستر به کتابخانه اضافه شد.');
    }

    public function updatePosterTemplate(Request $request, LenyaClubPosterTemplate $template): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['required', 'string', 'min:5', 'max:500'],
            'accent_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ]);

        if ($data['is_active'] === false && $template->is_active
            && LenyaClubPosterTemplate::query()->where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages([
                'is_active' => 'حداقل یک قالب پوستر باید فعال باقی بماند.',
            ]);
        }

        $template->fill([
            ...$data,
            'accent_color' => strtoupper($data['accent_color']),
        ])->save();

        $this->audit($request, 'club.poster_template.updated', $template, $data);

        return back()->with('success', 'قالب پوستر به‌روزرسانی شد.');
    }

    public function storeGameScenario(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'scenario_key' => ['required', 'string', 'min:2', 'max:100', 'regex:/^[a-z0-9][a-z0-9_-]*$/', 'unique:lenya_club_game_scenarios,scenario_key'],
            'game_key' => ['required', Rule::in(['inventory', 'financial'])],
            'difficulty' => ['required', Rule::in(['easy', 'medium', 'advanced'])],
            'title' => ['required', 'string', 'min:2', 'max:160'],
            'description' => ['required', 'string', 'min:5', 'max:1000'],
            'question' => ['required', 'string', 'min:10', 'max:3000'],
            'scenario_data' => ['required', 'string', 'max:12000', 'json'],
            'steps' => ['nullable', 'string', 'max:60000', 'json'],
            'options' => ['required', 'string', 'max:8000', 'json'],
            'correct_option' => ['required', 'string', 'min:1', 'max:80'],
            'explanation' => ['required', 'string', 'min:5', 'max:3000'],
            'xp_reward' => ['required', 'integer', 'min:0', 'max:500'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:10000'],
            'is_active' => ['required', 'boolean'],
        ]);

        $scenarioData = json_decode($data['scenario_data'], true, 32, JSON_THROW_ON_ERROR);
        $options = json_decode($data['options'], true, 16, JSON_THROW_ON_ERROR);
        $steps = filled($data['steps'] ?? null)
            ? json_decode((string) $data['steps'], true, 32, JSON_THROW_ON_ERROR)
            : null;

        $this->validateScenarioStructure($options, $scenarioData, $data['correct_option']);
        $this->validateScenarioSteps($steps);

        $scenario = LenyaClubGameScenario::query()->create([
            ...$data,
            'scenario_data' => $scenarioData,
            'options' => $options,
            'steps' => $steps,
            'scenario_version' => 1,
            'ruleset_version' => 1,
        ]);

        $this->audit($request, 'club.game_scenario.created', $scenario, [
            'game_key' => $scenario->game_key,
            'scenario_key' => $scenario->scenario_key,
        ]);

        return back()->with('success', 'سناریوی آموزشی ساخته شد.');
    }

    public function updateGameScenario(Request $request, LenyaClubGameScenario $scenario): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:160'],
            'description' => ['required', 'string', 'min:5', 'max:1000'],
            'question' => ['required', 'string', 'min:10', 'max:3000'],
            'scenario_data' => ['required', 'string', 'max:12000', 'json'],
            'steps' => ['nullable', 'string', 'max:60000', 'json'],
            'options' => ['required', 'string', 'max:8000', 'json'],
            'correct_option' => ['required', 'string', 'min:1', 'max:80'],
            'explanation' => ['required', 'string', 'min:5', 'max:3000'],
            'xp_reward' => ['required', 'integer', 'min:0', 'max:500'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:10000'],
            'is_active' => ['required', 'boolean'],
        ]);

        $scenarioData = json_decode($data['scenario_data'], true, 32, JSON_THROW_ON_ERROR);
        $options = json_decode($data['options'], true, 16, JSON_THROW_ON_ERROR);
        $steps = array_key_exists('steps', $data)
            ? (filled($data['steps'])
                ? json_decode((string) $data['steps'], true, 32, JSON_THROW_ON_ERROR)
                : null)
            : $scenario->steps;

        $this->validateScenarioStructure($options, $scenarioData, $data['correct_option']);
        $this->validateScenarioSteps($steps);

        $contentChanged = $scenario->title !== $data['title']
            || $scenario->description !== $data['description']
            || $scenario->question !== $data['question']
            || $scenario->scenario_data !== $scenarioData
            || $scenario->options !== $options
            || $scenario->correct_option !== $data['correct_option']
            || $scenario->explanation !== $data['explanation']
            || (int) $scenario->xp_reward !== (int) $data['xp_reward']
            || $scenario->steps !== $steps;

        $rulesChanged = $scenario->scenario_data !== $scenarioData
            || $scenario->options !== $options
            || $scenario->correct_option !== $data['correct_option']
            || $scenario->explanation !== $data['explanation']
            || (int) $scenario->xp_reward !== (int) $data['xp_reward']
            || $scenario->steps !== $steps;

        $previousScenarioVersion = max(1, (int) $scenario->scenario_version);
        $previousRulesetVersion = max(1, (int) $scenario->ruleset_version);

        $scenario->fill([
            ...$data,
            'scenario_data' => $scenarioData,
            'options' => $options,
            'steps' => $steps,
            'scenario_version' => $previousScenarioVersion + ($contentChanged ? 1 : 0),
            'ruleset_version' => $previousRulesetVersion + ($rulesChanged ? 1 : 0),
        ])->save();

        $this->audit($request, 'club.game_scenario.updated', $scenario, [
            ...$data,
            'previous_scenario_version' => $previousScenarioVersion,
            'scenario_version' => (int) $scenario->scenario_version,
            'previous_ruleset_version' => $previousRulesetVersion,
            'ruleset_version' => (int) $scenario->ruleset_version,
        ]);

        return back()->with('success', 'سناریوی آموزشی به‌روزرسانی شد.');
    }

    private function validateScenarioSteps(mixed $steps): void
    {
        if ($steps === null) {
            return;
        }

        if (! is_array($steps) || ! array_is_list($steps) || count($steps) < 2 || count($steps) > 12) {
            throw ValidationException::withMessages([
                'steps' => 'سناریوی چندمرحله‌ای باید بین ۲ تا ۱۲ مرحله داشته باشد.',
            ]);
        }

        $keys = [];
        foreach ($steps as $index => $step) {
            if (! is_array($step)) {
                throw ValidationException::withMessages(['steps' => 'ساختار هر مرحله باید یک شیء JSON باشد.']);
            }

            $key = $step['key'] ?? null;
            $title = $step['title'] ?? null;
            $question = $step['question'] ?? null;
            $scenarioData = $step['scenario_data'] ?? [];
            $options = $step['options'] ?? null;
            $correctOption = $step['correct_option'] ?? null;
            $explanation = $step['explanation'] ?? null;

            if (! is_string($key) || preg_match('/^[a-zA-Z0-9_-]{1,80}$/', $key) !== 1
                || in_array($key, $keys, true)) {
                throw ValidationException::withMessages([
                    'steps' => 'کلید مراحل باید معتبر و یکتا باشد.',
                ]);
            }
            if (! is_string($title) || mb_strlen(trim($title)) < 2 || mb_strlen($title) > 160
                || ! is_string($question) || mb_strlen(trim($question)) < 10 || mb_strlen($question) > 3000
                || ! is_string($explanation) || mb_strlen(trim($explanation)) < 5 || mb_strlen($explanation) > 3000) {
                throw ValidationException::withMessages([
                    'steps' => 'عنوان، پرسش و توضیح آموزشی هر مرحله باید کامل باشند.',
                ]);
            }
            if (! is_array($scenarioData) || ($scenarioData !== [] && array_is_list($scenarioData))) {
                throw ValidationException::withMessages([
                    'steps' => 'داده‌های هر مرحله باید یک شیء JSON باشد.',
                ]);
            }
            if (! is_string($correctOption) || $correctOption === '') {
                throw ValidationException::withMessages([
                    'steps' => 'کلید پاسخ صحیح هر مرحله الزامی است.',
                ]);
            }

            $this->validateScenarioStructure($options, $scenarioData ?: ['step' => $index + 1], $correctOption);
            $keys[] = $key;
        }
    }

    private function validateScenarioStructure(mixed $options, mixed $scenarioData, string $correctOption): void
    {
        if (is_array($scenarioData) === false || array_is_list($scenarioData)) {
            throw ValidationException::withMessages([
                'scenario_data' => 'اطلاعات سناریو باید یک شیء JSON معتبر باشد.',
            ]);
        }

        if (is_array($options) === false || array_is_list($options) === false || count($options) < 2 || count($options) > 6) {
            throw ValidationException::withMessages([
                'options' => 'هر سناریو باید بین ۲ تا ۶ گزینه داشته باشد.',
            ]);
        }

        $keys = [];
        foreach ($options as $option) {
            if (is_array($option) === false
                || is_string($option['key'] ?? null) === false
                || preg_match('/^[a-zA-Z0-9_-]{1,80}$/', $option['key']) !== 1
                || is_string($option['label'] ?? null) === false
                || trim($option['label']) === ''
                || mb_strlen($option['label']) > 500) {
                throw ValidationException::withMessages([
                    'options' => 'هر گزینه باید کلید یکتا و متن معتبر داشته باشد.',
                ]);
            }

            $keys[] = $option['key'];
        }

        if (count($keys) !== count(array_unique($keys)) || in_array($correctOption, $keys, true) === false) {
            throw ValidationException::withMessages([
                'correct_option' => 'گزینه صحیح باید یکی از گزینه‌های یکتای همین سناریو باشد.',
            ]);
        }
    }

    public function storeBadge(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'min:2', 'max:80', 'regex:/^[a-z][a-z0-9_-]*$/', 'unique:lenya_club_badges,badge_key'],
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['required', 'string', 'min:5', 'max:500'],
            'icon' => ['required', 'string', 'min:2', 'max:60', 'regex:/^[a-z0-9-]+$/'],
            'criteria' => ['required', 'string', 'max:1000', 'json'],
        ]);

        $criteria = $this->decodeBadgeCriteria($data['criteria']);
        $badge = LenyaClubBadge::query()->create([
            'badge_key' => $data['key'],
            'title' => $data['title'],
            'description' => $data['description'],
            'icon' => $data['icon'],
            'criteria' => $criteria,
            'sort_order' => (int) LenyaClubBadge::query()->max('sort_order') + 1,
            'is_active' => true,
        ]);

        $this->audit($request, 'club.badge.created', $badge, ['criteria' => $criteria]);

        return back()->with('success', 'نشان جدید به باشگاه اضافه شد.');
    }

    public function updateBadge(Request $request, LenyaClubBadge $badge): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['required', 'string', 'min:5', 'max:500'],
            'icon' => ['required', 'string', 'min:2', 'max:60', 'regex:/^[a-z0-9-]+$/'],
            'criteria' => ['required', 'string', 'max:1000', 'json'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ]);

        $criteria = $this->decodeBadgeCriteria($data['criteria']);
        $badge->fill([...$data, 'criteria' => $criteria])->save();
        $this->audit($request, 'club.badge.updated', $badge, $data);

        return back()->with('success', 'تنظیمات نشان به‌روزرسانی شد.');
    }

    private function decodeBadgeCriteria(string $raw): array
    {
        try {
            $criteria = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ValidationException::withMessages([
                'criteria' => 'شرط نشان باید JSON معتبر باشد.',
            ]);
        }

        $allowed = [
            'min_xp',
            'completed_missions',
            'correct_games',
            'inventory_correct',
            'financial_correct',
        ];

        if (is_array($criteria) === false || array_is_list($criteria) || $criteria === [] || count($criteria) > count($allowed)) {
            throw ValidationException::withMessages([
                'criteria' => 'شرط نشان باید یک شیء JSON با حداقل یک معیار داشته باشد.',
            ]);
        }

        foreach ($criteria as $key => $threshold) {
            if (in_array($key, $allowed, true) === false
                || is_int($threshold) === false
                || $threshold < 1
                || $threshold > 1000000000) {
                throw ValidationException::withMessages([
                    'criteria' => 'معیار نشان یا مقدار آن معتبر نیست.',
                ]);
            }
        }

        return $criteria;
    }

    private function setting(string $key, mixed $default): mixed
    {
        $value = DB::table('lenya_club_settings')->where('setting_key', $key)->value('setting_value');
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return $decoded ?? $default;
    }

    private function audit(Request $request, string $event, Model $subject, array $metadata = []): void
    {
        PlatformMissionAuditEvent::query()->create([
            'actor_user_id' => $request->user()->getKey(), 'event_key' => $event,
            'subject_type' => $subject::class, 'subject_id' => $subject->exists ? $subject->getKey() : null,
            'metadata' => $metadata, 'occurred_at' => now(),
        ]);
    }
}
