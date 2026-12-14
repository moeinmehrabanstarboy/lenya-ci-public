<footer class="landing-public-footer border-t border-[#e4eae2] bg-[#f3f6f1] dark:border-white/10 dark:bg-[#0e1712]">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 py-12 sm:px-6 sm:py-16 md:grid-cols-[1.5fr_1fr_1fr]">
        <div>
            <a href="{{ route('home') }}" class="inline-flex items-center gap-3 text-lg font-black text-[#1d3024] dark:text-white">
                <span class="flex size-10 items-center justify-center rounded-[1.15rem] bg-[#173b2e] text-white shadow-lg shadow-emerald-950/10">ل</span>
                لنیا
            </a>
            <p class="mt-5 max-w-sm text-sm leading-8 text-[#718077] dark:text-[#aebbb2]">فضایی یکپارچه برای مدیریت امور مالی شخصی و عملیات کسب‌وکار؛ با تمرکز بر نظم، شفافیت و همکاری.</p>
        </div>

        <div>
            <h2 class="text-sm font-black text-[#304536] dark:text-white">در لنیا بگرد</h2>
            <ul class="mt-5 space-y-3.5 text-sm text-[#718077] dark:text-[#aebbb2]">
                <li><a href="#features" class="transition-colors hover:text-[#26794a] dark:hover:text-[#a8e7b8]">امکانات</a></li>
                <li><a href="#businesses" class="transition-colors hover:text-[#26794a] dark:hover:text-[#a8e7b8]">برای کسب‌وکارها</a></li>
                @if ($solutions->isNotEmpty())
                    <li><a href="#solutions" class="transition-colors hover:text-[#26794a] dark:hover:text-[#a8e7b8]">صفحات راهکارها</a></li>
                @endif
                <li><a href="#how" class="transition-colors hover:text-[#26794a] dark:hover:text-[#a8e7b8]">شروع کار</a></li>
                <li><a href="#faq" class="transition-colors hover:text-[#26794a] dark:hover:text-[#a8e7b8]">سوالات متداول</a></li>
            </ul>
        </div>

        <div>
            <h2 class="text-sm font-black text-[#304536] dark:text-white">حساب کاربری</h2>
            <ul class="mt-5 space-y-3.5 text-sm text-[#718077] dark:text-[#aebbb2]">
                <li><a href="{{ route('login') }}" class="transition-colors hover:text-[#26794a] dark:hover:text-[#a8e7b8]">ورود</a></li>
                @if ($canRegister)
                    <li><a href="{{ route('register') }}" class="transition-colors hover:text-[#26794a] dark:hover:text-[#a8e7b8]">ثبت‌نام</a></li>
                @endif
            </ul>
        </div>
    </div>

    <div class="border-t border-[#e4eae2] px-4 py-5 dark:border-white/10">
        <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-3 text-center text-[11px] text-[#87948b] sm:flex-row sm:text-right">
            <span>© {{ now()->year }} لنیا. تمامی حقوق محفوظ است.</span>
            <span class="inline-flex items-center gap-2"><span class="size-1.5 rounded-full bg-[#54a76d]"></span> برای مدیریت روشن‌تر</span>
        </div>
    </div>
</footer>