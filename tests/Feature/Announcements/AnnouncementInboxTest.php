<?php

namespace Tests\Feature\Announcements;

use App\Models\PlatformAnnouncement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class AnnouncementInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_returns_only_announcements_delivered_to_the_authenticated_user(): void
    {
        $recipient = User::factory()->create();
        $otherUser = User::factory()->create();

        $matching = $this->deliver(
            $recipient,
            $recipient,
            'اطلاعیه تمدید اشتراک',
            'جزئیات تمدید اشتراک در این پیام آمده است.',
        );
        $this->deliver(
            $otherUser,
            $otherUser,
            'اطلاعیه تمدید اشتراک دیگر',
            'این اعلان متعلق به حساب دیگری است.',
        );
        $this->deliver(
            $recipient,
            $recipient,
            'به‌روزرسانی عمومی',
            'این پیام با عبارت جست‌وجوشده تطبیق ندارد.',
        );

        $this->actingAs($recipient)
            ->get('/announcements?q=تمدید')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('announcements/index')
                ->where('filters.q', 'تمدید')
                ->where('filters.view', 'all')
                ->has('inbox.data', 1)
                ->where('inbox.data.0.id', $matching->getKey())
                ->where('unreadCount', 2));
    }

    public function test_archive_and_restore_are_scoped_to_each_recipient_and_preserve_read_state(): void
    {
        $recipient = User::factory()->create();
        $otherRecipient = User::factory()->create();
        $readAt = now()->subDay()->format('Y-m-d H:i:s');

        $announcement = $this->deliver(
            $recipient,
            $recipient,
            'اطلاعیه بایگانی',
            'متن اعلان برای آزمایش آرشیو.',
            $readAt,
        );
        $this->attach($announcement, $otherRecipient, $readAt);

        $this->actingAs($recipient)
            ->from('/announcements')
            ->patch(route('announcements.archive', $announcement))
            ->assertRedirect('/announcements');

        $recipientDelivery = DB::table('platform_announcement_user')
            ->where('announcement_id', $announcement->getKey())
            ->where('user_id', $recipient->getKey())
            ->first();

        $otherDelivery = DB::table('platform_announcement_user')
            ->where('announcement_id', $announcement->getKey())
            ->where('user_id', $otherRecipient->getKey())
            ->first();

        $this->assertNotNull($recipientDelivery->archived_at);
        $this->assertSame($readAt, $recipientDelivery->read_at);
        $this->assertNull($otherDelivery->archived_at);
        $this->assertSame($readAt, $otherDelivery->read_at);

        $this->actingAs($recipient)
            ->get('/announcements?view=archived')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.view', 'archived')
                ->has('inbox.data', 1)
                ->where('inbox.data.0.id', $announcement->getKey()));

        $this->actingAs($recipient)
            ->from('/announcements?view=archived')
            ->patch(route('announcements.restore', $announcement))
            ->assertRedirect('/announcements?view=archived');

        $restoredDelivery = DB::table('platform_announcement_user')
            ->where('announcement_id', $announcement->getKey())
            ->where('user_id', $recipient->getKey())
            ->first();

        $this->assertNull($restoredDelivery->archived_at);
        $this->assertSame($readAt, $restoredDelivery->read_at);
        $this->assertNull($otherDelivery->archived_at);
    }

    public function test_user_cannot_archive_an_announcement_not_delivered_to_their_account(): void
    {
        $recipient = User::factory()->create();
        $otherUser = User::factory()->create();
        $announcement = $this->deliver(
            $otherUser,
            $otherUser,
            'اطلاعیه خصوصی',
            'این اعلان برای حساب دیگر ارسال شده است.',
        );

        $this->actingAs($recipient)
            ->from('/announcements')
            ->patch(route('announcements.archive', $announcement))
            ->assertRedirect('/announcements');

        $this->assertDatabaseHas('platform_announcement_user', [
            'announcement_id' => $announcement->getKey(),
            'user_id' => $otherUser->getKey(),
            'archived_at' => null,
        ]);
        $this->assertDatabaseMissing('platform_announcement_user', [
            'announcement_id' => $announcement->getKey(),
            'user_id' => $recipient->getKey(),
        ]);
    }


    public function test_category_filter_keeps_security_announcements_visible_for_other_categories(): void
    {
        $recipient = User::factory()->create();

        $product = $this->deliver(
            $recipient,
            $recipient,
            'اعلان محصول',
            'به‌روزرسانی محصول.',
        );
        $billing = $this->deliver(
            $recipient,
            $recipient,
            'اعلان پرداخت',
            'اطلاعیه پرداخت.',
        );
        $security = $this->deliver(
            $recipient,
            $recipient,
            'اعلان امنیتی',
            'هشدار امنیتی مهم.',
        );

        $timestamps = [
            $product->getKey() => now()->subMinutes(2),
            $billing->getKey() => now()->subMinute(),
            $security->getKey() => now(),
        ];

        foreach ([
            $product->getKey() => 'product',
            $billing->getKey() => 'billing',
            $security->getKey() => 'security',
        ] as $id => $category) {
            DB::table('platform_announcements')
                ->where('id', $id)
                ->update([
                    'category' => $category,
                    'created_at' => $timestamps[$id],
                    'updated_at' => $timestamps[$id],
                ]);
        }

        $this->actingAs($recipient)
            ->get('/announcements?category=billing')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('announcements/index')
                ->where('filters.category', 'billing')
                ->has('inbox.data', 2)
                ->where('inbox.data.0.category', 'security')
                ->where('inbox.data.1.category', 'billing'));

        $this->actingAs($recipient)
            ->get('/announcements?category=security')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.category', 'security')
                ->has('inbox.data', 1)
                ->where('inbox.data.0.category', 'security'));

        $this->actingAs($recipient)
            ->get('/announcements?category=all')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.category', 'all')
                ->has('inbox.data', 3));
    }


    public function test_bulk_archive_is_recipient_scoped_idempotent_and_protects_security_announcements(): void
    {
        $recipient = User::factory()->create();
        $otherUser = User::factory()->create();

        $regular = $this->deliver(
            $recipient,
            $recipient,
            'اعلان محصول',
            'اطلاعیه قابل بایگانی.',
        );
        $security = $this->deliver(
            $recipient,
            $recipient,
            'اعلان امنیتی',
            'هشدار اجباری امنیتی.',
        );
        $alreadyArchived = $this->deliver(
            $recipient,
            $recipient,
            'اعلان قدیمی',
            'این اعلان از قبل بایگانی شده است.',
        );
        $private = $this->deliver(
            $otherUser,
            $otherUser,
            'اعلان خصوصی',
            'این اعلان متعلق به حساب دیگر است.',
        );

        DB::table('platform_announcements')
            ->where('id', $security->getKey())
            ->update(['category' => 'security']);

        DB::table('platform_announcement_user')
            ->where('announcement_id', $alreadyArchived->getKey())
            ->where('user_id', $recipient->getKey())
            ->update(['archived_at' => now(), 'updated_at' => now()]);

        $archiveResponse = $this->actingAs($recipient)
            ->from('/announcements')
            ->patch('/announcements/archive-selected', [
                'announcement_ids' => [
                    $regular->getKey(),
                    $security->getKey(),
                    $alreadyArchived->getKey(),
                    $private->getKey(),
                ],
            ])
            ->assertRedirect('/announcements');

        $archiveResponse->assertSessionHas('announcements_bulk_result', function (array $result): bool {
            return $result['action'] === 'archive'
                && $result['requested'] === 4
                && $result['updated'] === 1
                && $result['unchanged'] === 1
                && $result['failed'] === 2;
        });

        $this->assertNotNull(DB::table('platform_announcement_user')
            ->where('announcement_id', $regular->getKey())
            ->where('user_id', $recipient->getKey())
            ->value('archived_at'));
        $this->assertNull(DB::table('platform_announcement_user')
            ->where('announcement_id', $security->getKey())
            ->where('user_id', $recipient->getKey())
            ->value('archived_at'));
        $this->assertNotNull(DB::table('platform_announcement_user')
            ->where('announcement_id', $alreadyArchived->getKey())
            ->where('user_id', $recipient->getKey())
            ->value('archived_at'));
        $this->assertNull(DB::table('platform_announcement_user')
            ->where('announcement_id', $private->getKey())
            ->where('user_id', $otherUser->getKey())
            ->value('archived_at'));

        $this->actingAs($recipient)
            ->from('/announcements')
            ->patch('/announcements/read-selected', [
                'announcement_ids' => [$security->getKey()],
            ])
            ->assertRedirect('/announcements')
            ->assertSessionHas('announcements_bulk_result', function (array $result): bool {
                return $result['action'] === 'read'
                    && $result['failed'] === 1
                    && $result['updated'] === 0;
            });

        $this->assertNull(DB::table('platform_announcement_user')
            ->where('announcement_id', $security->getKey())
            ->where('user_id', $recipient->getKey())
            ->value('read_at'));
    }

    private function deliver(
        User $recipient,
        User $creator,
        string $title,
        string $body,
        ?string $readAt = null,
    ): PlatformAnnouncement {
        $announcement = PlatformAnnouncement::query()->create([
            'title' => $title,
            'body' => $body,
            'created_by' => $creator->getKey(),
        ]);
        $this->attach($announcement, $recipient, $readAt);

        return $announcement;
    }

    private function attach(
        PlatformAnnouncement $announcement,
        User $recipient,
        ?string $readAt = null,
    ): void {
        $now = now();

        DB::table('platform_announcement_user')->insert([
            'announcement_id' => $announcement->getKey(),
            'user_id' => $recipient->getKey(),
            'read_at' => $readAt,
            'archived_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
