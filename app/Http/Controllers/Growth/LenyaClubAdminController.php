<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\LenyaClubLevel;
use App\Models\LenyaClubPosterTemplate;
use App\Models\LenyaClubXpLedger;
use App\Models\PlatformMission;
use App\Models\PlatformMissionAuditEvent;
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
        $levels = LenyaClubLevel::query()->orderBy('min_xp')->orderBy('sort_order')->get()
            ->map(fn (LenyaClubLevel $level): array => [
                'id' => (int) $level->getKey(), 'key' => $level->level_key,
                'title' => $level->title, 'minXp' => (int) $level->min_xp,
                'sortOrder' => (int) $level->sort_order, 'isActive' => (bool) $level->is_active,
            ]);
        $posterTemplates = LenyaClubPosterTemplate::query()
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
                'postersCount' => $template->posters()->count(),
            ]);
        return Inertia::render('admin/growth/club/index', [
            'levels' => $levels,
            'posterTemplates' => $posterTemplates,
            'settings' => [
                'enabled' => $this->setting('enabled', true),
                'dailyXpCap' => $this->setting('daily_xp_cap', 500),
                'weeklyXpCap' => $this->setting('weekly_xp_cap', 2000),
                'flameLabEnabled' => $this->setting('flame_lab_enabled', true),
                'qrEnabled' => $this->setting('qr_enabled', true),
                'posterEnabled' => $this->setting('poster_enabled', true),
                'dailyFlameLabLimit' => $this->setting('daily_flame_lab_limit', 20),
            ],
            'stats' => [
                'activeUsers30d' => LenyaClubXpLedger::query()->where('created_at', '>=', now()->subDays(30))->distinct('user_id')->count('user_id'),
                'xpDistributed' => (int) LenyaClubXpLedger::query()->where('xp_delta', '>', 0)->sum('xp_delta'),
                'xpToday' => (int) LenyaClubXpLedger::query()->where('xp_delta', '>', 0)->where('created_at', '>=', now()->startOfDay())->sum('xp_delta'),
                'activeMissions' => PlatformMission::query()->where('status', 'active')->count(),
                'completedMissions' => UserMissionProgress::query()->where('status', 'completed')->count(),
            ],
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
        if ((int) $level->min_xp === 0 && ! $data['is_active']) {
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

        if (! $data['is_active'] && $template->is_active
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
