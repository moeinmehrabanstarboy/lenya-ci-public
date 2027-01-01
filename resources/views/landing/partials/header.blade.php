<header data-landing-header class="landing-public-header relative sticky top-0 z-50 border-b border-[#e6e9e2]/80 bg-[#f7f8f4]/90 backdrop-blur-2xl dark:border-white/10 dark:bg-[#111a16]/90">
    <div class="mx-auto flex h-[4.75rem] max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:h-20">
        <a href="{{ route('home') }}" class="group inline-flex shrink-0 items-center gap-3" aria-label="لنیا، صفحه اصلی">
            <span class="relative flex size-10 items-center justify-center overflow-hidden rounded-[1.1rem] bg-[#15372c] text-xl font-black text-white shadow-lg shadow-emerald-950/15 transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-105">
                ل
                <span aria-hidden="true" class="absolute -bottom-3 -left-2 size-7 rounded-full bg-[#a7e7b5]/35 blur-md"></span>
            </span>
            <span class="text-xl font-black tracking-tight text-[#17231d] dark:text-white">لنیا</span>
            <span class="hidden rounded-full border border-[#dce7dc] px-2.5 py-1 text-[10px] font-bold text-[#557061] sm:inline-flex dark:border-white/10 dark:text-[#b5c8bb]">مدیریت یکپارچه</span>
        </a>

        <nav aria-label="ناوبری اصلی" class="hidden items-center gap-6 text-sm font-medium text-[#68766d] xl:flex dark:text-[#b2bdb5]">
            <a href="#ecosystem" data-scroll-link class="transition-colors hover:text-[#168453] dark:hover:text-[#9ce7b0]">هسته لنیا</a>
            <a href="#features" data-scroll-link class="transition-colors hover:text-[#168453] dark:hover:text-[#9ce7b0]">امکانات</a>
            <a href="#businesses" data-scroll-link class="transition-colors hover:text-[#168453] dark:hover:text-[#9ce7b0]">صنایع</a>
            @if ($solutions->isNotEmpty())
                <details data-solution-menu class="solution-menu solution-menu--desktop group relative">
                    <summary data-solution-menu-trigger aria-label="نمایش کاربردهای لنیا" aria-controls="desktop-solution-mega-menu" aria-expanded="false" class="solution-menu__trigger solution-menu__trigger--desktop inline-flex cursor-pointer list-none items-center gap-2 rounded-xl px-3 py-2 transition-colors hover:text-[#168453] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#65a978] [&::-webkit-details-marker]:hidden dark:hover:text-[#9ce7b0]">
                        کاربردهای لنیا
                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="solution-menu__chevron size-3.5">
                            <path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </summary>
                    <div id="desktop-solution-mega-menu" data-solution-menu-panel class="solution-menu__panel solution-menu__panel--desktop">
                        <div class="solution-menu__panel-head">
                            <div class="min-w-0">
                                <span class="solution-menu__eyebrow">LENYA SOLUTIONS · {{ $solutions->count() }} راهکار تخصصی</span>
                                <p class="solution-menu__headline">یک تجربه منسجم، متناسب با کار تو</p>
                                <p class="solution-menu__subline">حوزه‌ات را انتخاب کن و با جزئیات راهکار لنیا آشنا شو.</p>
                            </div>
                            <div class="solution-menu__panel-actions">
                                <a href="#solutions" data-scroll-link class="solution-menu__all-link">
                                    همه راهکارها
                                    <span aria-hidden="true">←</span>
                                </a>
                                <button type="button" data-solution-menu-close class="solution-menu__close" aria-label="بستن کاربردهای لنیا">
                                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none">
                                        <path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                                    </svg>
                                    <span>بستن</span>
                                </button>
                            </div>
                        </div>
                        <div class="solution-menu__grid solution-menu__grid--desktop">
                            @foreach ($solutions as $solution)
                                <a data-solution-menu-item title="{{ $solution->title }}" href="{{ route('growth.landing.show', ['slug' => $solution->slug]) }}" class="solution-menu__item">
                                    <span class="solution-menu__item-index">{{ sprintf('%02d', $loop->iteration) }}</span>
                                    <span class="solution-menu__item-copy">
                                        <span class="solution-menu__item-industry">{{ $solution->industry?->name_fa ?? 'راهکار لنیا' }}</span>
                                        <span class="solution-menu__item-title">{{ $solution->title }}</span>
                                    </span>
                                    <span aria-hidden="true" class="solution-menu__item-arrow">←</span>
                                </a>
                            @endforeach
                        </div>
                        <div class="solution-menu__panel-foot">
                            <span>از فروشگاه و رستوران تا مدیریت مالی شخصی و اتوماسیون</span>
                            <span aria-hidden="true" class="solution-menu__foot-spark">✳</span>
                        </div>
                    </div>
                </details>
            @endif
            <a href="#flow" data-scroll-link class="transition-colors hover:text-[#168453] dark:hover:text-[#9ce7b0]">گردش کار</a>
            <a href="#structure" data-scroll-link class="transition-colors hover:text-[#168453] dark:hover:text-[#9ce7b0]">ساختار</a>
            <a href="#faq" data-scroll-link class="transition-colors hover:text-[#168453] dark:hover:text-[#9ce7b0]">پرسش‌ها</a>
            <a href="{{ route('docs.index') }}" class="transition-colors hover:text-[#168453] dark:hover:text-[#9ce7b0]">راهنمای لنیا</a>
        </nav>

        <div class="flex shrink-0 items-center gap-2 sm:gap-3">
            @auth
                <x-landing.button :href="route('dashboard')" size="sm" class="!h-11 !rounded-xl !bg-[#173b2e] !px-4 !text-white !shadow-md !shadow-emerald-950/10 hover:!bg-[#205541]">ورود به داشبورد <span aria-hidden="true">←</span></x-landing.button>
            @else
                <x-landing.button :href="route('login')" variant="ghost" size="sm" class="!h-11 !rounded-xl !px-3 !text-[#47564d] dark:!text-[#d4ded7]">ورود</x-landing.button>
                @if ($canRegister)
                    <x-landing.button :href="route('register')" size="sm" class="!h-11 !rounded-xl !bg-[#173b2e] !px-4 !text-white !shadow-md !shadow-emerald-950/10 hover:!bg-[#205541]">ساخت حساب <span aria-hidden="true">←</span></x-landing.button>
                @endif
            @endauth
        </div>
    </div>

    <nav aria-label="پیوندهای صفحه" class="mx-auto flex max-w-7xl items-center justify-start gap-6 overflow-x-auto border-t border-[#e9ece6] px-4 py-2.5 text-xs font-medium text-[#68766d] xl:hidden dark:border-white/10 dark:text-[#b2bdb5]">
        <a href="#ecosystem" data-scroll-link class="whitespace-nowrap transition-colors hover:text-[#168453]">هسته لنیا</a>
        <a href="#features" data-scroll-link class="whitespace-nowrap transition-colors hover:text-[#168453]">امکانات</a>
        <a href="#businesses" data-scroll-link class="whitespace-nowrap transition-colors hover:text-[#168453]">صنایع</a>
        <a href="#flow" data-scroll-link class="whitespace-nowrap transition-colors hover:text-[#168453]">گردش کار</a>
        <a href="#structure" data-scroll-link class="whitespace-nowrap transition-colors hover:text-[#168453]">ساختار</a>
        <a href="#faq" data-scroll-link class="whitespace-nowrap transition-colors hover:text-[#168453]">پرسش‌ها</a>
        <a href="{{ route('docs.index') }}" class="whitespace-nowrap font-bold text-[#34784d] transition-colors hover:text-[#168453] dark:text-[#a8e7b8]">راهنمای لنیا</a>
    </nav>

    @if ($solutions->isNotEmpty())
        <details data-solution-menu class="solution-menu solution-menu--mobile group border-t border-[#e9ece6] xl:hidden dark:border-white/10">
            <summary data-solution-menu-trigger aria-label="باز کردن کاربردهای لنیا" aria-controls="mobile-solution-mega-menu" aria-expanded="false" class="solution-menu__trigger solution-menu__trigger--mobile mx-auto flex max-w-7xl cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-xs font-black text-[#34784d] [&::-webkit-details-marker]:hidden sm:px-6 dark:text-[#a8e7b8]">
                <span class="inline-flex items-center gap-2">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="size-4">
                        <path d="M3 5.5h14M3 10h14M3 14.5h8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                    </svg>
                    کاربردهای لنیا
                </span>
                <span class="inline-flex items-center gap-2 text-[10px] font-medium text-[#849187] dark:text-[#aebbb2]">
                    {{ $solutions->count() }} راهکار
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="solution-menu__chevron size-3.5">
                        <path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
            </summary>
            <div id="mobile-solution-mega-menu" data-solution-menu-panel class="solution-menu__panel solution-menu__panel--mobile">
                <div class="solution-menu__panel-head solution-menu__panel-head--mobile">
                    <div class="min-w-0">
                        <span class="solution-menu__eyebrow">راهنمای انتخاب راهکار</span>
                        <p class="solution-menu__headline">لنیا برای حوزه تو</p>
                    </div>
                    <div class="solution-menu__panel-actions solution-menu__panel-actions--mobile">
                        <span class="solution-menu__mobile-count">{{ $solutions->count() }} مسیر</span>
                        <button type="button" data-solution-menu-close class="solution-menu__close" aria-label="بستن کاربردهای لنیا">
                            <svg aria-hidden="true" viewBox="0 0 20 20" fill="none">
                                <path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                            </svg>
                            <span>بستن</span>
                        </button>
                    </div>
                </div>
                <div class="solution-menu__grid solution-menu__grid--mobile">
                    @foreach ($solutions as $solution)
                        <a data-solution-menu-item title="{{ $solution->title }}" href="{{ route('growth.landing.show', ['slug' => $solution->slug]) }}" class="solution-menu__item">
                            <span class="solution-menu__item-index">{{ sprintf('%02d', $loop->iteration) }}</span>
                            <span class="solution-menu__item-copy">
                                <span class="solution-menu__item-industry">{{ $solution->industry?->name_fa ?? 'راهکار لنیا' }}</span>
                                <span class="solution-menu__item-title">{{ $solution->title }}</span>
                            </span>
                            <span aria-hidden="true" class="solution-menu__item-arrow">←</span>
                        </a>
                    @endforeach
                </div>
                <a href="#solutions" data-scroll-link class="solution-menu__all-link solution-menu__all-link--mobile">
                    مشاهده همه راهکارها
                    <span aria-hidden="true">←</span>
                </a>
            </div>
        </details>
    @endif

    <span class="landing-scroll-progress-track" aria-hidden="true">
        <span data-scroll-progress class="landing-scroll-progress-fill"></span>
    </span>
</header>
