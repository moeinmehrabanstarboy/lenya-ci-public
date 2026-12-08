<section id="how" class="scroll-mt-28 border-y border-border/70 bg-muted/40 py-20 sm:py-24">
    <div class="mx-auto max-w-7xl px-4 sm:px-6">
        <div class="mx-auto max-w-2xl text-center">
            <span class="text-xs font-bold tracking-widest text-emerald-600 dark:text-emerald-400">شروع ساده</span>
            <h2 class="mt-4 text-3xl font-black sm:text-4xl">از ایده تا مدیریت، در سه قدم</h2>
            <p class="mt-4 leading-8 text-muted-foreground">ساختار اولیه را تنظیم کن و متناسب با نیازت پیش برو.</p>
        </div>

        <div class="relative mt-14 grid gap-10 md:grid-cols-3 md:gap-6">
            <div aria-hidden="true" class="absolute right-[16%] left-[16%] top-6 hidden border-t border-dashed border-emerald-500/40 md:block"></div>
            @foreach ($steps as $step)
                <article class="relative text-center">
                    <div class="relative mx-auto flex size-12 items-center justify-center rounded-2xl border border-emerald-500/25 bg-card text-base font-black text-emerald-700 shadow-lg shadow-emerald-950/5 dark:text-emerald-300">{{ $loop->iteration }}</div>
                    <h3 class="mt-5 text-lg font-extrabold">{{ $step['title'] }}</h3>
                    <p class="mx-auto mt-2 max-w-xs text-sm leading-8 text-muted-foreground">{{ $step['text'] }}</p>
                </article>
            @endforeach
        </div>
    </div>
</section>