<?php

namespace App\Http\Controllers\Announcements;

use App\Http\Controllers\Controller;
use App\Models\PlatformAnnouncement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

final class AnnouncementInboxController extends Controller
{
    public function index(Request $request): Response
    {
        $tablesReady = Schema::hasTable('platform_announcements')
            && Schema::hasTable('platform_announcement_user');

        if (! $tablesReady) {
            return Inertia::render('announcements/index', [
                'inbox' => [
                    'data' => [],
                    'links' => [],
                    'total' => 0,
                ],
                'unreadCount' => 0,
                'setupRequired' => true,
                'bulkResult' => $request->session()->get('announcements_bulk_result'),
            ]);
        }

        $userId = $request->user()->getKey();

        return Inertia::render('announcements/index', [
            'inbox' => DB::table('platform_announcement_user as recipient')
                ->join('platform_announcements as announcement', 'announcement.id', '=', 'recipient.announcement_id')
                ->where('recipient.user_id', $userId)
                ->select('announcement.id', 'announcement.title', 'announcement.body', 'announcement.created_at', 'recipient.read_at')
                ->orderByDesc('announcement.created_at')->paginate(20)->withQueryString(),
            'unreadCount' => DB::table('platform_announcement_user')->where('user_id', $userId)->whereNull('read_at')->count(),
            'setupRequired' => false,
            'bulkResult' => $request->session()->get('announcements_bulk_result'),
        ]);
    }

    public function markRead(Request $request, PlatformAnnouncement $announcement): RedirectResponse
    {
        DB::table('platform_announcement_user')->where('announcement_id', $announcement->getKey())
            ->where('user_id', $request->user()->getKey())->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return back();
    }

    public function markSelectedRead(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('platform_announcement_user')) {
            return back()->withErrors([
                'announcements' => __('announcements.setup_required'),
            ]);
        }

        $validated = $request->validate([
            'announcement_ids' => ['required', 'array', 'min:1', 'max:50'],
            'announcement_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);

        $userId = (int) $request->user()->getKey();
        $results = [];

        foreach ($validated['announcement_ids'] as $announcementId) {
            $result = DB::transaction(function () use ($announcementId, $userId): array {
                $recipient = DB::table('platform_announcement_user as recipient')
                    ->join('platform_announcements as announcement', 'announcement.id', '=', 'recipient.announcement_id')
                    ->where('recipient.announcement_id', (int) $announcementId)
                    ->where('recipient.user_id', $userId)
                    ->lockForUpdate()
                    ->first([
                        'recipient.announcement_id',
                        'recipient.read_at',
                        'announcement.title',
                    ]);

                if (! $recipient) {
                    return [
                        'announcementId' => (int) $announcementId,
                        'title' => 'اعلان نامشخص',
                        'outcome' => 'failed',
                        'message' => __('announcements.bulk.not_found'),
                    ];
                }

                if ($recipient->read_at !== null) {
                    return [
                        'announcementId' => (int) $announcementId,
                        'title' => $recipient->title,
                        'outcome' => 'unchanged',
                        'message' => __('announcements.bulk.already_read'),
                    ];
                }

                DB::table('platform_announcement_user')
                    ->where('announcement_id', (int) $announcementId)
                    ->where('user_id', $userId)
                    ->whereNull('read_at')
                    ->update([
                        'read_at' => now(),
                        'updated_at' => now(),
                    ]);

                return [
                    'announcementId' => (int) $announcementId,
                    'title' => $recipient->title,
                    'outcome' => 'updated',
                    'message' => __('announcements.bulk.marked_read'),
                ];
            });

            $results[] = $result;
        }

        $summary = [
            'requested' => count($results),
            'updated' => count(array_filter(
                $results,
                static fn (array $item): bool => $item['outcome'] === 'updated',
            )),
            'unchanged' => count(array_filter(
                $results,
                static fn (array $item): bool => $item['outcome'] === 'unchanged',
            )),
            'failed' => count(array_filter(
                $results,
                static fn (array $item): bool => $item['outcome'] === 'failed',
            )),
            'items' => $results,
        ];

        return back()->with('announcements_bulk_result', $summary);
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('platform_announcement_user')) {
            return back();
        }

        DB::table('platform_announcement_user')->where('user_id', $request->user()->getKey())
            ->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return back()->with('success', __('announcements.mark_all_read'));
    }
}
