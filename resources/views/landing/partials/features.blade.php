<section id="features" class="landing-public-features scroll-mt-28 bg-[#fbfcf9] py-20 sm:py-28 dark:bg-[#111a16]">
    <div class="mx-auto max-w-7xl px-4 sm:px-6">
        <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
            <div class="max-w-2xl">
                <span class="inline-flex items-center gap-2 text-xs font-black tracking-wide text-[#348256] dark:text-[#a8e7b8]"><span class="h-px w-7 bg-current"></span> امکانات لنیا</span>
                <h2 class="mt-5 text-3xl leading-[1.5] font-black tracking-tight text-[#1d3024] sm:text-4xl lg:text-[2.8rem] dark:text-white">ابزارهای مهم،<br class="hidden sm:block"> در کنار هم معنا پیدا می‌کنند.</h2>
            </div>
            <p class="max-w-md text-sm leading-8 text-[#718077] sm:text-base dark:text-[#aebbb2]">به‌جای رفت‌وآمد میان ابزارهای پراکنده، بخش‌های اصلی مدیریت را در یک تجربه منسجم دنبال کن؛ ساده‌تر، شفاف‌تر و منظم‌تر.</p>
        </div>

        <div class="mt-12 grid gap-4 sm:grid-cols-2 lg:mt-16 lg:grid-cols-3">
            @foreach ($features as $feature)
                <article class="group relative flex min-h-64 flex-col overflow-hidden rounded-[1.65rem] border border-[#e6ece4] bg-white p-6 transition-all duration-300 hover:-translate-y-1 hover:border-[#b8d8bd] hover:shadow-[0_24px_60px_-36px_rgba(35,91,54,.28)] sm:p-7 dark:border-white/10 dark:bg-[#1a2821] dark:hover:border-emerald-800">
                    <div aria-hidden="true" class="absolute -left-12 -top-12 size-36 rounded-full bg-[#e8f4e9] opacity-0 blur-2xl transition-opacity duration-300 group-hover:opacity-100 dark:bg-emerald-900/40"></div>
                    <div class="relative flex items-center justify-between">
                        <span class="flex size-12 items-center justify-center rounded-2xl bg-[#eaf4eb] text-sm font-black text-[#398052] dark:bg-emerald-900/45 dark:text-[#a8e7b8]">{{ $feature['number'] }}</span>
                        <span class="rounded-full border border-[#e9eee7] px-3 py-1.5 text-[10px] font-bold text-[#738178] dark:border-white/10 dark:text-[#b5c2b8]">{{ $feature['eyebrow'] }}</span>
                    </div>
                    <div class="relative mt-8">
                        <h3 class="text-lg font-black text-[#263a2d] dark:text-[#eff5ef]">{{ $feature['title'] }}</h3>
                        <p class="mt-3 text-sm leading-8 text-[#78867d] dark:text-[#adbbb1]">{{ $feature['text'] }}</p>
                    </div>
                    <div class="relative mt-auto flex items-center justify-between pt-7">
                        <span class="text-[10px] font-bold text-[#8b9a90]">بخشی از تجربه لنیا</span>
                        <span aria-hidden="true" class="flex size-8 items-center justify-center rounded-full bg-[#f1f6f0] text-sm text-[#43855a] transition-all duration-300 group-hover:-translate-x-1 group-hover:bg-[#dff0e1] dark:bg-white/5 dark:text-[#a8e7b8]">←</span>
                    </div>
                </article>
            @endforeach
        </div>
    </div>

    <div id="businesses" class="landing-public-industries mx-auto mt-24 max-w-7xl scroll-mt-28 px-4 sm:px-6 sm:mt-32">
        <div class="rounded-[2rem] border border-[#e3eae1] bg-[#f1f5ef] p-6 sm:p-9 lg:p-11 dark:border-white/10 dark:bg-[#17251d]">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <span class="text-xs font-black tracking-wide text-[#43865a] dark:text-[#a8e7b8]">پیش‌نمایش تعاملی صنایع</span>
                    <h2 class="mt-3 text-2xl font-black text-[#263a2d] sm:text-3xl dark:text-white">هر کسب‌وکار، ابزار خودش را دارد.</h2>
                </div>
                <p class="max-w-md text-sm leading-8 text-[#758279] dark:text-[#adbbb1]">یک حوزه را انتخاب کن تا نمونه‌ای از شاخص‌ها و نمای مدیریتی متناسب با آن را در داشبورد بالای صفحه ببینی.</p>
            </div>

            <div class="mt-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['icon' => '▦', 'title' => 'فروشگاه', 'text' => 'فروش، موجودی و مدیریت کالا', 'tone' => 'bg-[#e2f0e4] text-[#36764b]', 'metric_one_label' => 'فروش نمونه روز', 'metric_one_value' => '۱۲٫۸ م', 'metric_two_label' => 'کالای قابل مدیریت', 'metric_two_value' => '۳۸۶', 'chart_values' => [28, 48, 36, 64, 51, 76, 62, 88, 70, 96, 78, 84]],
                    ['icon' => '◒', 'title' => 'رستوران و کافه', 'text' => 'سفارش‌ها و عملیات روزانه', 'tone' => 'bg-[#f4eadb] text-[#987142]', 'metric_one_label' => 'سفارش نمونه امروز', 'metric_one_value' => '۱۲۴', 'metric_two_label' => 'میزهای فعال', 'metric_two_value' => '۱۸', 'chart_values' => [42, 34, 58, 46, 72, 61, 88, 66, 94, 76, 82, 98]],
                    ['icon' => '▣', 'title' => 'مجموعه بازی', 'text' => 'مدیریت خدمات و مجموعه', 'tone' => 'bg-[#e4edf5] text-[#4f7795]', 'metric_one_label' => 'جلسه نمونه امروز', 'metric_one_value' => '۴۲', 'metric_two_label' => 'ایستگاه‌های فعال', 'metric_two_value' => '۱۸', 'chart_values' => [22, 38, 48, 31, 58, 74, 54, 82, 68, 96, 76, 88]],
                    ['icon' => '⌂', 'title' => 'اقامتگاه', 'text' => 'اتاق‌ها و مدیریت اقامت', 'tone' => 'bg-[#eee8f5] text-[#80689b]', 'metric_one_label' => 'اقامت نمونه جاری', 'metric_one_value' => '۲۶', 'metric_two_label' => 'اتاق آماده', 'metric_two_value' => '۱۴', 'chart_values' => [54, 62, 48, 72, 65, 82, 74, 90, 68, 86, 78, 96]]
                ] as $vertical)
                    <article
                        class="group cursor-pointer rounded-2xl border border-white/90 bg-white p-5 transition-all duration-300 hover:-translate-y-1 hover:border-[#b8d8bd] hover:shadow-lg hover:shadow-[#234f32]/[0.06] dark:border-white/5 dark:bg-[#1d3025]"
                        data-metric-one-label="{{ $vertical['metric_one_label'] }}"
                        data-metric-one-value="{{ $vertical['metric_one_value'] }}"
                        data-metric-two-label="{{ $vertical['metric_two_label'] }}"
                        data-metric-two-value="{{ $vertical['metric_two_value'] }}"
                        data-chart-values="{{ implode(',', $vertical['chart_values']) }}"
                    >
                        <span class="flex size-11 items-center justify-center rounded-xl {{ $vertical['tone'] }} text-xl font-bold">{{ $vertical['icon'] }}</span>
                        <h3 class="mt-5 text-sm font-black text-[#2c4032] dark:text-white">{{ $vertical['title'] }}</h3>
                        <p class="mt-2 text-xs leading-7 text-[#829087] dark:text-[#aebbb2]">{{ $vertical['text'] }}</p>
                        <span class="mt-4 inline-flex items-center gap-2 text-[10px] font-bold text-[#43855a] dark:text-[#a8e7b8]">مشاهده در پیش‌نمایش <span aria-hidden="true">←</span></span>
                    </article>
                @endforeach
            </div>
            <p class="mt-4 text-[10px] leading-6 text-[#829087] dark:text-[#9eafa3]">مقادیر داشبورد، نمونه‌های نمایشی هستند و به اطلاعات حساب واقعی متصل نیستند.</p>
        </div>
    </div>
</section>
