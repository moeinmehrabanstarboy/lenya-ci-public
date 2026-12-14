<section id="how" class="landing-public-steps scroll-mt-28 bg-[#fbfcf9] pb-20 sm:pb-28 dark:bg-[#111a16]">
    <div class="mx-auto max-w-7xl px-4 sm:px-6">
        <div class="relative overflow-hidden rounded-[2rem] bg-[#173529] px-6 py-14 text-white sm:px-10 sm:py-16 lg:px-14">
            <div aria-hidden="true" class="pointer-events-none absolute -left-20 -top-28 size-80 rounded-full border-[55px] border-white/[0.035]"></div>
            <div aria-hidden="true" class="pointer-events-none absolute -bottom-44 right-1/3 size-96 rounded-full bg-[#6dbb81]/10 blur-3xl"></div>

            <div class="relative grid gap-12 lg:grid-cols-[.8fr_1.2fr] lg:items-end">
                <div>
                    <span class="text-xs font-black tracking-wide text-[#a8dfb2]">شروع ساده و مرحله‌به‌مرحله</span>
                    <h2 class="mt-4 text-3xl leading-[1.5] font-black sm:text-4xl">از اولین ورود<br>تا مدیریت منظم.</h2>
                    <p class="mt-5 max-w-sm text-sm leading-8 text-white/65">بدون پیچیدگی شروع کن؛ ساختار اولیه را ایجاد کن و متناسب با نیازت گسترش بده.</p>
                </div>

                <div class="grid gap-3 sm:grid-cols-3">
                    @foreach ($steps as $step)
                        <article class="rounded-2xl border border-white/10 bg-white/[0.055] p-5 transition-colors hover:bg-white/[0.09] sm:p-5">
                            <div class="flex items-center justify-between">
                                <span class="text-3xl font-black text-[#a6dcb0]">۰{{ $loop->iteration }}</span>
                                <span class="flex size-8 items-center justify-center rounded-full border border-white/15 text-xs text-white/70">{{ $loop->iteration }} <span class="sr-only">از ۳</span></span>
                            </div>
                            <h3 class="mt-8 text-sm font-black text-white">{{ $step['title'] }}</h3>
                            <p class="mt-3 text-xs leading-7 text-white/60">{{ $step['text'] }}</p>
                        </article>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</section>