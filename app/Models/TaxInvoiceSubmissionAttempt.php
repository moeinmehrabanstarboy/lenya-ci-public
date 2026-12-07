<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

final class TaxInvoiceSubmissionAttempt extends Model
{
    protected $table = 'tax_invoice_submission_attempts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'available_at' => 'immutable_datetime',
            'claimed_at' => 'immutable_datetime',
            'lease_expires_at' => 'immutable_datetime',
            'dispatched_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'next_retry_at' => 'immutable_datetime',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(TaxInvoiceOutbox::class, 'submission_id');
    }
}
