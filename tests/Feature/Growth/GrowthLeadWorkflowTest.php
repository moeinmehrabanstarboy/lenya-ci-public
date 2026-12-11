<?php

namespace Tests\Feature\Growth;

use App\Models\Growth\GrowthLead;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GrowthLeadWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_growth_leads_can_be_assigned_to_platform_admins_and_follow_ups_are_audited(): void
    {
        $manager = User::factory()->create();
        $assignee = User::factory()->create();
        $nonAdmin = User::factory()->create();
        config(['growth.platform_admin_ids' => [$manager->id, $assignee->id]]);

        $lead = GrowthLead::query()->create([
            'name' => 'سرنخ سازمانی',
            'email' => 'lead@example.test',
            'source' => 'landing_page',
            'stage' => 'new',
            'status' => 'open',
        ]);

        $this->actingAs($manager)
            ->patch('/admin/growth/leads/'.$lead->id.'/assignment', ['assigned_to' => $assignee->id])
            ->assertRedirect();

        $this->assertDatabaseHas('growth_leads', [
            'id' => $lead->id,
            'assigned_to' => $assignee->id,
        ]);
        $this->assertDatabaseHas('growth_lead_activities', [
            'lead_id' => $lead->id,
            'type' => 'assigned',
        ]);
        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'lead.assigned',
            'subject_id' => $lead->id,
        ]);

        $dueAt = CarbonImmutable::now()->addDays(2)->startOfMinute();
        $this->actingAs($manager)
            ->patch('/admin/growth/leads/'.$lead->id.'/follow-up', [
                'next_follow_up_at' => $dueAt->toIso8601String(),
                'note' => 'تماس برای ارائه دمو',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('growth_leads', [
            'id' => $lead->id,
            'next_follow_up_at' => $dueAt->toDateTimeString(),
        ]);
        $this->assertDatabaseHas('growth_lead_activities', [
            'lead_id' => $lead->id,
            'type' => 'follow_up_scheduled',
            'description' => 'تماس برای ارائه دمو',
        ]);
        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'lead.follow_up_scheduled',
            'subject_id' => $lead->id,
        ]);

        $this->actingAs($manager)
            ->post('/admin/growth/leads/'.$lead->id.'/follow-up/complete')
            ->assertRedirect();

        $this->assertDatabaseHas('growth_leads', [
            'id' => $lead->id,
            'next_follow_up_at' => null,
        ]);
        $this->assertDatabaseHas('growth_lead_activities', [
            'lead_id' => $lead->id,
            'type' => 'follow_up_completed',
        ]);

        $this->actingAs($manager)
            ->patch('/admin/growth/leads/'.$lead->id.'/assignment', ['assigned_to' => $nonAdmin->id])
            ->assertUnprocessable();

        $pendingAtClose = CarbonImmutable::now()->addDays(3)->startOfMinute();
        $this->actingAs($manager)
            ->patch('/admin/growth/leads/'.$lead->id.'/follow-up', [
                'next_follow_up_at' => $pendingAtClose->toIso8601String(),
            ])
            ->assertRedirect();

        $this->actingAs($manager)
            ->patch('/admin/growth/leads/'.$lead->id.'/stage', [
                'stage' => 'lost',
                'lost_reason' => 'عدم نیاز در این فصل',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('growth_leads', [
            'id' => $lead->id,
            'stage' => 'lost',
            'next_follow_up_at' => null,
        ]);
        $this->assertDatabaseHas('growth_audit_logs', [
            'action' => 'lead.stage_changed',
            'subject_id' => $lead->id,
        ]);

        $this->actingAs($manager)
            ->patch('/admin/growth/leads/'.$lead->id.'/follow-up', [
                'next_follow_up_at' => CarbonImmutable::now()->addDay()->toIso8601String(),
            ])
            ->assertUnprocessable();

        $this->actingAs($nonAdmin)
            ->patch('/admin/growth/leads/'.$lead->id.'/assignment', ['assigned_to' => $assignee->id])
            ->assertForbidden();
    }

    public function test_growth_lead_index_only_exposes_allowlisted_growth_assignees(): void
    {
        $admin = User::factory()->create();
        $other = User::factory()->create();
        config(['growth.platform_admin_ids' => [$admin->id]]);

        $this->actingAs($admin)
            ->get('/admin/growth/leads')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('admin/growth/leads/index')
                ->where('assignable_users', [
                    ['id' => $admin->id, 'name' => $admin->name],
                ]));

        $this->assertNotSame($admin->id, $other->id);
    }
}
