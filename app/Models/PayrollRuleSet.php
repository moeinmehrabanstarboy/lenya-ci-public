<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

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

    protected static function booted(): void
    {
        static::creating(static function (self $ruleSet): void {
            if ($ruleSet->status !== 'draft') {
                throw new LogicException('Statutory payroll rules must be created as drafts.');
            }
        });

        static::updating(static function (self $ruleSet): void {
            if ($ruleSet->getOriginal('status') === 'active') {
                throw new LogicException('Active statutory payroll rules are immutable.');
            }
        });

        static::deleting(static function (self $ruleSet): void {
            if ($ruleSet->status === 'active') {
                throw new LogicException('Active statutory payroll rules cannot be deleted.');
            }
        });
    }
}
