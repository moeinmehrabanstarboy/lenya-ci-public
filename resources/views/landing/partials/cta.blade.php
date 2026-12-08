<section class="px-4 pb-20 sm:px-6 sm:pb-28">
    <div class="relative mx-auto max-w-7xl overflow-hidden rounded-[2rem] bg-primary px-6 py-14 text-center text-primary-foreground sm:px-12 sm:py-20">
        <div aria-hidden="true" class="absolute -right-20 -top-32 size-80 rounded-full border-[40px] border-white/5"></div>
        <div aria-hidden="true" class="absolute -bottom-48 -left-20 size-96 rounded-full bg-emerald-400/10 blur-3xl"></div>
        <div class="relative mx-auto max-w-2xl">
            <span class="text-xs font-bold tracking-widest text-primary-foreground/65">قدم بعدی با توست</span>
            <h2 class="mt-4 text-3xl leading-tight font-black sm:text-4xl">مدیریت منظم‌تر را از همین‌جا شروع کن</h2>
            <p class="mt-5 leading-8 text-primary-foreground/75">فضای کاری خودت را بساز و ابزارهای موردنیازت را در یک محیط یکپارچه در اختیار داشته باش.</p>
            <div class="mt-8">
                @if ($canRegister)
                    <x-landing.button :href="route('register')" variant="outline" size="lg" class="border-white/20 bg-white text-slate-900 hover:bg-white/90">ساخت حساب کاربری <span aria-hidden="true">←</span></x-landing.button>
                @else
                    <x-landing.button :href="route('login')" variant="outline" size="lg" class="border-white/20 bg-white text-slate-900 hover:bg-white/90">ورود به لنیا <span aria-hidden="true">←</span></x-landing.button>
                @endif
            </div>
        </div>
    </div>
</section>