<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountDeletionRequestEvent extends Model
{
    protected $fillable = [
        'account_deletion_request_id',
        'actor_user_id',
        'event_key',
        'from_status',
        'to_status',
        'note',
    ];

    public function deletionRequest(): BelongsTo
    {
        return $this->belongsTo(AccountDeletionRequest::class, 'account_deletion_request_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
