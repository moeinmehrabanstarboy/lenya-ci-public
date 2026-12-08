<header class="sticky top-0 z-50 border-b border-border/70 bg-background/85 backdrop-blur-xl">
    <div class="mx-auto flex h-[4.5rem] max-w-7xl items-center justify-between gap-4 px-4 sm:px-6">
        <a href="{{ route('home') }}" class="group inline-flex shrink-0 items-center gap-3" aria-label="لنیا، صفحه اصلی">
            <span class="flex size-10 items-center justify-center rounded-2xl bg-primary text-lg font-black text-primary-foreground shadow-lg shadow-primary/15 transition-transform group-hover:-rotate-6">ل</span>
            <span class="text-xl font-black tracking-tight">لنیا</span>
        </a>

        <nav aria-label="ناوبری اصلی" class="hidden items-center gap-8 text-sm text-muted-foreground lg:flex">
            <a href="#features" class="transition-colors hover:text-foreground">امکانات</a>
            <a href="#how" class="transition-colors hover:text-foreground">شروع کار</a>
            <a href="#faq" class="transition-colors hover:text-foreground">سوالات متداول</a>
        </nav>

        <div class="flex shrink-0 items-center gap-2">
            @auth
                <x-landing.button :href="route('dashboard')" size="sm">ورود به داشبورد <span aria-hidden="true">←</span></x-landing.button>
            @else
                <x-landing.button :href="route('login')" variant="ghost" size="sm">ورود</x-landing.button>
                @if ($canRegister)
                    <x-landing.button :href="route('register')" size="sm">ساخت حساب <span aria-hidden="true">←</span></x-landing.button>
                @endif
            @endauth
        </div>
    </div>
    <nav aria-label="پیوندهای صفحه" class="mx-auto flex max-w-7xl items-center justify-center gap-6 overflow-x-auto px-4 pb-3 text-xs text-muted-foreground lg:hidden">
        <a href="#features" class="whitespace-nowrap hover:text-foreground">امکانات</a>
        <a href="#how" class="whitespace-nowrap hover:text-foreground">شروع کار</a>
        <a href="#faq" class="whitespace-nowrap hover:text-foreground">سوالات متداول</a>
    </nav>
</header>