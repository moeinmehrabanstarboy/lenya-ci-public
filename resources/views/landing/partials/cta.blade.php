<section class="mx-auto max-w-6xl px-4 pb-20">
    <div class="rounded-2xl bg-primary px-6 py-14 text-center text-primary-foreground">
        <h2 class="text-3xl font-bold">آماده‌ای شروع کنی؟</h2>
        <p class="mx-auto mt-4 max-w-xl opacity-80">همین الان حساب بساز و اولین قدم رو بردار.</p>
        <div class="mt-8">
            @if ($canRegister)
                <x-landing.button :href="route('register')" variant="outline" size="lg" class="text-foreground">
                    ساخت حساب رایگان
                </x-landing.button>
            @else
                <x-landing.button :href="route('login')" variant="outline" size="lg" class="text-foreground">
                    ورود به حساب
                </x-landing.button>
            @endif
        </div>
    </div>
</section>