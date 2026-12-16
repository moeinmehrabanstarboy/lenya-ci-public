<section id="faq" class="landing-public-faq scroll-mt-28 bg-[#fbfcf9] py-20 sm:py-28 dark:bg-[#111a16]">
    <div class="mx-auto grid max-w-7xl gap-12 px-4 sm:px-6 lg:grid-cols-[.75fr_1.25fr] lg:gap-20">
        <div>
            <span class="inline-flex items-center gap-2 text-xs font-black tracking-wide text-[#348256] dark:text-[#a8e7b8]"><span class="h-px w-7 bg-current"></span> سوالات متداول</span>
            <h2 class="mt-5 text-3xl leading-[1.5] font-black text-[#1d3024] sm:text-4xl dark:text-white">پیش از شروع،<br>هرچه می‌خواهی بدان.</h2>
            <p class="mt-5 max-w-sm text-sm leading-8 text-[#758279] dark:text-[#adbbb1]">پاسخ چند پرسش رایج درباره ساختار و شیوه استفاده از لنیا را اینجا پیدا می‌کنی.</p>
            <div class="mt-8 flex items-center gap-3 rounded-2xl border border-[#e5ece3] bg-white p-4 dark:border-white/10 dark:bg-[#1a2821]">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#eaf4eb] text-lg text-[#3b8252] dark:bg-emerald-900/45 dark:text-[#a8e7b8]">؟</span>
                <div><p class="text-xs font-black text-[#304536] dark:text-white">شفاف و مرحله‌به‌مرحله</p><p class="mt-1 text-[10px] text-[#87948b]">اطلاعات روشن برای شروع مطمئن</p></div>
            </div>
        </div>

        <div class="divide-y divide-[#e7ece5] border-y border-[#e7ece5] dark:divide-white/10 dark:border-white/10">
            @foreach ($faqs as $faq)
                <details class="group py-5 sm:py-6">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-5 text-sm font-black text-[#2b4032] sm:text-base dark:text-[#eff5ef] [&::-webkit-details-marker]:hidden">
                        {{ $faq['q'] }}
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full border border-[#e5ece3] bg-white text-lg font-normal text-[#6b8b73] transition-all duration-300 group-open:rotate-45 group-open:border-[#b9d9c0] group-open:bg-[#eaf4eb] group-open:text-[#2e7a49] dark:border-white/10 dark:bg-white/5 dark:text-[#a8e7b8]">+</span>
                    </summary>
                    <p class="max-w-2xl pt-4 pe-12 text-sm leading-8 text-[#758279] dark:text-[#adbbb1]">{{ $faq['a'] }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>