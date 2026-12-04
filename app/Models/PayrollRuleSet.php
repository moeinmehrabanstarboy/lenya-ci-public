<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollRuleSet extends Model
{
    use HasTenantScope;

    protected $table = 'payroll_rule_sets';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'rules' => 'array',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'source_document_date' => 'date',
            'reviewed_at' => 'immutable_datetime',
        ];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
