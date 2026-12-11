<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TenantOwnershipTransferNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $tenantName,
        public readonly string $senderName,
        public readonly string $acceptanceUrl,
        public readonly string $expiresAt,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('درخواست انتقال مالکیت حساب لنیا')
            ->greeting('سلام')
            ->line("‏{$this->senderName} درخواست کرده مالکیت حساب «{$this->tenantName}» به شما منتقل شود.")
            ->line('برای پذیرش یا رد درخواست، با حساب خود وارد لنیا شوید و رمز عبور را دوباره تأیید کنید.')
            ->action('مشاهده درخواست انتقال', $this->acceptanceUrl)
            ->line("این درخواست تا {$this->expiresAt} معتبر است.")
            ->line('تا زمان پذیرش شما، مالکیت تغییر نمی‌کند.');
    }
}
