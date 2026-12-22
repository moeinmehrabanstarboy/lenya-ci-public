<?php

namespace App\Console\Commands;

use App\Models\Growth\GrowthLead;
use App\Models\Growth\GrowthLeadReminderDelivery;
use App\Models\User;
use App\Notifications\GrowthLeadFollowUpReminder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SendGrowthLeadFollowUpReminders extends Command
{
    protected $signature = 'growth:send-follow-up-reminders {--limit=250}';

    protected $description = 'Create idempotent database reminders for due Growth CRM follow-ups';

    public function handle(): int
    {
        $allowedAdminIds = array_values(array_unique(array_filter(
            array_map('intval', config('growth.platform_admin_ids', [])),
            static fn (int $id): bool => $id > 0,
        )));

        if ($allowedAdminIds === []) {
            $this->comment('No Growth platform administrators are configured; no reminders were created.');

            return self::SUCCESS;
        }

        $limit = max(1, min(1000, (int) $this->option('limit')));
        $leadIds = GrowthLead::query()
            ->whereIn('assigned_to', $allowedAdminIds)
            ->whereNotNull('next_follow_up_at')
            ->where('next_follow_up_at', '<=', now())
            ->whereNotIn('stage', ['won', 'lost'])
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $created = 0;

        foreach ($leadIds as $leadId) {
            $wasCreated = DB::transaction(function () use ($leadId, $allowedAdminIds): bool {
                $lead = GrowthLead::query()
                    ->lockForUpdate()
                    ->find($leadId);

                if (! $lead
                    || ! $lead->next_follow_up_at
                    || $lead->next_follow_up_at->isFuture()
                    || in_array($lead->stage, ['won', 'lost'], true)
                    || ! in_array((int) $lead->assigned_to, $allowedAdminIds, true)) {
                    return false;
                }

                // The assigned platform administrator can be disabled after the
                // candidate query. Lock and recheck the persisted account before
                // creating a private reminder notification.
                $recipient = User::query()
                    ->whereKey($lead->assigned_to)
                    ->lockForUpdate()
                    ->first();

                if (! $recipient || $recipient->disabled_at !== null) {
                    return false;
                }

                $followUpAt = $lead->next_follow_up_at;
                $eventKey = hash('sha256', implode('|', [
                    (string) $lead->id,
                    (string) $recipient->id,
                    $followUpAt->utc()->format('Y-m-d H:i:s.u'),
                ]));

                if (GrowthLeadReminderDelivery::query()->where('event_key', $eventKey)->exists()) {
                    return false;
                }

                $notification = new GrowthLeadFollowUpReminder(
                    $lead,
                    $followUpAt->toIso8601String(),
                );
                $notification->id = (string) Str::uuid();

                $recipient->notify($notification);

                GrowthLeadReminderDelivery::query()->create([
                    'lead_id' => $lead->id,
                    'recipient_user_id' => $recipient->id,
                    'scheduled_for' => $followUpAt,
                    'event_key' => $eventKey,
                    'notification_id' => $notification->id,
                    'notified_at' => now(),
                ]);

                return true;
            }, 3);

            if ($wasCreated) {
                $created++;
            }
        }

        $this->info("Created {$created} Growth CRM reminder(s).");

        return self::SUCCESS;
    }
}
