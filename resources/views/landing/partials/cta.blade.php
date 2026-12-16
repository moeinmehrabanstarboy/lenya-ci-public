<section class="landing-public-cta bg-[#fbfcf9] px-4 pb-20 sm:px-6 sm:pb-28 dark:bg-[#111a16]">
    <div class="relative mx-auto max-w-7xl overflow-hidden rounded-[2.1rem] bg-[#dff0e2] px-6 py-14 text-center sm:px-12 sm:py-20 dark:bg-[#1a3426]">
        <div aria-hidden="true" class="absolute -right-24 -top-40 size-96 rounded-full border-[55px] border-white/30"></div>
        <div aria-hidden="true" class="absolute -bottom-56 -left-20 size-[26rem] rounded-full bg-[#83c997]/35 blur-3xl"></div>
        <div class="relative mx-auto max-w-2xl">
            <span class="inline-flex rounded-full border border-[#b9dabb] bg-white/45 px-4 py-2 text-[11px] font-black text-[#39744a] dark:border-white/10 dark:bg-white/5 dark:text-[#b4e5be]">قدم بعدی از اینجا شروع می‌شود</span>
            <h2 class="mt-6 text-3xl leading-[1.5] font-black tracking-tight text-[#1c3826] sm:text-4xl dark:text-white">وقت آن رسیده مدیریت،<br class="hidden sm:block"> به جریان منظمی تبدیل شود.</h2>
            <p class="mx-auto mt-5 max-w-xl text-sm leading-8 text-[#577360] dark:text-[#bdd1c1]">فضای کاری خودت را بساز و ابزارهایی را که برای مدیریت روزمره نیاز داری، در یک محیط منسجم کنار هم داشته باش.</p>
            <div class="mt-8">
                @if ($canRegister)
                    <x-landing.button :href="route('register')" size="lg" class="!h-14 !rounded-2xl !bg-[#173b2e] !px-8 !font-bold !text-white !shadow-xl !shadow-[#173b2e]/15 hover:!bg-[#24583f]">شروع با لنیا <span aria-hidden="true">←</span></x-landing.button>
                @else
                    <x-landing.button :href="route('login')" size="lg" class="!h-14 !rounded-2xl !bg-[#173b2e] !px-8 !font-bold !text-white !shadow-xl !shadow-[#173b2e]/15 hover:!bg-[#24583f]">ورود به لنیا <span aria-hidden="true">←</span></x-landing.button>
                @endif
            </div>
        </div>
    </div>
</section>