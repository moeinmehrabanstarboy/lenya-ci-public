<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SCENARIO_KEYS = [
        'cash-reserve-decision-medium',
        'settlement-reconciliation-advanced',
        'confirmed-inbound-reorder-medium',
        'perishable-excess-stock-advanced',
    ];

    public function up(): void
    {
        $existing = DB::table('lenya_club_game_scenarios')
            ->whereIn('scenario_key', self::SCENARIO_KEYS)
            ->pluck('scenario_key')
            ->all();

        if ($existing !== []) {
            throw new RuntimeException(
                'A multi-step Club game scenario key already exists: '.implode(', ', $existing)
            );
        }

        $now = now();

        $scenarios = [
            [
                'game_key' => 'financial',
                'scenario_key' => 'cash-reserve-decision-medium',
                'difficulty' => 'medium',
                'title' => 'تصمیم‌گیری با ذخیره نقد',
                'description' => 'جریان نقد دوره را پیش‌بینی کن و میان پرداخت تعهدها و حفظ ذخیره عملیاتی تعادل برقرار کن.',
                'question' => 'موجودی نقد ابتدای دوره ۱٬۲۰۰٬۰۰۰ تومان است؛ ۸۰۰٬۰۰۰ دریافت، ۵۰۰٬۰۰۰ پرداخت تأمین‌کننده و ۴۰۰٬۰۰۰ هزینه عملیاتی در پیش داری. مانده نقد پایان دوره چقدر می‌شود؟',
                'scenario_data' => ['openingCash' => 1200000, 'confirmedReceivables' => 800000, 'supplierPayables' => 500000, 'operatingCosts' => 400000, 'reserveFloor' => 700000],
                'options' => [
                    ['key' => '1100000', 'label' => '۱٬۱۰۰٬۰۰۰ تومان'],
                    ['key' => '1500000', 'label' => '۱٬۵۰۰٬۰۰۰ تومان'],
                    ['key' => '700000', 'label' => '۷۰۰٬۰۰۰ تومان'],
                ],
                'correct_option' => '1100000',
                'explanation' => 'مانده نقد پایان دوره ۱٬۲۰۰٬۰۰۰ + ۸۰۰٬۰۰۰ − ۵۰۰٬۰۰۰ − ۴۰۰٬۰۰۰، برابر ۱٬۱۰۰٬۰۰۰ تومان است.',
                'xp_reward' => 65,
                'sort_order' => 40,
                'steps' => [
                    [
                        'key' => 'project-cash',
                        'title' => 'پیش‌بینی مانده نقد',
                        'question' => 'موجودی نقد ابتدای دوره ۱٬۲۰۰٬۰۰۰ تومان است؛ ۸۰۰٬۰۰۰ دریافت، ۵۰۰٬۰۰۰ پرداخت تأمین‌کننده و ۴۰۰٬۰۰۰ هزینه عملیاتی در پیش داری. مانده نقد پایان دوره چقدر می‌شود؟',
                        'scenario_data' => ['openingCash' => 1200000, 'cashIn' => 800000, 'supplierPayables' => 500000, 'operatingCosts' => 400000],
                        'options' => [
                            ['key' => '1100000', 'label' => '۱٬۱۰۰٬۰۰۰ تومان'],
                            ['key' => '1500000', 'label' => '۱٬۵۰۰٬۰۰۰ تومان'],
                            ['key' => '700000', 'label' => '۷۰۰٬۰۰۰ تومان'],
                        ],
                        'correct_option' => '1100000',
                        'explanation' => '۱٬۲۰۰٬۰۰۰ + ۸۰۰٬۰۰۰ − ۵۰۰٬۰۰۰ − ۴۰۰٬۰۰۰ برابر ۱٬۱۰۰٬۰۰۰ تومان است.',
                    ],
                    [
                        'key' => 'available-cash',
                        'title' => 'وجه نقد قابل تخصیص',
                        'question' => 'با مانده پیش‌بینی‌شده ۱٬۱۰۰٬۰۰۰ تومان و ذخیره عملیاتی حداقل ۷۰۰٬۰۰۰ تومان، چه مبلغی بدون عبور از کف ذخیره قابل تخصیص است؟',
                        'scenario_data' => ['projectedCash' => 1100000, 'reserveFloor' => 700000],
                        'options' => [
                            ['key' => '400000', 'label' => '۴۰۰٬۰۰۰ تومان'],
                            ['key' => '700000', 'label' => '۷۰۰٬۰۰۰ تومان'],
                            ['key' => '1100000', 'label' => '۱٬۱۰۰٬۰۰۰ تومان'],
                        ],
                        'correct_option' => '400000',
                        'explanation' => '۱٬۱۰۰٬۰۰۰ منهای ذخیره ۷۰۰٬۰۰۰، برابر ۴۰۰٬۰۰۰ تومان وجه قابل تخصیص است.',
                    ],
                    [
                        'key' => 'supplier-payment',
                        'title' => 'تصمیم درباره پرداخت فوری',
                        'question' => 'تأمین‌کننده پرداخت فوری ۴۵۰٬۰۰۰ تومان را درخواست می‌کند. با پرداخت کامل، مانده نقد ۶۵۰٬۰۰۰ تومان می‌شود و از ذخیره ۷۰۰٬۰۰۰ پایین‌تر می‌رود. تصمیم محتاطانه‌تر چیست؟',
                        'scenario_data' => ['projectedCash' => 1100000, 'requestedPayment' => 450000, 'reserveFloor' => 700000, 'postPaymentCash' => 650000],
                        'options' => [
                            ['key' => 'split-payment', 'label' => 'درباره پرداخت مرحله‌ای یا جابه‌جایی سررسید مذاکره کن.'],
                            ['key' => 'pay-full', 'label' => 'تمام مبلغ را بپرداز و ذخیره را نادیده بگیر.'],
                            ['key' => 'record-fake', 'label' => 'پرداخت را در گزارش انجام‌شده ثبت کن، حتی اگر انجام نشده است.'],
                        ],
                        'correct_option' => 'split-payment',
                        'explanation' => 'پرداخت کامل، وجه نقد را به ۶۵۰٬۰۰۰ می‌رساند؛ ۵۰٬۰۰۰ تومان کمتر از کف ذخیره. زمان‌بندی یا پرداخت مرحله‌ای را مذاکره کن و هیچ پرداختی را پیش از وقوع ثبت نکن.',
                    ],
                ],
            ],
            [
                'game_key' => 'financial',
                'scenario_key' => 'settlement-reconciliation-advanced',
                'difficulty' => 'advanced',
                'title' => 'مغایرت در تسویه کارت‌خوان',
                'description' => 'کارمزد، مبلغ خالص مورد انتظار و اختلاف واریزی را محاسبه کن و قبل از ثبت اصلاحیه، سند تسویه را بررسی کن.',
                'question' => 'فروش ثبت‌شده کارت‌خوان ۴٬۸۰۰٬۰۰۰ تومان و نرخ کارمزد فرضی ۱٫۲ درصد است. کارمزد چقدر می‌شود؟',
                'scenario_data' => ['grossSales' => 4800000, 'feeRatePercent' => 1.2, 'actualDeposit' => 4700000],
                'options' => [
                    ['key' => '57600', 'label' => '۵۷٬۶۰۰ تومان'],
                    ['key' => '48000', 'label' => '۴۸٬۰۰۰ تومان'],
                    ['key' => '576000', 'label' => '۵۷۶٬۰۰۰ تومان'],
                ],
                'correct_option' => '57600',
                'explanation' => '۱٫۲ درصد از ۴٬۸۰۰٬۰۰۰ برابر ۵۷٬۶۰۰ تومان است.',
                'xp_reward' => 75,
                'sort_order' => 50,
                'steps' => [
                    [
                        'key' => 'fee-amount',
                        'title' => 'محاسبه کارمزد',
                        'question' => 'فروش ثبت‌شده کارت‌خوان ۴٬۸۰۰٬۰۰۰ تومان و نرخ کارمزد فرضی ۱٫۲ درصد است. کارمزد چقدر می‌شود؟',
                        'scenario_data' => ['grossSales' => 4800000, 'feeRatePercent' => 1.2],
                        'options' => [
                            ['key' => '57600', 'label' => '۵۷٬۶۰۰ تومان'],
                            ['key' => '48000', 'label' => '۴۸٬۰۰۰ تومان'],
                            ['key' => '576000', 'label' => '۵۷۶٬۰۰۰ تومان'],
                        ],
                        'correct_option' => '57600',
                        'explanation' => '۴٬۸۰۰٬۰۰۰ × ۰٫۰۱۲ برابر ۵۷٬۶۰۰ تومان است.',
                    ],
                    [
                        'key' => 'expected-deposit',
                        'title' => 'مبلغ خالص مورد انتظار',
                        'question' => 'پس از کسر کارمزد ۵۷٬۶۰۰ تومان از فروش ۴٬۸۰۰٬۰۰۰ تومانی، مبلغ خالص مورد انتظار چقدر است؟',
                        'scenario_data' => ['grossSales' => 4800000, 'fee' => 57600],
                        'options' => [
                            ['key' => '4742400', 'label' => '۴٬۷۴۲٬۴۰۰ تومان'],
                            ['key' => '4800000', 'label' => '۴٬۸۰۰٬۰۰۰ تومان'],
                            ['key' => '4682400', 'label' => '۴٬۶۸۲٬۴۰۰ تومان'],
                        ],
                        'correct_option' => '4742400',
                        'explanation' => 'مبلغ خالص ۴٬۸۰۰٬۰۰۰ − ۵۷٬۶۰۰ برابر ۴٬۷۴۲٬۴۰۰ تومان است.',
                    ],
                    [
                        'key' => 'difference',
                        'title' => 'تشخیص مغایرت',
                        'question' => 'بانک ۴٬۷۰۰٬۰۰۰ تومان واریز کرده است. اختلاف مبلغ خالص مورد انتظار و مبلغ واقعی چقدر است؟',
                        'scenario_data' => ['expectedDeposit' => 4742400, 'actualDeposit' => 4700000],
                        'options' => [
                            ['key' => '42400', 'label' => '۴۲٬۴۰۰ تومان کسری'],
                            ['key' => '57600', 'label' => '۵۷٬۶۰۰ تومان کسری'],
                            ['key' => '100000', 'label' => '۱۰۰٬۰۰۰ تومان کسری'],
                        ],
                        'correct_option' => '42400',
                        'explanation' => '۴٬۷۴۲٬۴۰۰ − ۴٬۷۰۰٬۰۰۰ برابر ۴۲٬۴۰۰ تومان مغایرت است.',
                    ],
                    [
                        'key' => 'reconcile-action',
                        'title' => 'اقدام درست برای تطبیق',
                        'question' => 'پیش از هر اصلاح، کدام اقدام برای بررسی مغایرت ۴۲٬۴۰۰ تومانی درست‌تر است؟',
                        'scenario_data' => ['difference' => 42400],
                        'options' => [
                            ['key' => 'inspect-batch', 'label' => 'گزارش بچ تسویه، ریز کارمزد و تاریخ ارزش واریز را بررسی کن.'],
                            ['key' => 'change-sale', 'label' => 'مبلغ فروش ثبت‌شده را به اندازه اختلاف کاهش بده.'],
                            ['key' => 'invent-fee', 'label' => 'بدون سند، یک کارمزد جدید به‌عنوان علت اختلاف ثبت کن.'],
                        ],
                        'correct_option' => 'inspect-batch',
                        'explanation' => 'ابتدا سند تسویه، کارمزدهای مجاز و تاریخ واریز را تطبیق بده. مبلغ فروش یا سند مالی را برای برابرکردن ظاهری اعداد تغییر نده.',
                    ],
                ],
            ],
            [
                'game_key' => 'inventory',
                'scenario_key' => 'confirmed-inbound-reorder-medium',
                'difficulty' => 'medium',
                'title' => 'سفارش با موجودی در راه',
                'description' => 'موجودی قابل‌استفاده، سفارش تأییدشده در راه و زمان تأمین را در نقطه سفارش لحاظ کن.',
                'question' => 'فروش روزانه ۱۴ واحد، زمان تأمین ۵ روز و موجودی اطمینان ۲۵ واحد است. نقطه سفارش مجدد چند واحد است؟',
                'scenario_data' => ['dailyDemand' => 14, 'leadTimeDays' => 5, 'safetyStock' => 25, 'onHand' => 82, 'confirmedInbound' => 40, 'reserved' => 20],
                'options' => [
                    ['key' => '95', 'label' => '۹۵ واحد'],
                    ['key' => '70', 'label' => '۷۰ واحد'],
                    ['key' => '82', 'label' => '۸۲ واحد'],
                ],
                'correct_option' => '95',
                'explanation' => 'نقطه سفارش ۱۴ × ۵ + ۲۵ برابر ۹۵ واحد است.',
                'xp_reward' => 65,
                'sort_order' => 40,
                'steps' => [
                    [
                        'key' => 'reorder-point',
                        'title' => 'محاسبه نقطه سفارش',
                        'question' => 'فروش روزانه ۱۴ واحد، زمان تأمین ۵ روز و موجودی اطمینان ۲۵ واحد است. نقطه سفارش مجدد چند واحد است؟',
                        'scenario_data' => ['dailyDemand' => 14, 'leadTimeDays' => 5, 'safetyStock' => 25],
                        'options' => [
                            ['key' => '95', 'label' => '۹۵ واحد'],
                            ['key' => '70', 'label' => '۷۰ واحد'],
                            ['key' => '82', 'label' => '۸۲ واحد'],
                        ],
                        'correct_option' => '95',
                        'explanation' => 'نقطه سفارش برابر تقاضای روزانه × زمان تأمین + موجودی اطمینان است: ۱۴ × ۵ + ۲۵ = ۹۵.',
                    ],
                    [
                        'key' => 'available-stock',
                        'title' => 'موجودی قابل‌استفاده',
                        'question' => '۸۲ واحد در انبار، ۴۰ واحد سفارش تأییدشده در راه و ۲۰ واحد رزروشده داری. موجودی قابل‌استفاده چند واحد است؟',
                        'scenario_data' => ['onHand' => 82, 'confirmedInbound' => 40, 'reserved' => 20],
                        'options' => [
                            ['key' => '102', 'label' => '۱۰۲ واحد'],
                            ['key' => '122', 'label' => '۱۲۲ واحد'],
                            ['key' => '82', 'label' => '۸۲ واحد'],
                        ],
                        'correct_option' => '102',
                        'explanation' => '۸۲ + ۴۰ − ۲۰ برابر ۱۰۲ واحد موجودی قابل‌استفاده است.',
                    ],
                    [
                        'key' => 'wait-or-order',
                        'title' => 'تصمیم با زمان تأمین فعلی',
                        'question' => 'نقطه سفارش ۹۵ و موجودی قابل‌استفاده ۱۰۲ واحد است؛ سفارش در راه نیز تأیید شده است. با فرض تحویل به‌موقع چه تصمیمی مناسب‌تر است؟',
                        'scenario_data' => ['reorderPoint' => 95, 'availableStock' => 102],
                        'options' => [
                            ['key' => 'monitor', 'label' => 'فعلاً سفارش دوباره نده و زمان تحویل سفارش در راه را پایش کن.'],
                            ['key' => 'duplicate', 'label' => 'همان مقدار را فوراً دوباره سفارش بده.'],
                            ['key' => 'cancel', 'label' => 'سفارش تأییدشده در راه را لغو کن.'],
                        ],
                        'correct_option' => 'monitor',
                        'explanation' => 'موجودی قابل‌استفاده کمی بالاتر از نقطه سفارش است و سفارش نیز در راه است؛ سفارش تکراری می‌تواند مازاد بسازد. موعد تحویل را پایش کن.',
                    ],
                    [
                        'key' => 'lead-time-change',
                        'title' => 'تغییر زمان تأمین',
                        'question' => 'تأمین‌کننده خبر می‌دهد زمان تأمین از ۵ به ۷ روز افزایش یافته است. نقطه سفارش جدید با همان تقاضا و موجودی اطمینان چند واحد می‌شود؟',
                        'scenario_data' => ['dailyDemand' => 14, 'leadTimeDays' => 7, 'safetyStock' => 25, 'availableStock' => 102],
                        'options' => [
                            ['key' => '123', 'label' => '۱۲۳ واحد'],
                            ['key' => '95', 'label' => '۹۵ واحد'],
                            ['key' => '98', 'label' => '۹۸ واحد'],
                        ],
                        'correct_option' => '123',
                        'explanation' => '۱۴ × ۷ + ۲۵ برابر ۱۲۳ است. چون موجودی قابل‌استفاده ۱۰۲ واحد است، حالا باید سفارش را پیگیری و کمبود احتمالی را زودتر پوشش دهی.',
                    ],
                ],
            ],
            [
                'game_key' => 'inventory',
                'scenario_key' => 'perishable-excess-stock-advanced',
                'difficulty' => 'advanced',
                'title' => 'مدیریت کالای نزدیک انقضا',
                'description' => 'تقاضای پیش‌بینی‌شده را با موجودی و زمان باقی‌مانده مقایسه کن و از خرید مازاد جلوگیری کن.',
                'question' => '۱۷۰ واحد کالای نزدیک انقضا در انبار است. فروش پیش‌بینی‌شده روزانه ۵ واحد و زمان باقی‌مانده ۲۰ روز است. فروش پیش‌بینی‌شده تا آن زمان چند واحد خواهد بود؟',
                'scenario_data' => ['onHand' => 170, 'dailyForecast' => 5, 'daysUntilExpiry' => 20, 'safetyStock' => 20],
                'options' => [
                    ['key' => '100', 'label' => '۱۰۰ واحد'],
                    ['key' => '85', 'label' => '۸۵ واحد'],
                    ['key' => '170', 'label' => '۱۷۰ واحد'],
                ],
                'correct_option' => '100',
                'explanation' => '۵ واحد در روز × ۲۰ روز برابر ۱۰۰ واحد فروش پیش‌بینی‌شده است.',
                'xp_reward' => 75,
                'sort_order' => 50,
                'steps' => [
                    [
                        'key' => 'forecast-demand',
                        'title' => 'پیش‌بینی فروش',
                        'question' => '۱۷۰ واحد کالای نزدیک انقضا در انبار است. فروش پیش‌بینی‌شده روزانه ۵ واحد و زمان باقی‌مانده ۲۰ روز است. فروش پیش‌بینی‌شده تا آن زمان چند واحد خواهد بود؟',
                        'scenario_data' => ['onHand' => 170, 'dailyForecast' => 5, 'daysUntilExpiry' => 20],
                        'options' => [
                            ['key' => '100', 'label' => '۱۰۰ واحد'],
                            ['key' => '85', 'label' => '۸۵ واحد'],
                            ['key' => '170', 'label' => '۱۷۰ واحد'],
                        ],
                        'correct_option' => '100',
                        'explanation' => '۵ × ۲۰ برابر ۱۰۰ واحد است.',
                    ],
                    [
                        'key' => 'remaining-stock',
                        'title' => 'برآورد مازاد',
                        'question' => 'اگر تمام فروش پیش‌بینی‌شده ۱۰۰ واحد محقق شود و ورودی جدیدی نداشته باشیم، چند واحد باقی می‌ماند؟',
                        'scenario_data' => ['onHand' => 170, 'forecastSales' => 100],
                        'options' => [
                            ['key' => '70', 'label' => '۷۰ واحد'],
                            ['key' => '100', 'label' => '۱۰۰ واحد'],
                            ['key' => '270', 'label' => '۲۷۰ واحد'],
                        ],
                        'correct_option' => '70',
                        'explanation' => '۱۷۰ − ۱۰۰ برابر ۷۰ واحد باقی‌مانده است؛ این مقدار می‌تواند در معرض انقضا باشد.',
                    ],
                    [
                        'key' => 'reduce-excess',
                        'title' => 'جلوگیری از تشدید مازاد',
                        'question' => '۷۰ واحد احتمالاً پس از پایان بازه فروش باقی می‌ماند. کدام اقدام مسئولانه‌تر است؟',
                        'scenario_data' => ['forecastExcess' => 70, 'daysUntilExpiry' => 20],
                        'options' => [
                            ['key' => 'stop-replenishment', 'label' => 'سفارش مجدد را متوقف و گردش FEFO، انتقال مجاز یا ترویج فروش را بررسی کن.'],
                            ['key' => 'buy-more', 'label' => 'برای کاهش قیمت تمام‌شده، سفارش بیشتری ثبت کن.'],
                            ['key' => 'hide-expiry', 'label' => 'تاریخ انقضا را در سوابق نادیده بگیر.'],
                        ],
                        'correct_option' => 'stop-replenishment',
                        'explanation' => 'ابتدا خرید مجدد را متوقف کن، خروج بر اساس نزدیک‌ترین تاریخ انقضا (FEFO) را اجرا کن و در چارچوب سیاست مجاز، انتقال یا ترویج فروش را بررسی کن.',
                    ],
                ],
            ],
        ];

        foreach ($scenarios as $scenario) {
            $steps = $scenario['steps'];
            $firstStep = $steps[0];

            DB::table('lenya_club_game_scenarios')->insert([
                'game_key' => $scenario['game_key'],
                'scenario_key' => $scenario['scenario_key'],
                'difficulty' => $scenario['difficulty'],
                'title' => $scenario['title'],
                'description' => $scenario['description'],
                'question' => $firstStep['question'],
                'scenario_data' => json_encode($firstStep['scenario_data'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'options' => json_encode($firstStep['options'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'correct_option' => $firstStep['correct_option'],
                'explanation' => $firstStep['explanation'],
                'steps' => json_encode($steps, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'scenario_version' => 1,
                'ruleset_version' => 1,
                'xp_reward' => $scenario['xp_reward'],
                'is_active' => true,
                'sort_order' => $scenario['sort_order'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $scenarioIds = DB::table('lenya_club_game_scenarios')
            ->whereIn('scenario_key', self::SCENARIO_KEYS)
            ->pluck('id');

        if ($scenarioIds->isNotEmpty()
            && DB::table('lenya_club_game_attempts')->whereIn('scenario_id', $scenarioIds)->exists()) {
            throw new RuntimeException(
                'Cannot roll back the multi-step educational scenario catalog after users have attempted these scenarios.'
            );
        }

        DB::table('lenya_club_game_scenarios')
            ->whereIn('scenario_key', self::SCENARIO_KEYS)
            ->delete();
    }
};
