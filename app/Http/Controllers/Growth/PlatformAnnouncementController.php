<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Models\PlatformAnnouncement;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformAnnouncementController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizePlatformAdmin((int) $request->user()->getKey());

        $tablesReady = Schema::hasTable('platform_announcements')
            && Schema::hasTable('platform_announcement_user');

        return Inertia::render('admin/growth/announcements/index', [
            'announcementHistory' => $tablesReady
                ? PlatformAnnouncement::query()->with('creator:id,name')->withCount('recipients')->orderByDesc('created_at')->paginate(12)
                : ['data' => [], 'links' => [], 'total' => 0],
            'stats' => [
                'announcements' => $tablesReady ? PlatformAnnouncement::query()->count() : 0,
                'users' => User::query()->count(),
            ],
            'setupRequired' => ! $tablesReady,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:180'],
            'body' => ['required', 'string', 'min:5', 'max:5000'],
        ]);

        $actorId = (int) $request->user()->getKey();

        DB::transaction(function () use ($actorId, $data): void {
            $actor = $this->authorizePlatformAdmin($actorId, true);
            $announcement = PlatformAnnouncement::query()->create([...$data, 'created_by' => $actor->getKey()]);
            User::query()->select('id')->orderBy('id')->chunkById(500, function ($users) use ($announcement): void {
                $now = now();
                $rows = $users->map(fn (User $user): array => [
                    'announcement_id' => $announcement->getKey(),
                    'user_id' => $user->getKey(),
                    'read_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();
                if ($rows !== []) {
                    DB::table('platform_announcement_user')->insertOrIgnore($rows);
                }
            });
        }, 3);

        return back()->with('success', 'اعلان برای همه کاربران ارسال شد.');
    }
    private function authorizePlatformAdmin(int $userId, bool $forUpdate = false): User
    {
        $query = User::query()->whereKey($userId);

        if ($forUpdate) {
            $query->lockForUpdate();
        }

        $user = $query->firstOrFail();
        $allowedIds = config('growth.platform_admin_ids', []);

        if ($user->disabled_at !== null || ! in_array((int) $user->getKey(), $allowedIds, true)) {
            throw new AuthorizationException('An enabled allowlisted platform administrator is required.');
        }

        return $user;
    }

}
