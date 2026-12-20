<?php

namespace Tests\\Feature\\LenyaClub;

use App\\Models\\LenyaClubBadge;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

class LenyaClubBadgeAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_can_create_and_update_badges(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->post('/admin/growth/club/badges', [
                'key' => 'daily-builder',
                'title' => 'سازنده روزانه',
                'description' => 'فعالیت‌های روزانه معتبر را تکمیل کن.',
                'icon' => 'calendar-check',
                'criteria' => '{"completed_missions":3,"min_xp":100}',
            ])
            ->assertRedirect();

        $badge = LenyaClubBadge::query()->where('badge_key', 'daily-builder')->firstOrFail();
        $this->assertSame(3, (int) $badge->criteria['completed_missions']);
        $this->assertSame(100, (int) $badge->criteria['min_xp']);

        $this->actingAs($admin)
            ->patch('/admin/growth/club/badges/'.$badge->getKey(), [
                'title' => 'سازنده مسیر',
                'description' => 'سه مأموریت معتبر و XP لازم را ثبت کن.',
                'icon' => 'route',
                'criteria' => '{"completed_missions":3,"min_xp":150}',
                'sort_order' => 80,
                'is_active' => false,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('lenya_club_badges', [
            'id' => $badge->getKey(),
            'title' => 'سازنده مسیر',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('platform_mission_audit_events', [
            'actor_user_id' => $admin->getKey(),
            'event_key' => 'club.badge.created',
        ]);
    }

    public function test_regular_user_cannot_manage_badges_and_invalid_criteria_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/admin/growth/club/badges', [
                'key' => 'not-allowed',
                'title' => 'نشان',
                'description' => 'توضیح کافی برای نشان.',
                'icon' => 'award',
                'criteria' => '{"min_xp":1}',
            ])
            ->assertForbidden();

        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        $this->actingAs($admin)
            ->post('/admin/growth/club/badges', [
                'key' => 'invalid-criteria',
                'title' => 'نشان نامعتبر',
                'description' => 'توضیح کافی برای نشان.',
                'icon' => 'award',
                'criteria' => '{"unknown_metric":1}',
            ])
            ->assertSessionHasErrors('criteria');

        $this->assertDatabaseMissing('lenya_club_badges', ['badge_key' => 'invalid-criteria']);
    }
}
