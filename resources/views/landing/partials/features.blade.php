<section id="features" class="scroll-mt-28 py-20 sm:py-28">
    <div class="mx-auto max-w-7xl px-4 sm:px-6">
        <div class="mx-auto max-w-2xl text-center">
            <span class="text-xs font-bold tracking-widest text-emerald-600 dark:text-emerald-400">امکانات لنیا</span>
            <h2 class="mt-4 text-3xl leading-tight font-black sm:text-4xl">ابزارهای مهم، کنار هم</h2>
            <p class="mt-5 leading-8 text-muted-foreground">به‌جای پراکندگی بین ابزارهای مختلف، بخش‌های اصلی مدیریت را در یک تجربه منسجم دنبال کن.</p>
        </div>

        <div class="mt-14 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($features as $feature)
                <article class="group relative overflow-hidden rounded-3xl border border-border/80 bg-card p-6 transition-all duration-300 hover:-translate-y-1 hover:border-emerald-500/40 hover:shadow-xl hover:shadow-emerald-950/5 sm:p-7">
                    <div class="flex items-center justify-between">
                        <span class="flex size-11 items-center justify-center rounded-2xl bg-emerald-500/10 text-sm font-black text-emerald-700 dark:text-emerald-300">{{ $feature['number'] }}</span>
                        <span class="rounded-full bg-muted px-3 py-1 text-[11px] font-semibold text-muted-foreground">{{ $feature['eyebrow'] }}</span>
                    </div>
                    <h3 class="mt-7 text-lg font-extrabold">{{ $feature['title'] }}</h3>
                    <p class="mt-3 text-sm leading-8 text-muted-foreground">{{ $feature['text'] }}</p>
                    <div aria-hidden="true" class="absolute -bottom-10 -left-10 size-28 rounded-full bg-emerald-500/5 blur-2xl transition-colors group-hover:bg-emerald-500/15"></div>
                </article>
            @endforeach
        </div>
    </div>
</section>