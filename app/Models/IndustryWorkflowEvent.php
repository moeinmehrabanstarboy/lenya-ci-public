<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class IndustryWorkflowEvent extends Model
{
    public $timestamps = true;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'branch_id',
        'item_id',
        'revision',
        'event_type',
        'from_status',
        'to_status',
        'actor_id',
        'idempotency_key',
        'payload_hash',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'payload' => 'array',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(IndustryWorkflowItem::class, 'item_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
