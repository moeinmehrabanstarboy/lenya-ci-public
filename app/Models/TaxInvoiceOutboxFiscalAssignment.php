<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class TaxInvoiceOutboxFiscalAssignment extends Model
{
    use HasTenantScope;

    public $timestamps = false;

    protected $table = 'tax_invoice_outbox_fiscal_assignments';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'submission_id',
        'tax_profile_id',
        'tax_fiscal_memory_id',
        'tax_credential_id',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }

    public function fiscalMemory(): BelongsTo
    {
        return $this->belongsTo(TaxFiscalMemory::class, 'tax_fiscal_memory_id');
    }

    public function credential(): BelongsTo
    {
        return $this->belongsTo(TaxCredential::class, 'tax_credential_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
