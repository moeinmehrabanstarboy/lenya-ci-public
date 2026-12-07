<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaxInvoiceDocument extends Model
{
    use HasTenantScope;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'branch_id',
        'taxpayer_profile_id',
        'fiscal_memory_id',
        'source_type',
        'source_id',
        'revision',
        'document_uid',
        'idempotency_key',
        'document_schema_version',
        'official_schema_version',
        'payload_ciphertext',
        'payload_hash',
        'created_by',
        'created_at',
    ];

    protected $hidden = [
        'payload_ciphertext',
    ];

    protected function casts(): array
    {
        return [
            'payload_ciphertext' => 'encrypted',
            'revision' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function taxpayerProfile(): BelongsTo
    {
        return $this->belongsTo(TaxpayerProfile::class, 'taxpayer_profile_id');
    }

    public function fiscalMemory(): BelongsTo
    {
        return $this->belongsTo(TaxFiscalMemory::class, 'fiscal_memory_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
