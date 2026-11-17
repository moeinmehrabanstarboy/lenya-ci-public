<footer class="border-t">
    <div class="mx-auto grid max-w-6xl gap-8 px-4 py-12 text-sm md:grid-cols-4">
        <div class="md:col-span-2">
            <div class="text-lg font-bold">لنیا</div>
            <p class="mt-3 max-w-sm leading-7 text-muted-foreground">
                یک جمله‌ی کوتاه درباره‌ی نرم‌افزار و هدفش.
            </p>
        </div>

        <div>
            <div class="font-semibold">محصول</div>
            <ul class="mt-3 space-y-2 text-muted-foreground">
                <li><a href="#features" class="hover:text-foreground">امکانات</a></li>
                <li><a href="#how" class="hover:text-foreground">نحوه کار</a></li>
                <li><a href="#faq" class="hover:text-foreground">سوالات متداول</a></li>
            </ul>
        </div>

        <div>
            <div class="font-semibold">حساب کاربری</div>
            <ul class="mt-3 space-y-2 text-muted-foreground">
                <li><a href="{{ route('login') }}" class="hover:text-foreground">ورود</a></li>
                @if ($canRegister)
                    <li><a href="{{ route('register') }}" class="hover:text-foreground">ثبت‌نام</a></li>
                @endif
            </ul>
        </div>
    </div>

    <div class="border-t py-6 text-center text-xs text-muted-foreground">
        © {{ now()->year }} لنیا. تمامی حقوق محفوظ است.
    </div>
</footer>