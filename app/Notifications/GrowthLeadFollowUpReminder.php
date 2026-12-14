<?php

namespace App\Notifications;

use App\Models\Growth\GrowthLead;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class GrowthLeadFollowUpReminder extends Notification
{
    use Queueable;

    public function __construct(
        private readonly GrowthLead $lead,
        private readonly string $followUpAt,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'kind' => 'growth_lead_follow_up_due',
            'title' => 'پیگیری سرنخ سررسید شد',
            'message' => 'زمان پیگیری سرنخ «'.$this->lead->name.'» فرا رسیده است.',
            'lead_id' => $this->lead->id,
            'lead_name' => $this->lead->name,
            'follow_up_at' => $this->followUpAt,
            'url' => '/admin/growth/leads?follow_up=overdue',
        ];
    }
}
