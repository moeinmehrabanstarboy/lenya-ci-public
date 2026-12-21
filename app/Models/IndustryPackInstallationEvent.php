<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class IndustryPackInstallationEvent extends Model
{
    use HasTenantScope;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'installation_id',
        'revision',
        'event_type',
        'from_version',
        'to_version',
        'manifest_hash',
        'payload',
        'idempotency_key',
        'actor_id',
        'created_at',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Industry pack installation events are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Industry pack installation events cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'payload' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(IndustryPackInstallation::class, 'installation_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
