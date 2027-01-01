<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\PlatformAnnouncement;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use JsonException;

final class PlatformAnnouncementController extends Controller
{
    public function index(): Response
    {
        $ready = Schema::hasTable('platform_announcements')
            && Schema::hasTable('platform_announcement_user')
            && Schema::hasColumn('platform_announcements', 'category');

        return Inertia::render('admin/growth/announcements/index', [
            'announcementHistory' => $ready
                ? PlatformAnnouncement::query()
                    ->with('creator:id,name')
                    ->withCount('recipients')
                    ->orderByDesc('created_at')
                    ->paginate(12)
                : ['data' => [], 'links' => [], 'total' => 0],
            'stats' => [
                'announcements' => $ready ? PlatformAnnouncement::query()->count() : 0,
                'users' => User::query()->count(),
            ],
            'setupRequired' => ! $ready,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:180'],
            'body' => ['required', 'string', 'min:5', 'max:5000'],
            'category' => ['nullable', 'string', Rule::in(PlatformAnnouncement::CATEGORIES)],
        ]);
        $category = $data['category'] ?? 'product';

        DB::transaction(function () use ($request, $data, $category): void {
            $announcement = PlatformAnnouncement::query()->create([
                'title' => $data['title'],
                'body' => $data['body'],
                'category' => $category,
                'created_by' => $request->user()->getKey(),
            ]);

            User::query()
                ->leftJoin('user_preferences as notification_preference', function ($join): void {
                    $join->on('notification_preference.user_id', '=', 'users.id')
                        ->where('notification_preference.preference_key', '=', 'notification_preferences');
                })
                ->select(['users.id', 'notification_preference.value as notification_preferences_value'])
                ->orderBy('users.id')
                ->chunkById(500, function ($users) use ($announcement, $category): void {
                    $rows = [];

                    foreach ($users as $user) {
                        if (! $this->shouldDeliverToUser($user->getAttribute('notification_preferences_value'), $category)) {
                            continue;
                        }

                        $rows[] = [
                            'announcement_id' => $announcement->getKey(),
                            'user_id' => $user->getKey(),
                            'read_at' => null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }

                    if ($rows !== []) {
                        DB::table('platform_announcement_user')->insertOrIgnore($rows);
                    }
                }, 'users.id', 'id');
        }, 3);

        return back()->with('success', 'اعلان با توجه به دسته‌بندی و ترجیحات دریافت‌کنندگان ارسال شد.');
    }

    private function shouldDeliverToUser(mixed $encodedPreferences, string $category): bool
    {
        if ($category === PlatformAnnouncement::SECURITY_CATEGORY) {
            return true;
        }

        if (! is_string($encodedPreferences) || $encodedPreferences === '') {
            return true;
        }

        try {
            $preferences = json_decode($encodedPreferences, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return true;
        }

        return ! is_array($preferences) || ($preferences[$category] ?? true) !== false;
    }
}
