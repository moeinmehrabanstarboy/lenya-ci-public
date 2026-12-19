<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PlatformIntelligenceEvent extends Model
{
    protected $fillable = [
        'event_uuid',
        'event_name',
        'user_id',
        'tenant_id',
        'workspace_id',
        'module',
        'feature_key',
        'source',
        'session_fingerprint',
        'properties',
        'schema_version',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'schema_version' => 'integer',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
