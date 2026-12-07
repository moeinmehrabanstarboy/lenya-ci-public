<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

final class TaxInvoiceOutbox extends Model
{
    protected $table = 'tax_invoice_outbox';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'available_at' => 'immutable_datetime',
            'next_attempt_at' => 'immutable_datetime',
            'dispatch_locked_until' => 'immutable_datetime',
            'dead_lettered_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(TaxInvoiceSubmissionAttempt::class, 'submission_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(self::class, 'related_submission_id');
    }
}
