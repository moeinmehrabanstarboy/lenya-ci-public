<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    private const PRICES = [
        'personal' => ['monthly' => 2_000_000, 'yearly' => 24_000_000],
        'business' => ['monthly' => 3_800_000, 'yearly' => 45_600_000],
        'growth' => ['monthly' => 4_900_000, 'yearly' => 58_800_000],
    ];

    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->unsignedBigInteger('yearly_price_amount')->nullable()->after('price_amount');
        });

        foreach (self::PRICES as $code => $prices) {
            $updated = DB::table('plans')
                ->where('code', $code)
                ->update([
                    'price_amount' => $prices['monthly'],
                    'yearly_price_amount' => $prices['yearly'],
                    'price_currency' => 'IRR',
                    'billing_interval' => 'month',
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw new RuntimeException("Expected exactly one plan [{$code}] while applying pricing.");
            }
        }
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn('yearly_price_amount');
        });
    }
};
