<header class="sticky top-0 z-50 border-b bg-background/80 backdrop-blur">
    <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4">
        <a href="{{ route('home') }}" class="text-xl font-bold">لنیا</a>

        <nav class="hidden gap-6 text-sm text-muted-foreground md:flex">
            <a href="#features" class="transition-colors hover:text-foreground">امکانات</a>
            <a href="#how" class="transition-colors hover:text-foreground">نحوه کار</a>
            <a href="#faq" class="transition-colors hover:text-foreground">سوالات متداول</a>
        </nav>

        <div class="flex items-center gap-2">
            @auth
                <x-landing.button :href="route('dashboard')" size="sm">داشبورد</x-landing.button>
            @else
                <x-landing.button :href="route('login')" variant="ghost" size="sm">ورود</x-landing.button>
                @if ($canRegister)
                    <x-landing.button :href="route('register')" size="sm">ثبت‌نام</x-landing.button>
                @endif
            @endauth
        </div>
    </div>
</header>