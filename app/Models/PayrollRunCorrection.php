<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class PayrollRunCorrection extends Model
{
    use HasTenantScope;

    protected $table = 'payroll_run_corrections';

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'original_run_id',
        'original_journal_entry_id',
        'reversal_journal_entry_id',
        'journal_entry_id',
        'status',
        'reason',
        'before_snapshot',
        'after_snapshot',
        'created_by',
        'submitted_by',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'posted_at',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected $hidden = [
        'before_snapshot',
        'after_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'before_snapshot' => 'array',
            'after_snapshot' => 'array',
            'submitted_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'posted_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function originalRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'original_run_id');
    }

    public function originalJournalEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class, 'original_journal_entry_id');
    }

    public function reversalJournalEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class, 'reversal_journal_entry_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class, 'journal_entry_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollRunCorrectionLine::class, 'correction_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PayrollRunCorrectionEvent::class, 'correction_id');
    }
}
