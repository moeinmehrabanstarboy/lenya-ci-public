<footer class="border-t border-border/70 bg-muted/30">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 py-12 sm:px-6 md:grid-cols-[1.5fr_1fr_1fr]">
        <div>
            <a href="{{ route('home') }}" class="inline-flex items-center gap-3 text-lg font-black">
                <span class="flex size-9 items-center justify-center rounded-xl bg-primary text-primary-foreground">ل</span>
                لنیا
            </a>
            <p class="mt-4 max-w-sm text-sm leading-8 text-muted-foreground">فضایی یکپارچه برای مدیریت امور مالی شخصی و عملیات کسب‌وکار؛ با تمرکز بر نظم، شفافیت و همکاری.</p>
        </div>

        <div>
            <h2 class="text-sm font-extrabold">بخش‌های صفحه</h2>
            <ul class="mt-4 space-y-3 text-sm text-muted-foreground">
                <li><a href="#features" class="transition-colors hover:text-foreground">امکانات</a></li>
                <li><a href="#how" class="transition-colors hover:text-foreground">شروع کار</a></li>
                <li><a href="#faq" class="transition-colors hover:text-foreground">سوالات متداول</a></li>
            </ul>
        </div>

        <div>
            <h2 class="text-sm font-extrabold">حساب کاربری</h2>
            <ul class="mt-4 space-y-3 text-sm text-muted-foreground">
                <li><a href="{{ route('login') }}" class="transition-colors hover:text-foreground">ورود</a></li>
                @if ($canRegister)
                    <li><a href="{{ route('register') }}" class="transition-colors hover:text-foreground">ثبت‌نام</a></li>
                @endif
            </ul>
        </div>
    </div>

    <div class="border-t border-border/70 px-4 py-5 text-center text-xs text-muted-foreground">
        © {{ now()->year }} لنیا. تمامی حقوق محفوظ است.
    </div>
</footer>