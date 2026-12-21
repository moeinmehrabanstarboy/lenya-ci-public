<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthLead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GrowthLeadReminderCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_follow_up_reminders_are_internal_idempotent_and_user_scoped(): void
    {
        $admin = User::factory()->create();
        $otherUser = User::factory()->create();
        $nonAdmin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id, $otherUser->id]]);

        $lead = GrowthLead::query()->create([
            'name' => 'سرنخ نیازمند پیگیری',
            'email' => 'follow-up@example.test',
            'source' => 'landing_page',
            'stage' => 'qualified',
            'status' => 'open',
            'assigned_to' => $admin->id,
            'next_follow_up_at' => now()->subHour(),
        ]);
        GrowthLead::query()->create([
            'name' => 'سرنخ بسته‌شده',
            'source' => 'landing_page',
            'stage' => 'won',
            'status' => 'open',
            'assigned_to' => $admin->id,
            'next_follow_up_at' => now()->subHour(),
        ]);
        GrowthLead::query()->create([
            'name' => 'سرنخ مسئول غیرمجاز',
            'source' => 'landing_page',
            'stage' => 'new',
            'status' => 'open',
            'assigned_to' => $nonAdmin->id,
            'next_follow_up_at' => now()->subHour(),
        ]);

        $this->artisan('growth:send-follow-up-reminders')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseCount('growth_lead_reminder_deliveries', 1);

        $notification = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $admin->id)
            ->first();

        $this->assertNotNull($notification);
        $delivery = DB::table('growth_lead_reminder_deliveries')->first();
        $this->assertSame($notification->id, $delivery->notification_id);
        $this->assertDatabaseHas('notifications', [
            'id' => $delivery->notification_id,
            'notifiable_id' => $admin->id,
        ]);

        $data = json_decode($notification->data, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('growth_lead_follow_up_due', $data['kind']);
        $this->assertSame($lead->id, $data['lead_id']);

        $this->artisan('growth:send-follow-up-reminders')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseCount('growth_lead_reminder_deliveries', 1);

        $this->actingAs($admin)
            ->get('/admin/growth/leads')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/growth/leads/index')
                ->where('follow_up_reminders.0.id', $notification->id)
                ->where('follow_up_reminders.0.lead_id', $lead->id));

        $this->actingAs($admin)
            ->post('/admin/growth/leads/reminders/'.$notification->id.'/read')
            ->assertRedirect();

        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'notifiable_id' => $admin->id,
        ]);

        $this->assertNotNull(DB::table('notifications')->where('id', $notification->id)->value('read_at'));

        $this->actingAs($otherUser)
            ->post('/admin/growth/leads/reminders/'.$notification->id.'/read')
            ->assertNotFound();

        $lead->forceFill(['next_follow_up_at' => now()->subMinutes(30)])->save();

        $this->artisan('growth:send-follow-up-reminders')
            ->expectsOutput('Created 1 Growth CRM reminder(s).')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('growth_lead_reminder_deliveries', 2);
    }

    public function test_due_follow_up_reminder_is_not_sent_to_a_disabled_platform_admin(): void
    {
        $admin = User::factory()->create();
        config(['growth.platform_admin_ids' => [(int) $admin->getKey()]]);

        GrowthLead::query()->create([
            'name' => 'Disabled platform admin follow-up',
            'source' => 'landing_page',
            'stage' => 'qualified',
            'status' => 'open',
            'assigned_to' => $admin->getKey(),
            'next_follow_up_at' => now()->subHour(),
        ]);

        DB::table('users')
            ->where('id', $admin->getKey())
            ->update(['disabled_at' => now()]);

        $this->artisan('growth:send-follow-up-reminders')
            ->expectsOutput('Created 0 Growth CRM reminder(s).')
            ->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('growth_lead_reminder_deliveries', 0);
    }


}
