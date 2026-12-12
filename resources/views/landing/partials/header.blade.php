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
                <a href="#solutions" data-scroll-link class="transition-colors hover:text-[#168453] dark:hover:text-[#9ce7b0]">راهکارها</a>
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
        @if ($solutions->isNotEmpty())
            <a href="#solutions" data-scroll-link class="whitespace-nowrap transition-colors hover:text-[#168453]">راهکارها</a>
        @endif
        <a href="#flow" data-scroll-link class="whitespace-nowrap transition-colors hover:text-[#168453]">گردش کار</a>
        <a href="#structure" data-scroll-link class="whitespace-nowrap transition-colors hover:text-[#168453]">ساختار</a>
        <a href="#faq" data-scroll-link class="whitespace-nowrap transition-colors hover:text-[#168453]">پرسش‌ها</a>
    </nav>
    <span class="landing-scroll-progress-track" aria-hidden="true">
        <span data-scroll-progress class="landing-scroll-progress-fill"></span>
    </span>
</header>
