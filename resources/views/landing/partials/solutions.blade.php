@if ($solutions->isNotEmpty())
    <section id="solutions" class="landing-public-solutions scroll-mt-28 bg-[#f3f7f1] py-20 sm:py-28 dark:bg-[#142019]">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <div class="mx-auto max-w-3xl text-center">
                <span class="inline-flex items-center gap-2 rounded-full border border-[#d7e8d8] bg-white/70 px-4 py-2 text-[11px] font-black text-[#34784d] dark:border-white/10 dark:bg-white/5 dark:text-[#a8e7b8]">
                    راهکارهای تخصصی لنیا
                </span>
                <h2 class="mt-5 text-3xl leading-[1.5] font-black tracking-tight text-[#1d3024] sm:text-4xl lg:text-5xl dark:text-white">
                    برای هر صنعت، صفحه‌ای متناسب با جریان کاری شما.
                </h2>
                <p class="mx-auto mt-5 max-w-2xl text-sm leading-8 text-[#718077] sm:text-base dark:text-[#aebbb2]">
                    جزئیات قابلیت‌ها، کاربردها و مسیر شروع را در صفحه اختصاصی هر حوزه ببینید.
                    این صفحات از استودیوی محتوای بازاریابی مدیریت و پس از تأیید منتشر می‌شوند.
                </p>
            </div>

            <div class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($solutions as $solution)
                    <a
                        href="{{ route('growth.landing.show', ['slug' => $solution->slug]) }}"
                        aria-label="مشاهده راهکار {{ $solution->industry?->name_fa }}"
                        class="group flex h-full flex-col rounded-[1.65rem] border border-[#e1e9df] bg-white p-6 transition-all duration-300 hover:-translate-y-1 hover:border-[#b8d8bd] hover:shadow-[0_24px_60px_-36px_rgba(35,91,54,.28)] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#398052] sm:p-7 dark:border-white/10 dark:bg-[#1a2821] dark:hover:border-emerald-800"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <span class="rounded-full bg-[#eaf4eb] px-3 py-1.5 text-[10px] font-bold text-[#398052] dark:bg-emerald-900/45 dark:text-[#a8e7b8]">
                                {{ $solution->industry?->name_fa ?? 'راهکار لنیا' }}
                            </span>
                            <span aria-hidden="true" class="flex size-9 items-center justify-center rounded-full bg-[#f1f6f0] text-sm text-[#43855a] transition-transform duration-300 group-hover:-translate-x-1 dark:bg-white/5 dark:text-[#a8e7b8]">←</span>
                        </div>
                        <h3 class="mt-7 text-lg leading-8 font-black text-[#263a2d] dark:text-[#eff5ef]">
                            {{ $solution->title }}
                        </h3>
                        @if ($solution->meta_description)
                            <p class="mt-3 flex-1 text-sm leading-8 text-[#78867d] dark:text-[#adbbb1]">
                                {{ $solution->meta_description }}
                            </p>
                        @else
                            <span class="flex-1"></span>
                        @endif
                        <span class="mt-7 inline-flex items-center gap-2 text-xs font-black text-[#43855a] dark:text-[#a8e7b8]">
                            مشاهده صفحه راهکار
                            <span aria-hidden="true">←</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif
