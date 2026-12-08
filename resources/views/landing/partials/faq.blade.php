<section id="faq" class="scroll-mt-28 py-20 sm:py-24">
    <div class="mx-auto max-w-3xl px-4 sm:px-6">
        <div class="text-center">
            <span class="text-xs font-bold tracking-widest text-emerald-600 dark:text-emerald-400">پاسخ پرسش‌ها</span>
            <h2 class="mt-4 text-3xl font-black sm:text-4xl">سوالات متداول</h2>
        </div>

        <div class="mt-10 divide-y divide-border border-y border-border">
            @foreach ($faqs as $faq)
                <details class="group py-5">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-5 text-sm font-bold sm:text-base [&::-webkit-details-marker]:hidden">
                        {{ $faq['q'] }}
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-muted text-lg text-muted-foreground transition-all group-open:rotate-45 group-open:bg-emerald-500/10 group-open:text-emerald-600" aria-hidden="true">+</span>
                    </summary>
                    <p class="max-w-2xl pt-4 text-sm leading-8 text-muted-foreground">{{ $faq['a'] }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>