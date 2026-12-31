<?php

namespace App\Http\Controllers;

use App\Models\LenyaClubPoster;
use App\Models\LenyaClubPosterTemplate;
use App\Models\User;
use App\Services\LenyaClub\LenyaClubExperienceService;
use App\Services\LenyaClub\LenyaClubPosterRenderer;
use App\Services\PlatformMissions\PlatformMissionActivityRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class LenyaClubPosterController extends Controller
{
    public function index(Request $request, LenyaClubPosterRenderer $renderer, LenyaClubExperienceService $experience): Response
    {
        abort_unless($experience->isEnabled() && $experience->settingBool('poster_enabled', true), 404);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $templates = LenyaClubPosterTemplate::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $posters = LenyaClubPoster::query()
            ->with('template:id,template_key,title,accent_color')
            ->where('user_id', $user->getKey())
            ->latest('id')
            ->limit(30)
            ->get();

        $selectedId = filter_var($request->query('selected'), FILTER_VALIDATE_INT);
        $selected = $selectedId
            ? LenyaClubPoster::query()
                ->with('template')
                ->where('user_id', $user->getKey())
                ->whereKey($selectedId)
                ->first()
            : null;

        $selectedTemplate = $selected?->template;
        $selectedData = $selected?->design_data;

        return Inertia::render('club/poster/index', [
            'templates' => $templates->map(fn (LenyaClubPosterTemplate $template): array => [
                'key' => $template->template_key,
                'title' => $template->title,
                'description' => $template->description,
                'accentColor' => $template->accent_color,
            ])->values()->all(),
            'posters' => $posters->map(fn (LenyaClubPoster $poster): array => [
                'id' => (int) $poster->getKey(),
                'title' => $poster->title,
                'canvasSize' => $poster->canvas_size,
                'templateTitle' => $poster->template?->title,
                'createdAt' => $poster->created_at?->toIso8601String(),
            ])->values()->all(),
            'selected' => $selected && $selectedTemplate ? [
                'id' => (int) $selected->getKey(),
                'title' => $selected->title,
                'design' => $selectedData,
                'templateKey' => $selectedTemplate->template_key,
                'svgDataUri' => 'data:image/svg+xml;base64,'.base64_encode(
                    $renderer->render($selectedData, $selectedTemplate->template_key, $selectedTemplate->accent_color),
                ),
            ] : null,
        ]);
    }

    public function store(Request $request, LenyaClubExperienceService $experience, PlatformMissionActivityRecorder $activities): RedirectResponse
    {
        abort_unless($experience->isEnabled() && $experience->settingBool('poster_enabled', true), 404);

        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'template_key' => ['required', 'string', 'exists:lenya_club_poster_templates,template_key'],
            'canvas_size' => ['required', Rule::in(['portrait', 'square', 'story'])],
            'brand' => ['nullable', 'string', 'max:60'],
            'headline' => ['required', 'string', 'min:2', 'max:100'],
            'body' => ['nullable', 'string', 'max:500'],
            'call_to_action' => ['nullable', 'string', 'max:60'],
            'foreground_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'background_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $template = LenyaClubPosterTemplate::query()
            ->where('template_key', $data['template_key'])
            ->where('is_active', true)
            ->firstOrFail();

        $design = [
            'brand' => $data['brand'] ?? 'LENYA',
            'headline' => $data['headline'],
            'body' => $data['body'] ?? '',
            'call_to_action' => $data['call_to_action'] ?? 'بیشتر بدانید',
            'foreground_color' => strtoupper($data['foreground_color']),
            'background_color' => strtoupper($data['background_color']),
            'accent_color' => strtoupper($data['accent_color']),
            'canvas_size' => $data['canvas_size'],
        ];

        if ($this->contrastRatio($data['foreground_color'], $data['background_color']) < 4.5) {
            throw ValidationException::withMessages([
                'foreground_color' => 'برای خوانایی متن، کنتراست رنگ متن و زمینه باید حداقل ۴٫۵ باشد.',
            ]);
        }

        $poster = LenyaClubPoster::query()->create([
            'user_id' => $request->user()->getKey(),
            'template_id' => $template->getKey(),
            'title' => $data['title'],
            'canvas_size' => $data['canvas_size'],
            'design_data' => $design,
        ]);

        $activities->record($request->user(), 'poster', (int) $poster->getKey());

        return to_route('club.poster.index', ['selected' => $poster->getKey()])
            ->with('success', 'طرح پوستر ذخیره شد.');
    }

    public function download(Request $request, int $poster, LenyaClubPosterRenderer $renderer, LenyaClubExperienceService $experience): StreamedResponse
    {
        abort_unless($experience->isEnabled() && $experience->settingBool('poster_enabled', true), 404);

        $design = LenyaClubPoster::query()
            ->with('template')
            ->where('user_id', $request->user()->getKey())
            ->whereKey($poster)
            ->firstOrFail();

        abort_unless($design->template !== null, 404);

        $svg = $renderer->render(
            $design->design_data,
            $design->template->template_key,
            $design->template->accent_color,
        );

        return response()->streamDownload(
            static function () use ($svg): void {
                echo $svg;
            },
            'lenya-poster-'.$design->getKey().'.svg',
            [
                'Content-Type' => 'image/svg+xml; charset=UTF-8',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
            ],
        );
    }

    public function destroy(Request $request, int $poster, LenyaClubExperienceService $experience): RedirectResponse
    {
        abort_unless($experience->isEnabled() && $experience->settingBool('poster_enabled', true), 404);

        $design = LenyaClubPoster::query()
            ->where('user_id', $request->user()->getKey())
            ->whereKey($poster)
            ->firstOrFail();

        $design->delete();

        return to_route('club.poster.index')->with('success', 'طرح از فهرست شخصی حذف شد.');
    }

    private function contrastRatio(string $foreground, string $background): float
    {
        $a = $this->relativeLuminance($foreground);
        $b = $this->relativeLuminance($background);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    private function relativeLuminance(string $hex): float
    {
        $value = ltrim($hex, '#');
        $channels = [
            hexdec(substr($value, 0, 2)),
            hexdec(substr($value, 2, 2)),
            hexdec(substr($value, 4, 2)),
        ];
        $linear = array_map(static function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.04045
                ? $value / 12.92
                : (($value + 0.055) / 1.055) ** 2.4;
        }, $channels);

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }
}
