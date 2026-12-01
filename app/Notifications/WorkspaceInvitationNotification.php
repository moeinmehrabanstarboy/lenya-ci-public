<?php

namespace App\Notifications;

use App\Models\Workspace;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WorkspaceInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Workspace $workspace,
        public readonly string $inviterName,
        public readonly string $role,
        public readonly string $acceptanceUrl,
        public readonly string $expiresAt,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $roleLabel = match ($this->role) {
            'admin' => 'مدیر ارشد',
            'manager' => 'مدیر',
            default => 'عضو',
        };

        return (new MailMessage)
            ->subject('دعوت به فضای کاری در لنیا')
            ->greeting('سلام')
            ->line("شما توسط {$this->inviterName} به فضای کاری «{$this->workspace->name}» دعوت شده‌اید.")
            ->line("نقش پیشنهادی شما: {$roleLabel}")
            ->action('مشاهده و پذیرش دعوت', $this->acceptanceUrl)
            ->line("این دعوت تا {$this->expiresAt} معتبر است.")
            ->line('برای پذیرش، با حسابی وارد شوید که همین ایمیل به آن تعلق دارد.');
    }
}
