<header data-landing-header class="relative sticky top-0 z-50 border-b border-[#e6e9e2]/80 bg-[#f7f8f4]/90 backdrop-blur-2xl dark:border-white/10 dark:bg-[#111a16]/90">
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
                <details data-solution-menu class="group relative">
                    <summary aria-label="نمایش کاربردهای لنیا" class="inline-flex cursor-pointer list-none items-center gap-2 transition-colors hover:text-[#168453] [&::-webkit-details-marker]:hidden dark:hover:text-[#9ce7b0]">
                        کاربردهای لنیا
                        <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="size-3.5 transition-transform duration-200 group-open:rotate-180">
                            <path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </summary>
                    <div class="absolute right-0 top-full z-[70] mt-4 w-80 max-w-[calc(100vw-2rem)] rounded-[1.4rem] border border-[#e1e9df] bg-white/95 p-3 shadow-[0_24px_70px_-28px_rgba(24,66,39,.32)] backdrop-blur-2xl dark:border-white/10 dark:bg-[#17251d]/[.98]">
                        <div class="flex items-center justify-between gap-3 border-b border-[#edf1eb] px-2 pb-3 dark:border-white/10">
                            <div>
                                <p class="text-xs font-black text-[#263a2d] dark:text-white">راهکارهای تخصصی</p>
                                <p class="mt-1 text-[10px] text-[#829087] dark:text-[#aebbb2]">متناسب با حوزه فعالیتت</p>
                            </div>
                            <a href="#solutions" data-scroll-link class="shrink-0 rounded-full bg-[#eaf4eb] px-3 py-2 text-[10px] font-black text-[#34784d] transition-colors hover:bg-[#dcefe0] dark:bg-emerald-900/40 dark:text-[#a8e7b8] dark:hover:bg-emerald-900/65">همه راهکارها</a>
                        </div>
                        <div class="mt-2 max-h-[60vh] space-y-1 overflow-y-auto overscroll-contain pe-1">
                            @foreach ($solutions as $solution)
                                <a data-solution-menu-item href="{{ route('growth.landing.show', ['slug' => $solution->slug]) }}" class="group/item flex items-center justify-between gap-3 rounded-xl px-3 py-3 transition-colors hover:bg-[#f1f7f0] focus-visible:bg-[#f1f7f0] dark:hover:bg-white/[.06] dark:focus-visible:bg-white/[.06]">
                                    <span class="min-w-0 text-xs font-bold leading-6 text-[#304536] group-hover/item:text-[#26794a] dark:text-[#eaf2eb] dark:group-hover/item:text-[#a8e7b8]">{{ $solution->title }}</span>
                                    <span class="shrink-0 rounded-full bg-[#f0f4ef] px-2 py-1 text-[9px] font-medium text-[#77877b] dark:bg-white/[.06] dark:text-[#aebbb2]">{{ $solution->industry?->name_fa ?? 'راهکار لنیا' }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </details>
            @endif
            <a href="#flow" data-scroll-link class="transition-colors hover:text-[#168453] dark:hover:text-[#9ce7b0]">گردش کار</a>
            <a href="#structure" data-scroll-link class="transition-colors hover:text-[#168453] dark:hover:text-[#9ce7b0]">ساختار</a>
            <a href="#faq" data-scroll-link class="transition-colors hover:text-[#168453] dark:hover:text-[#9ce7b0]">پرسش‌ها</a>
        </nav>

        <div class="flex shrink-0 items-center gap-2 sm:gap-3">
            @auth
                <x-landing.button :href="route('dashboard')" size="sm" class="!h-10 !rounded-xl !bg-[#173b2e] !px-4 !text-white !shadow-md !shadow-emerald-950/10 hover:!bg-[#205541]">ورود به داشبورد <span aria-hidden="true">←</span></x-landing.button>
            @else
                <x-landing.button :href="route('login')" variant="ghost" size="sm" class="!h-10 !rounded-xl !px-3 !text-[#47564d] dark:!text-[#d4ded7]">ورود</x-landing.button>
                @if ($canRegister)
                    <x-landing.button :href="route('register')" size="sm" class="!h-10 !rounded-xl !bg-[#173b2e] !px-4 !text-white !shadow-md !shadow-emerald-950/10 hover:!bg-[#205541]">ساخت حساب <span aria-hidden="true">←</span></x-landing.button>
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
    </nav>

    @if ($solutions->isNotEmpty())
        <details data-solution-menu class="group border-t border-[#e9ece6] xl:hidden dark:border-white/10">
            <summary aria-label="نمایش کاربردهای لنیا" class="mx-auto flex max-w-7xl cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-xs font-black text-[#34784d] [&::-webkit-details-marker]:hidden sm:px-6 dark:text-[#a8e7b8]">
                <span class="inline-flex items-center gap-2">
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="size-4">
                        <path d="M3 5.5h14M3 10h14M3 14.5h8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                    </svg>
                    کاربردهای لنیا
                </span>
                <span class="inline-flex items-center gap-2 text-[10px] font-medium text-[#849187] dark:text-[#aebbb2]">
                    {{ $solutions->count() }} صفحه منتشرشده
                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="size-3.5 transition-transform duration-200 group-open:rotate-180">
                        <path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
            </summary>
            <div class="mx-auto max-w-7xl px-4 pb-4 sm:px-6">
                <div class="grid gap-2 sm:grid-cols-2">
                    <a href="#solutions" data-scroll-link class="flex items-center justify-between rounded-xl border border-[#dce9dc] bg-[#edf6ee] px-4 py-3 text-xs font-black text-[#34784d] transition-colors hover:bg-[#e2f0e4] dark:border-emerald-900/50 dark:bg-emerald-950/35 dark:text-[#a8e7b8]">
                        مشاهده همه راهکارها <span aria-hidden="true">←</span>
                    </a>
                    @foreach ($solutions as $solution)
                        <a data-solution-menu-item href="{{ route('growth.landing.show', ['slug' => $solution->slug]) }}" class="flex items-center justify-between gap-3 rounded-xl border border-[#e5ebe3] bg-white/80 px-4 py-3 transition-colors hover:border-[#c5ddc8] hover:bg-[#f5f9f4] dark:border-white/10 dark:bg-white/[.035] dark:hover:bg-white/[.07]">
                            <span class="min-w-0 text-xs font-bold leading-6 text-[#304536] dark:text-[#eaf2eb]">{{ $solution->title }}</span>
                            <span class="shrink-0 text-[9px] text-[#829087] dark:text-[#aebbb2]">{{ $solution->industry?->name_fa ?? 'راهکار لنیا' }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </details>
    @endif

    <span class="landing-scroll-progress-track" aria-hidden="true">
        <span data-scroll-progress class="landing-scroll-progress-fill"></span>
    </span>
</header>
