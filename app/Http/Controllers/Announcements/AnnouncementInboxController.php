<?php

namespace App\\Http\\Controllers\\Announcements;

use App\\Http\\Controllers\\Controller;
use App\\Models\\PlatformAnnouncement;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;
use Inertia\\Inertia;
use Inertia\\Response;

final class AnnouncementInboxController extends Controller
{
    public function index(Request $request): Response
    {
        $tablesReady = Schema::hasTable('platform_announcements')
            && Schema::hasTable('platform_announcement_user');

        if (! $tablesReady) {
            return Inertia::render('announcements/index', [
                'announcements' => [
                    'data' => [],
                    'links' => [],
                    'total' => 0,
                ],
                'unreadCount' => 0,
                'setupRequired' => true,
            ]);
        }

        $userId = $request->user()->getKey();

        return Inertia::render('announcements/index', [
            'announcements' => DB::table('platform_announcement_user as recipient')
                ->join('platform_announcements as announcement', 'announcement.id', '=', 'recipient.announcement_id')
                ->where('recipient.user_id', $userId)
                ->select('announcement.id', 'announcement.title', 'announcement.body', 'announcement.created_at', 'recipient.read_at')
                ->orderByDesc('announcement.created_at')->paginate(20)->withQueryString(),
            'unreadCount' => DB::table('platform_announcement_user')->where('user_id', $userId)->whereNull('read_at')->count(),
            'setupRequired' => false,
        ]);
    }

    public function markRead(Request $request, PlatformAnnouncement $announcement): RedirectResponse
    {
        DB::table('platform_announcement_user')->where('announcement_id', $announcement->getKey())
            ->where('user_id', $request->user()->getKey())->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return back();
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('platform_announcement_user')) {
            return back();
        }

        DB::table('platform_announcement_user')->where('user_id', $request->user()->getKey())
            ->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'همه اعلان‌ها خوانده‌شده علامت‌گذاری شدند.');
    }
}
