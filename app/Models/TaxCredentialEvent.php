<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaxCredentialEvent extends Model
{
    use HasTenantScope;

    public $timestamps = false;

    protected $table = 'tax_credential_events';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'tax_credential_id',
        'event_key',
        'summary',
        'actor_user_id',
        'occurred_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function credential(): BelongsTo
    {
        return $this->belongsTo(TaxCredential::class, 'tax_credential_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
