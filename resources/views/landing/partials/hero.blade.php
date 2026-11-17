<section class="mx-auto max-w-6xl px-4 py-20 text-center md:py-32">
    <span class="inline-block rounded-full border px-3 py-1 text-xs text-muted-foreground">
        نسخه‌ی جدید منتشر شد
    </span>

    <h1 class="mx-auto mt-6 max-w-3xl text-4xl font-bold leading-tight md:text-6xl md:leading-tight">
        کارهات رو ساده‌تر و سریع‌تر انجام بده
    </h1>

    <p class="mx-auto mt-6 max-w-2xl text-lg leading-8 text-muted-foreground">
        یک توضیح کوتاه و روشن درباره‌ی اینکه نرم‌افزارت چه مشکلی رو حل می‌کنه.
    </p>

    <div class="mt-10 flex flex-wrap justify-center gap-3">
        @if ($canRegister)
            <x-landing.button :href="route('register')" size="lg">
                شروع رایگان
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
            </x-landing.button>
        @endif
        <x-landing.button href="#features" variant="outline" size="lg">مشاهده امکانات</x-landing.button>
    </div>
</section>