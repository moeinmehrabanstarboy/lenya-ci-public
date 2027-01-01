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
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'view' => ['nullable', 'in:all,unread,archived'],
            'category' => ['nullable', 'in:all,product,workspace,billing,security'],
        ]);
        $search = trim((string) ($validated['q'] ?? ''));
        $view = $validated['view'] ?? 'all';
        $category = $validated['category'] ?? 'all';
        $tablesReady = Schema::hasTable('platform_announcements')
            && Schema::hasTable('platform_announcement_user')
            && Schema::hasColumn('platform_announcement_user', 'archived_at')
            && Schema::hasColumn('platform_announcements', 'category');

        if (! $tablesReady) {
            return Inertia::render('announcements/index', [
                'inbox' => [
                    'data' => [],
                    'links' => [],
                    'total' => 0,
                ],
                'unreadCount' => 0,
                'filters' => ['q' => $search, 'view' => $view, 'category' => $category],
                'setupRequired' => true,
                'bulkResult' => $request->session()->get('announcements_bulk_result'),
            ]);
        }

        $userId = $request->user()->getKey();

        $inboxQuery = DB::table('platform_announcement_user as recipient')
            ->join('platform_announcements as announcement', 'announcement.id', '=', 'recipient.announcement_id')
            ->where('recipient.user_id', $userId);

        if ($view === 'archived') {
            $inboxQuery->whereNotNull('recipient.archived_at');
        } else {
            $inboxQuery->whereNull('recipient.archived_at');

            if ($view === 'unread') {
                $inboxQuery->whereNull('recipient.read_at');
            }
        }

        if ($category !== 'all') {
            $inboxQuery->where(function ($query) use ($category): void {
                $query->where('announcement.category', $category);

                if ($category !== 'security') {
                    $query->orWhere('announcement.category', 'security');
                }
            });
        }

        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $inboxQuery->where(function ($query) use ($pattern): void {
                $query->where('announcement.title', 'like', $pattern)
                    ->orWhere('announcement.body', 'like', $pattern);
            });
        }

        return Inertia::render('announcements/index', [
            'inbox' => $inboxQuery
                ->select(
                    'announcement.id',
                    'announcement.title',
                    'announcement.body',
                    'announcement.created_at',
                    'announcement.category',
                    'recipient.read_at',
                    'recipient.archived_at',
                )
                ->orderByDesc('announcement.created_at')
                ->paginate(20)
                ->withQueryString(),
            'unreadCount' => DB::table('platform_announcement_user')
                ->where('user_id', $userId)
                ->whereNull('archived_at')
                ->whereNull('read_at')
                ->count(),
            'filters' => ['q' => $search, 'view' => $view, 'category' => $category],
            'setupRequired' => false,
            'bulkResult' => $request->session()->get('announcements_bulk_result'),
        ]);
    }

    public function markRead(Request $request, PlatformAnnouncement $announcement): RedirectResponse
    {
        if (! $this->archiveSchemaReady()) {
            return back()->withErrors([
                'announcement_action' => __('announcements.setup_required'),
            ]);
        }

        DB::table('platform_announcement_user')
            ->where('announcement_id', $announcement->getKey())
            ->where('user_id', $request->user()->getKey())
            ->whereNull('archived_at')
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return back();
    }

    public function archive(Request $request, int $announcement): RedirectResponse
    {
        return $this->setArchived($request, $announcement, true);
    }

    public function restore(Request $request, int $announcement): RedirectResponse
    {
        return $this->setArchived($request, $announcement, false);
    }

    private function setArchived(
        Request $request,
        int $announcementId,
        bool $archived,
    ): RedirectResponse {
        if (! $this->archiveSchemaReady()) {
            return back()->withErrors([
                'announcement_action' => __('announcements.setup_required'),
            ]);
        }

        DB::table('platform_announcement_user')
            ->where('announcement_id', $announcementId)
            ->where('user_id', $request->user()->getKey())
            ->update([
                'archived_at' => $archived ? now() : null,
                'updated_at' => now(),
            ]);

        return back();
    }

    private function archiveSchemaReady(): bool
    {
        return Schema::hasTable('platform_announcements')
            && Schema::hasTable('platform_announcement_user')
            && Schema::hasColumn('platform_announcement_user', 'archived_at');
    }

    public function markSelectedRead(Request $request): RedirectResponse
    {
        if (! $this->archiveSchemaReady()) {
            return back()->withErrors([
                'announcement_action' => __('announcements.setup_required'),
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
                        'recipient.archived_at',
                        'announcement.category',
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

                if ($recipient->category === 'security') {
                    return [
                        'announcementId' => (int) $announcementId,
                        'title' => $recipient->title,
                        'outcome' => 'failed',
                        'message' => __('announcements.bulk.security_required'),
                    ];
                }

                if ($recipient->archived_at !== null) {
                    return [
                        'announcementId' => (int) $announcementId,
                        'title' => $recipient->title,
                        'outcome' => 'failed',
                        'message' => __('announcements.bulk.archived'),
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
                    ->whereNull('archived_at')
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
            'action' => 'read',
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


    public function archiveSelected(Request $request): RedirectResponse
    {
        if (! $this->archiveSchemaReady()) {
            return back()->withErrors([
                'announcement_action' => __('announcements.setup_required'),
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
                        'recipient.archived_at',
                        'announcement.category',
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

                if ($recipient->category === 'security') {
                    return [
                        'announcementId' => (int) $announcementId,
                        'title' => $recipient->title,
                        'outcome' => 'failed',
                        'message' => __('announcements.bulk.security_required'),
                    ];
                }

                if ($recipient->archived_at !== null) {
                    return [
                        'announcementId' => (int) $announcementId,
                        'title' => $recipient->title,
                        'outcome' => 'unchanged',
                        'message' => __('announcements.bulk.already_archived'),
                    ];
                }

                DB::table('platform_announcement_user')
                    ->where('announcement_id', (int) $announcementId)
                    ->where('user_id', $userId)
                    ->whereNull('archived_at')
                    ->update([
                        'archived_at' => now(),
                        'updated_at' => now(),
                    ]);

                return [
                    'announcementId' => (int) $announcementId,
                    'title' => $recipient->title,
                    'outcome' => 'updated',
                    'message' => __('announcements.bulk.archived_by_bulk'),
                ];
            });

            $results[] = $result;
        }

        $summary = [
            'action' => 'archive',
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
        if (! $this->archiveSchemaReady()) {
            return back();
        }

        DB::table('platform_announcement_user')
            ->where('user_id', $request->user()->getKey())
            ->whereNull('archived_at')
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return back()->with('success', __('announcements.mark_all_read'));
    }
}
