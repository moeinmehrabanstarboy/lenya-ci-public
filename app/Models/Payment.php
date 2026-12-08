<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Payment extends Model
{
    protected $fillable = [
        'tenant_id',
        'subscription_id',
        'plan_id',
        'provider',
        'provider_checkout_id',
        'provider_payment_id',
        'provider_subscription_id',
        'provider_withdrawal_id',
        'billing_period_key',
        'billing_attempt',
        'status',
        'amount',
        'currency',
        'billing_interval',
        'invoice_number',
        'provider_invoice_id',
        'provider_invoice_number',
        'hosted_invoice_url',
        'invoice_pdf_url',
        'tax_amount',
        'tax_snapshot',
        'paid_at',
        'refunded_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (Payment $payment): void {
            if ($payment->isDirty([
                'tenant_id',
                'plan_id',
                'provider',
                'billing_period_key',
                'billing_attempt',
                'amount',
                'currency',
                'billing_interval',
            ])) {
                throw ValidationException::withMessages([
                    'payment' => 'هویت مالی و مبلغ سند پرداخت پس از ایجاد قابل تغییر نیست.',
                ]);
            }
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages([
                'payment' => 'سند پرداخت ثبت‌شده قابل حذف نیست؛ برای اصلاح باید بازپرداخت یا سند معکوس ثبت شود.',
            ]);
        });
    }

    protected function casts(): array
    {
        return [
            'billing_attempt' => 'integer',
            'amount' => 'integer',
            'tax_amount' => 'integer',
            'tax_snapshot' => 'array',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }
}
