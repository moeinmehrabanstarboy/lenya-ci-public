<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lenya_club_game_scenarios', function (Blueprint $table): void {
            $table->id();
            $table->string('game_key', 24);
            $table->string('scenario_key', 100);
            $table->string('difficulty', 20);
            $table->string('title', 160);
            $table->text('description');
            $table->text('question');
            $table->json('scenario_data');
            $table->json('options');
            $table->string('correct_option', 80);
            $table->text('explanation');
            $table->unsignedSmallInteger('xp_reward')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['game_key', 'scenario_key'], 'lenya_club_scenarios_key_unique');
            $table->index(['game_key', 'is_active', 'difficulty'], 'lenya_club_scenarios_catalog_index');
        });

        Schema::create('lenya_club_game_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('scenario_id')->constrained('lenya_club_game_scenarios')->restrictOnDelete();
            $table->string('game_key', 24);
            $table->string('period_key', 16);
            $table->uuid('attempt_key')->unique();
            $table->string('status', 20)->default('in_progress');
            $table->string('answer_code', 80)->nullable();
            $table->boolean('is_correct')->nullable();
            $table->unsignedSmallInteger('score')->default(0);
            $table->unsignedSmallInteger('xp_awarded')->default(0);
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'scenario_id', 'period_key'], 'lenya_club_game_attempt_period_unique');
            $table->index(['user_id', 'game_key', 'status'], 'lenya_club_game_attempt_user_status_index');
        });

        $now = now();
        DB::table('lenya_club_game_scenarios')->insert([
            [
                'game_key' => 'inventory',
                'scenario_key' => 'coffee-reorder-easy',
                'difficulty' => 'easy',
                'title' => 'زمان مناسب سفارش قهوه',
                'description' => 'با توجه به سرعت فروش و زمان تأمین، نقطه سفارش مجدد را تشخیص بده.',
                'question' => 'موجودی قهوه ۳۸ بسته است. فروش روزانه ۱۲ بسته، زمان تأمین ۳ روز و موجودی اطمینان ۱۰ بسته است. بهترین تصمیم چیست؟',
                'scenario_data' => json_encode(['product' => 'قهوه ۲۵۰ گرمی', 'onHand' => 38, 'dailyDemand' => 12, 'leadTimeDays' => 3, 'safetyStock' => 10, 'reorderPoint' => 46], JSON_THROW_ON_ERROR),
                'options' => json_encode([
                    ['key' => 'reorder', 'label' => 'اکنون سفارش جدید ثبت کن'],
                    ['key' => 'wait', 'label' => 'تا کاهش موجودی صبر کن'],
                    ['key' => 'clearance', 'label' => 'برای فروش بیشتر تخفیف بده'],
                ], JSON_THROW_ON_ERROR),
                'correct_option' => 'reorder',
                'explanation' => 'نقطه سفارش برابر است با تقاضای روزانه × زمان تأمین + موجودی اطمینان؛ یعنی ۴۶ بسته. چون موجودی فعلی ۳۸ بسته است، سفارش باید اکنون ثبت شود.',
                'xp_reward' => 35,
                'is_active' => true,
                'sort_order' => 10,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'game_key' => 'inventory',
                'scenario_key' => 'tea-stock-buffer-medium',
                'difficulty' => 'medium',
                'title' => 'جلوگیری از انباشت چای',
                'description' => 'میان جلوگیری از کمبود و خرید بیش از نیاز تعادل برقرار کن.',
                'question' => '۱۷۰ بسته چای در انبار داری. میانگین فروش روزانه ۱۰ بسته، زمان تأمین ۴ روز و موجودی اطمینان ۲۰ بسته است. آیا سفارش مجدد لازم است؟',
                'scenario_data' => json_encode(['product' => 'چای ممتاز', 'onHand' => 170, 'dailyDemand' => 10, 'leadTimeDays' => 4, 'safetyStock' => 20, 'reorderPoint' => 60], JSON_THROW_ON_ERROR),
                'options' => json_encode([
                    ['key' => 'wait', 'label' => 'فعلاً سفارش نده و روند فروش را پایش کن'],
                    ['key' => 'reorder', 'label' => 'همین حالا یک سفارش بزرگ ثبت کن'],
                    ['key' => 'double', 'label' => 'موجودی را دو برابر کن'],
                ], JSON_THROW_ON_ERROR),
                'correct_option' => 'wait',
                'explanation' => 'نقطه سفارش ۶۰ بسته است. موجودی ۱۷۰ بسته‌ای بسیار بالاتر از این حد است؛ سفارش زودهنگام می‌تواند سرمایه را بی‌دلیل در موجودی راکد نگه دارد.',
                'xp_reward' => 45,
                'is_active' => true,
                'sort_order' => 20,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'game_key' => 'inventory',
                'scenario_key' => 'seasonal-demand-advanced',
                'difficulty' => 'advanced',
                'title' => 'افزایش تقاضای فصلی',
                'description' => 'تقاضای روزهای شلوغ را در محاسبه سفارش لحاظ کن.',
                'question' => 'برای یک محصول در هفته آینده فروش روزانه از ۸ به ۱۸ عدد می‌رسد. موجودی ۵۰، زمان تأمین ۲ روز و موجودی اطمینان ۲۰ عدد است. با تقاضای پیش‌بینی‌شده چه تصمیمی درست‌تر است؟',
                'scenario_data' => json_encode(['product' => 'بسته هدیه فصلی', 'onHand' => 50, 'dailyDemand' => 18, 'leadTimeDays' => 2, 'safetyStock' => 20, 'reorderPoint' => 56, 'forecastDemand' => 18], JSON_THROW_ON_ERROR),
                'options' => json_encode([
                    ['key' => 'reorder', 'label' => 'پیش از شروع دوره شلوغ سفارش ثبت کن'],
                    ['key' => 'wait', 'label' => 'فقط بر اساس فروش روزهای خلوت تصمیم بگیر'],
                    ['key' => 'ignore', 'label' => 'پیش‌بینی تقاضا را نادیده بگیر'],
                ], JSON_THROW_ON_ERROR),
                'correct_option' => 'reorder',
                'explanation' => 'با تقاضای پیش‌بینی‌شده، نقطه سفارش ۵۶ عدد است و موجودی ۵۰ عددی از آن پایین‌تر است. استفاده از داده پیش‌بینی‌شده مانع کمبود در دوره پرفروش می‌شود.',
                'xp_reward' => 55,
                'is_active' => true,
                'sort_order' => 30,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'game_key' => 'financial',
                'scenario_key' => 'profit-margin-easy',
                'difficulty' => 'easy',
                'title' => 'حاشیه سود واقعی',
                'description' => 'تفاوت درآمد، هزینه و سود را در یک مثال ساده ببین.',
                'question' => 'فروش یک روز ۵۰۰ هزار تومان، هزینه متغیر ۳۰۰ هزار تومان و هزینه ثابت تخصیص‌یافته ۱۰۰ هزار تومان است. حاشیه سود خالص این سناریو چند درصد است؟',
                'scenario_data' => json_encode(['revenue' => 500000, 'variableCosts' => 300000, 'fixedCosts' => 100000, 'profit' => 100000], JSON_THROW_ON_ERROR),
                'options' => json_encode([
                    ['key' => '20', 'label' => '۲۰ درصد'],
                    ['key' => '40', 'label' => '۴۰ درصد'],
                    ['key' => '60', 'label' => '۶۰ درصد'],
                ], JSON_THROW_ON_ERROR),
                'correct_option' => '20',
                'explanation' => 'سود برابر ۵۰۰٬۰۰۰ منهای ۳۰۰٬۰۰۰ منهای ۱۰۰٬۰۰۰، یعنی ۱۰۰٬۰۰۰ تومان است. تقسیم سود بر درآمد و ضرب در ۱۰۰، حاشیه سود ۲۰ درصد را می‌دهد.',
                'xp_reward' => 35,
                'is_active' => true,
                'sort_order' => 10,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'game_key' => 'financial',
                'scenario_key' => 'break-even-medium',
                'difficulty' => 'medium',
                'title' => 'نقطه سربه‌سر',
                'description' => 'تعداد فروش لازم برای پوشش هزینه ثابت را محاسبه کن.',
                'question' => 'هزینه ثابت دوره ۱۲۰ هزار تومان است. قیمت فروش هر واحد ۱۰۰۰ تومان و هزینه متغیر هر واحد ۶۰۰ تومان است. برای رسیدن به نقطه سربه‌سر چند واحد باید فروخته شود؟',
                'scenario_data' => json_encode(['fixedCosts' => 120000, 'unitPrice' => 1000, 'variableCostPerUnit' => 600, 'contributionPerUnit' => 400], JSON_THROW_ON_ERROR),
                'options' => json_encode([
                    ['key' => '120', 'label' => '۱۲۰ واحد'],
                    ['key' => '300', 'label' => '۳۰۰ واحد'],
                    ['key' => '600', 'label' => '۶۰۰ واحد'],
                ], JSON_THROW_ON_ERROR),
                'correct_option' => '300',
                'explanation' => 'حاشیه مشارکت هر واحد ۴۰۰ تومان است. هزینه ثابت ۱۲۰٬۰۰۰ را بر ۴۰۰ تقسیم کن؛ نقطه سربه‌سر ۳۰۰ واحد خواهد بود.',
                'xp_reward' => 45,
                'is_active' => true,
                'sort_order' => 20,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'game_key' => 'financial',
                'scenario_key' => 'cash-flow-advanced',
                'difficulty' => 'advanced',
                'title' => 'پیش‌بینی جریان نقدی',
                'description' => 'مانده وجه نقد پایان دوره را از روی ورودی‌ها و خروجی‌ها به دست بیاور.',
                'question' => 'موجودی نقد ابتدای دوره ۹۰ هزار تومان است. طی دوره ۴۵ هزار تومان وجه دریافت و ۷۰ هزار تومان پرداخت شده است. مانده نقد پایان دوره چقدر است؟',
                'scenario_data' => json_encode(['openingCash' => 90000, 'cashInflows' => 45000, 'cashOutflows' => 70000], JSON_THROW_ON_ERROR),
                'options' => json_encode([
                    ['key' => '65000', 'label' => '۶۵ هزار تومان'],
                    ['key' => '115000', 'label' => '۱۱۵ هزار تومان'],
                    ['key' => '205000', 'label' => '۲۰۵ هزار تومان'],
                ], JSON_THROW_ON_ERROR),
                'correct_option' => '65000',
                'explanation' => 'مانده نقد پایان دوره برابر است با ۹۰٬۰۰۰ + ۴۵٬۰۰۰ − ۷۰٬۰۰۰؛ یعنی ۶۵٬۰۰۰ تومان.',
                'xp_reward' => 55,
                'is_active' => true,
                'sort_order' => 30,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('lenya_club_game_attempts');
        Schema::dropIfExists('lenya_club_game_scenarios');
    }
};
