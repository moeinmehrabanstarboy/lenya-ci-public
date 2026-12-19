<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

final class PlatformPointsExpiringSoon extends Notification
{
    use Queueable;

    public function __construct(
        public readonly int $sourceLedgerId,
        public readonly int $points,
        public readonly int $reminderDays,
        public readonly string $expiresAt,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $daysLabel = $this->reminderDays === 1 ? 'فردا' : $this->reminderDays.' روز دیگر';

        return [
            'kind' => 'platform_points_expiring',
            'title' => 'بخشی از امتیازها در آستانه انقضاست',
            'message' => number_format($this->points).' امتیاز '.$daysLabel.' منقضی می‌شود. برای استفاده از آن‌ها به بخش مأموریت‌ها و پاداش‌ها سر بزنید.',
            'points' => $this->points,
            'reminder_days' => $this->reminderDays,
            'source_ledger_id' => $this->sourceLedgerId,
            'expires_at' => $this->expiresAt,
            'url' => '/missions',
        ];
    }
}
