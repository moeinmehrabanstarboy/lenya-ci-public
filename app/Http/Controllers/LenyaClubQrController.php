<?php

namespace App\Http\Controllers;

use App\Models\LenyaClubQrCode;
use App\Models\User;
use App\Services\LenyaClub\LenyaClubExperienceService;
use App\Services\PlatformMissions\PlatformMissionActivityRecorder;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class LenyaClubQrController extends Controller
{
    public function index(Request $request, LenyaClubExperienceService $experience): Response
    {
        abort_unless($experience->isEnabled() && $experience->settingBool('qr_enabled', true), 404);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $codes = LenyaClubQrCode::query()
            ->where('user_id', $user->getKey())
            ->latest('id')
            ->limit(30)
            ->get();

        $selectedId = filter_var($request->query('selected'), FILTER_VALIDATE_INT);
        $selected = $selectedId
            ? LenyaClubQrCode::query()
                ->where('user_id', $user->getKey())
                ->whereKey($selectedId)
                ->first()
            : null;

        return Inertia::render('club/qr/index', [
            'codes' => $codes->map(fn (LenyaClubQrCode $code): array => [
                'id' => (int) $code->getKey(),
                'title' => $code->title,
                'payload' => $code->payload,
                'foregroundColor' => $code->foreground_color,
                'backgroundColor' => $code->background_color,
                'imageSize' => (int) $code->image_size,
                'createdAt' => $code->created_at?->toIso8601String(),
            ])->values()->all(),
            'selected' => $selected ? [
                'id' => (int) $selected->getKey(),
                'title' => $selected->title,
                'payload' => $selected->payload,
                'foregroundColor' => $selected->foreground_color,
                'backgroundColor' => $selected->background_color,
                'imageSize' => (int) $selected->image_size,
                'previewDataUri' => $this->dataUri($selected),
            ] : null,
        ]);
    }

    public function store(Request $request, LenyaClubExperienceService $experience, PlatformMissionActivityRecorder $activities): RedirectResponse
    {
        abort_unless($experience->isEnabled() && $experience->settingBool('qr_enabled', true), 404);

        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'payload' => ['required', 'string', 'min:1', 'max:2048'],
            'foreground_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'background_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'image_size' => ['required', 'integer', Rule::in([256, 512, 1024])],
        ]);

        if (preg_match('/^\s*(?:javascript|data|vbscript):/i', $data['payload'])) {
            throw ValidationException::withMessages([
                'payload' => 'این نوع پیوند برای ساخت QR پذیرفته نمی‌شود.',
            ]);
        }

        if ($this->contrastRatio($data['foreground_color'], $data['background_color']) < 4.5) {
            throw ValidationException::withMessages([
                'foreground_color' => 'برای اسکن مطمئن، کنتراست رنگ QR و پس‌زمینه باید حداقل ۴٫۵ باشد.',
            ]);
        }

        $code = LenyaClubQrCode::query()->create([
            ...$data,
            'user_id' => $request->user()->getKey(),
            'foreground_color' => strtoupper($data['foreground_color']),
            'background_color' => strtoupper($data['background_color']),
        ]);

        $activities->record($request->user(), 'qr', (int) $code->getKey());

        return to_route('club.qr.index', ['selected' => $code->getKey()])
            ->with('success', 'کد QR ساخته و در فضای شخصی ذخیره شد.');
    }

    public function download(Request $request, int $qr, LenyaClubExperienceService $experience): StreamedResponse
    {
        abort_unless($experience->isEnabled() && $experience->settingBool('qr_enabled', true), 404);

        $code = LenyaClubQrCode::query()
            ->where('user_id', $request->user()->getKey())
            ->whereKey($qr)
            ->firstOrFail();

        $svg = $this->svg($code);

        return response()->streamDownload(
            static function () use ($svg): void {
                echo $svg;
            },
            'lenya-qr-'.$code->getKey().'.svg',
            [
                'Content-Type' => 'image/svg+xml; charset=UTF-8',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
            ],
        );
    }

    public function destroy(Request $request, int $qr, LenyaClubExperienceService $experience): RedirectResponse
    {
        abort_unless($experience->isEnabled() && $experience->settingBool('qr_enabled', true), 404);

        $code = LenyaClubQrCode::query()
            ->where('user_id', $request->user()->getKey())
            ->whereKey($qr)
            ->firstOrFail();

        $code->delete();

        return to_route('club.qr.index')->with('success', 'کد QR از فهرست شخصی حذف شد.');
    }

    private function dataUri(LenyaClubQrCode $code): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($this->svg($code));
    }

    private function svg(LenyaClubQrCode $code): string
    {
        $foreground = $this->rgb($code->foreground_color);
        $background = $this->rgb($code->background_color);
        $fill = Fill::uniformColor($background, $foreground);
        $style = new RendererStyle((int) $code->image_size, 4, null, null, $fill);
        $renderer = new ImageRenderer($style, new SvgImageBackEnd());
        $writer = new Writer($renderer);

        return $writer->writeString(
            $code->payload,
            'UTF-8',
            ErrorCorrectionLevel::M(),
        );
    }

    private function rgb(string $hex): Rgb
    {
        $normalized = ltrim($hex, '#');

        return new Rgb(
            hexdec(substr($normalized, 0, 2)),
            hexdec(substr($normalized, 2, 2)),
            hexdec(substr($normalized, 4, 2)),
        );
    }

    private function contrastRatio(string $foreground, string $background): float
    {
        $luminance = fn (string $hex): float => $this->relativeLuminance($hex);
        $a = $luminance($foreground);
        $b = $luminance($background);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    private function relativeLuminance(string $hex): float
    {
        $rgb = $this->rgb($hex);
        $channels = [$rgb->getRed(), $rgb->getGreen(), $rgb->getBlue()];
        $linear = array_map(static function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.04045
                ? $value / 12.92
                : (($value + 0.055) / 1.055) ** 2.4;
        }, $channels);

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }
}
