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
        static::created(function (Payment $payment): void {
            $payment->appendHistoryEvent(
                'payment.created',
                null,
                $payment->status,
            );
        });

        static::updated(function (Payment $payment): void {
            if ($payment->wasChanged('status')) {
                $payment->appendHistoryEvent(
                    'payment.status_changed',
                    $payment->getOriginal('status'),
                    $payment->status,
                );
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

    private function appendHistoryEvent(
        string $eventType,
        ?string $fromStatus,
        ?string $toStatus,
    ): void {
        PaymentEvent::query()->create([
            'tenant_id' => $this->tenant_id,
            'payment_id' => $this->getKey(),
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'metadata' => [
                'provider' => $this->provider,
                'amount' => $this->amount,
                'currency' => $this->currency,
                'billing_interval' => $this->billing_interval,
            ],
            'created_at' => now(),
        ]);
    }
}
