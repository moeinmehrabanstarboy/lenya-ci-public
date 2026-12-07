<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaxCredential extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'fiscal_memory_id',
        'secret_provider',
        'secret_reference',
        'public_certificate_fingerprint',
        'certificate_serial',
        'valid_from',
        'valid_until',
        'status',
        'activated_at',
        'activated_by',
        'revoked_at',
        'created_by',
        'updated_by',
    ];

    protected $hidden = [
        'secret_reference',
    ];

    protected function casts(): array
    {
        return [
            'secret_reference' => 'encrypted',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'activated_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function fiscalMemory(): BelongsTo
    {
        return $this->belongsTo(TaxFiscalMemory::class, 'fiscal_memory_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
