<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class HospitalityCheckoutDueNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly int $workspaceId,
        private readonly int $branchId,
        private readonly int $stayId,
        private readonly int $reservationId,
        private readonly string $guestName,
        private readonly string $roomNumber,
        private readonly string $departureAt,
        private readonly string $status,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $isAwaitingSettlement = $this->status === 'awaiting_settlement';

        return [
            'kind' => 'hospitality_checkout_due',
            'title' => 'زمان خروج مهمان فرارسیده است',
            'message' => 'زمان خروج '.$this->guestName.' از اتاق '.$this->roomNumber.' فرارسیده است.'
                .($isAwaitingSettlement ? ' پرونده مالی در انتظار تسویه است.' : ' مهمان آماده ثبت خروج نهایی است.'),
            'workspace_id' => $this->workspaceId,
            'branch_id' => $this->branchId,
            'stay_id' => $this->stayId,
            'reservation_id' => $this->reservationId,
            'guest_name' => $this->guestName,
            'room_number' => $this->roomNumber,
            'departure_at' => $this->departureAt,
            'status' => $this->status,
            'url' => '/workspaces/'.$this->workspaceId.'/branches/'.$this->branchId.'/hospitality/folio?stay_id='.$this->stayId,
        ];
    }
}
