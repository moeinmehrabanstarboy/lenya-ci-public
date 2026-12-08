<section class="relative isolate overflow-hidden">
    <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 overflow-hidden">
        <div class="absolute -right-40 -top-48 size-[34rem] rounded-full bg-emerald-500/10 blur-3xl"></div>
        <div class="absolute -bottom-64 -left-40 size-[34rem] rounded-full bg-sky-500/10 blur-3xl"></div>
        <div class="absolute inset-0 opacity-[0.035] [background-image:linear-gradient(to_right,currentColor_1px,transparent_1px),linear-gradient(to_bottom,currentColor_1px,transparent_1px)] [background-size:52px_52px]"></div>
    </div>

    <div class="mx-auto grid max-w-7xl items-center gap-14 px-4 pb-20 pt-16 sm:px-6 md:pb-28 md:pt-24 lg:grid-cols-[1.05fr_.95fr] lg:gap-10">
        <div class="text-center lg:text-right">
            <span class="inline-flex items-center gap-2 rounded-full border border-emerald-500/25 bg-emerald-500/5 px-4 py-2 text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                <span class="size-2 rounded-full bg-emerald-500"></span>
                یک فضای منسجم برای مدیریت بهتر
            </span>

            <h1 class="mx-auto mt-7 max-w-3xl text-4xl leading-[1.55] font-black tracking-tight sm:text-5xl md:text-6xl md:leading-[1.45] lg:mx-0">
                مدیریت مالی و کسب‌وکار،
                <span class="bg-gradient-to-l from-emerald-600 to-teal-400 bg-clip-text text-transparent">روشن‌تر از همیشه</span>
            </h1>

            <p class="mx-auto mt-6 max-w-2xl text-base leading-9 text-muted-foreground sm:text-lg lg:mx-0">
                لنیا ابزارهای امور مالی شخصی و مدیریت کسب‌وکار را در یک محیط منظم کنار هم می‌آورد؛ از حساب‌ها و گزارش‌ها تا عملیات روزمره و همکاری تیمی.
            </p>

            <div class="mt-9 flex flex-wrap justify-center gap-3 lg:justify-start">
                @if ($canRegister)
                    <x-landing.button :href="route('register')" size="lg" class="min-w-40 shadow-xl shadow-primary/15">
                        شروع با لنیا <span aria-hidden="true">←</span>
                    </x-landing.button>
                @endif
                <x-landing.button href="#features" variant="outline" size="lg" class="min-w-40">آشنایی با امکانات</x-landing.button>
            </div>

            <div class="mt-9 flex flex-wrap items-center justify-center gap-x-6 gap-y-3 text-xs text-muted-foreground lg:justify-start">
                <span class="inline-flex items-center gap-2"><span class="text-emerald-600">✓</span> امور شخصی و سازمانی</span>
                <span class="inline-flex items-center gap-2"><span class="text-emerald-600">✓</span> مدیریت اعضا و نقش‌ها</span>
                <span class="inline-flex items-center gap-2"><span class="text-emerald-600">✓</span> ابزارهای تخصصی کسب‌وکار</span>
            </div>
        </div>

        <div class="relative mx-auto w-full max-w-xl">
            <div aria-hidden="true" class="absolute -inset-5 rounded-[2.5rem] bg-gradient-to-br from-emerald-500/15 via-transparent to-sky-500/15 blur-2xl"></div>
            <div class="relative rounded-[2rem] border border-border/80 bg-card/90 p-3 shadow-2xl shadow-slate-950/10 backdrop-blur">
                <div class="rounded-[1.45rem] bg-muted/55 p-4 sm:p-6">
                    <div class="flex items-center justify-between border-b border-border/70 pb-5">
                        <div>
                            <p class="text-xs text-muted-foreground">نمای کلی فضای کاری</p>
                            <p class="mt-1 text-lg font-bold">همه‌چیز در یک نگاه</p>
                        </div>
                        <span class="flex size-10 items-center justify-center rounded-xl bg-emerald-500/10 text-xl text-emerald-600">✳</span>
                    </div>
                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <div class="rounded-2xl border border-border/70 bg-card p-4">
                            <span class="text-xs text-muted-foreground">فضای شخصی</span>
                            <div class="mt-4 flex items-end justify-between gap-2">
                                <span class="text-sm font-bold">امور مالی</span>
                                <span class="rounded-lg bg-emerald-500/10 px-2 py-1 text-xs text-emerald-700 dark:text-emerald-300">شخصی</span>
                            </div>
                        </div>
                        <div class="rounded-2xl border border-border/70 bg-card p-4">
                            <span class="text-xs text-muted-foreground">فضای کسب‌وکار</span>
                            <div class="mt-4 flex items-end justify-between gap-2">
                                <span class="text-sm font-bold">عملیات</span>
                                <span class="rounded-lg bg-sky-500/10 px-2 py-1 text-xs text-sky-700 dark:text-sky-300">سازمانی</span>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 rounded-2xl border border-border/70 bg-card p-4">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-bold">ابزارهای مدیریت</span>
                            <span class="text-xs text-muted-foreground">محیط یکپارچه</span>
                        </div>
                        <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                            @foreach (['حساب‌ها', 'گزارش‌ها', 'اعضا', 'عملیات'] as $item)
                                <div class="rounded-xl bg-muted/70 px-2 py-3 text-center text-xs font-medium">{{ $item }}</div>
                            @endforeach
                        </div>
                    </div>
                    <div class="mt-3 flex items-center gap-3 rounded-2xl bg-primary p-4 text-primary-foreground">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white/15">✓</span>
                        <div>
                            <p class="text-sm font-bold">ساختار منظم، تصمیم‌گیری ساده‌تر</p>
                            <p class="mt-1 text-xs text-primary-foreground/70">اطلاعات و ابزارها در جای درست خودشان</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="absolute -bottom-5 -left-2 hidden rounded-2xl border border-border bg-card px-4 py-3 text-xs font-semibold shadow-xl sm:block">
                <span class="ml-2 text-emerald-600">●</span> طراحی‌شده برای جریان واقعی کار
            </div>
        </div>
    </div>
</section>