<?php

namespace App\Models\Growth;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrowthLeadReminderDelivery extends Model
{
    protected $table = 'growth_lead_reminder_deliveries';

    protected $fillable = [
        'lead_id',
        'recipient_user_id',
        'scheduled_for',
        'event_key',
        'notification_id',
        'notified_at',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_for' => 'immutable_datetime',
            'notified_at' => 'immutable_datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(GrowthLead::class, 'lead_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }
}
