<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $page->meta_title ?: $page->title }} | لنیا</title>
    <meta name="description" content="{{ $page->meta_description }}">
    <meta name="robots" content="index,follow">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-950 text-white antialiased">
    <header class="border-b border-white/10">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-6 py-5">
            <a href="/" class="text-2xl font-black tracking-tight">lenya<span class="text-emerald-400">.</span></a>
            <a href="#request-demo" class="rounded-full bg-emerald-400 px-5 py-2.5 text-sm font-bold text-slate-950 transition hover:bg-emerald-300">درخواست مشاوره</a>
        </div>
    </header>

    <main>
        <section class="relative overflow-hidden border-b border-white/10">
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_80%_20%,rgba(16,185,129,.2),transparent_35%)]"></div>
            <div class="relative mx-auto grid max-w-7xl gap-12 px-6 py-24 lg:grid-cols-[1.2fr_.8fr] lg:items-center">
                <div>
                    <p class="mb-5 text-sm font-bold tracking-widest text-emerald-300">{{ $industry->name_fa }}</p>
                    <h1 id="growth-hero-title" class="max-w-3xl text-4xl font-black leading-tight sm:text-6xl">{{ $page->title }}</h1>
                    @if($page->meta_description)
                        <p class="mt-7 max-w-2xl text-lg leading-9 text-slate-300">{{ $page->meta_description }}</p>
                    @endif
                    <a id="growth-primary-cta" href="#request-demo" class="mt-9 inline-flex rounded-full bg-emerald-400 px-7 py-4 font-bold text-slate-950 transition hover:-translate-y-1 hover:bg-emerald-300">تجربه دمو و دریافت مشاوره</a>
                </div>
                <div class="rounded-[2rem] border border-white/10 bg-white/5 p-8 shadow-2xl shadow-emerald-950/30">
                    <div class="mb-6 flex items-center gap-3"><span class="size-3 rounded-full bg-emerald-400"></span><span class="text-sm text-slate-300">مدیریت هوشمند، متناسب با صنعت شما</span></div>
                    <p class="text-2xl font-bold leading-relaxed">از داده‌های پراکنده تا تصمیم‌های روشن؛ جریان کارتان را یکپارچه کنید.</p>
                    <p class="mt-5 leading-8 text-slate-400">{{ $industry->description }}</p>
                </div>
            </div>
        </section>

        @foreach(($page->sections ?? []) as $section)
            <section class="mx-auto max-w-7xl px-6 py-16">
                @if(!empty($section['media_asset_id']) && isset($publicMediaUrls[$section['media_asset_id']]))
                    <figure class="mb-8 overflow-hidden rounded-3xl border border-white/10 bg-white/5">
                        <img
                            src="{{ $publicMediaUrls[$section['media_asset_id']] }}"
                            alt="{{ $publicMediaAltTexts[$section['media_asset_id']] ?? '' }}"
                            loading="lazy"
                            decoding="async"
                            class="max-h-[34rem] w-full object-cover"
                        >
                    </figure>
                @endif
                <div class="max-w-3xl">
                    @if(!empty($section['eyebrow']))
                        <p class="mb-3 text-sm font-bold text-emerald-300">{{ $section['eyebrow'] }}</p>
                    @endif
                    @if(!empty($section['title']))
                        <h2 class="text-3xl font-black leading-tight sm:text-4xl">{{ $section['title'] }}</h2>
                    @endif
                    @if(!empty($section['body']))
                        <p class="mt-5 whitespace-pre-line text-base leading-9 text-slate-300">{{ $section['body'] }}</p>
                    @endif
                </div>
                @if(!empty($section['items']) && is_array($section['items']))
                    <div class="mt-8 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        @foreach($section['items'] as $item)
                            <article class="rounded-2xl border border-white/10 bg-white/[.04] p-6">
                                <h3 class="font-bold">{{ $item['title'] ?? '' }}</h3>
                                <p class="mt-3 leading-7 text-slate-400">{{ $item['body'] ?? '' }}</p>
                            </article>
                        @endforeach
                    </div>
                @endif
            </section>
        @endforeach

        <section id="request-demo" class="border-t border-white/10 bg-slate-900/70">
            <div class="mx-auto grid max-w-7xl gap-12 px-6 py-20 lg:grid-cols-2">
                <div>
                    <p class="text-sm font-bold text-emerald-300">شروع یک تجربه بهتر</p>
                    <h2 class="mt-4 text-3xl font-black sm:text-4xl">برای شناخت نیاز کسب‌وکارتان آماده‌ایم.</h2>
                    <p class="mt-5 leading-8 text-slate-300">اطلاعات تماس را ثبت کنید تا برای بررسی نیازها و هماهنگی دمو با شما ارتباط بگیریم.</p>
                </div>
                <form method="POST" action="{{ route('growth.leads.store') }}" class="grid gap-4 rounded-3xl border border-white/10 bg-slate-950 p-7">
                    @csrf
                    <input type="hidden" name="industry_id" value="{{ $industry->id }}">
                    @if($campaignSlug)
                        <input type="hidden" name="campaign" value="{{ $campaignSlug }}">
                    @endif
                    <label class="sr-only" for="growth-website">وب‌سایت</label>
                    <input id="growth-website" name="website" tabindex="-1" autocomplete="off" class="absolute -left-[10000px] h-px w-px" aria-hidden="true">
                    <label class="grid gap-2 text-sm">نام و نام خانوادگی<input required name="name" maxlength="160" autocomplete="name" class="rounded-xl border border-white/10 bg-white/5 px-4 py-3 text-white"></label>
                    <label class="grid gap-2 text-sm">ایمیل<input type="email" name="email" maxlength="190" autocomplete="email" class="rounded-xl border border-white/10 bg-white/5 px-4 py-3 text-white"></label>
                    <label class="grid gap-2 text-sm">شماره تماس<input name="phone" maxlength="40" autocomplete="tel" class="rounded-xl border border-white/10 bg-white/5 px-4 py-3 text-white"></label>
                    <label class="grid gap-2 text-sm">نام کسب‌وکار<input name="company" maxlength="180" autocomplete="organization" class="rounded-xl border border-white/10 bg-white/5 px-4 py-3 text-white"></label>
                    <label class="grid gap-2 text-sm">توضیحات کوتاه<textarea name="message" rows="3" maxlength="3000" class="rounded-xl border border-white/10 bg-white/5 px-4 py-3 text-white"></textarea></label>
                    @if($errors->any())
                        <p class="text-sm text-rose-300">{{ $errors->first() }}</p>
                    @endif
                    @if(session('success'))
                        <p role="status" class="text-sm text-emerald-300">{{ session('success') }}</p>
                    @endif
                    <button class="rounded-xl bg-emerald-400 px-5 py-4 font-black text-slate-950 transition hover:bg-emerald-300">ثبت درخواست دمو</button>
                    <p class="text-xs leading-6 text-slate-500">اطلاعات شما فقط برای پیگیری همین درخواست استفاده می‌شود.</p>
                </form>
            </div>
        </section>
    </main>

    <div id="growth-consent" class="fixed inset-x-4 bottom-4 z-50 mx-auto hidden max-w-3xl rounded-2xl border border-white/15 bg-slate-900 p-5 shadow-2xl" role="dialog" aria-labelledby="growth-consent-title" aria-describedby="growth-consent-description">
        <h2 id="growth-consent-title" class="font-bold">تنظیمات حریم خصوصی</h2>
        <p id="growth-consent-description" class="mt-2 text-sm leading-7 text-slate-300">برای سنجش عملکرد این صفحه، رویدادهای ناشناس مانند بازدید و کلیک ثبت می‌شوند. می‌توانید این رهگیری اختیاری را بپذیرید یا رد کنید.</p>
        <div class="mt-4 flex flex-wrap gap-3">
            <button id="growth-consent-accept" type="button" class="rounded-xl bg-emerald-400 px-5 py-2.5 text-sm font-bold text-slate-950">پذیرش تحلیل ناشناس</button>
            <button id="growth-consent-reject" type="button" class="rounded-xl border border-white/20 px-5 py-2.5 text-sm font-bold text-white">عدم پذیرش</button>
        </div>
    </div>

    <script>
        (() => {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
            const keyName = 'lenya_growth_visitor_v1';
            const consentName = 'lenya_growth_analytics_consent';
            const banner = document.getElementById('growth-consent');
            const makeKey = () => {
                const bytes = new Uint8Array(32);
                crypto.getRandomValues(bytes);
                return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
            };
            const startTracking = () => {
                let visitorKey = localStorage.getItem(keyName);
                if (!visitorKey || !/^[a-f0-9]{64}$/i.test(visitorKey)) {
                    visitorKey = makeKey();
                    localStorage.setItem(keyName, visitorKey);
                }
                const sendEvent = (eventName) => {
                    fetch('/growth/events', {
                        method: 'POST',
                        keepalive: true,
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                        body: JSON.stringify({
                            event_uuid: crypto.randomUUID(),
                            event_name: eventName,
                            visitor_key: visitorKey,
                            industry_id: {{ (int) $industry->id }},
                            campaign_id: {{ $campaignId ? (int) $campaignId : 'null' }},
                            page_path: window.location.pathname,
                            referrer: document.referrer || undefined,
                            utm: Object.fromEntries([...new URLSearchParams(window.location.search).entries()].filter(([key]) => key.startsWith('utm_')))
                        })
                    }).catch(() => {});
                };
                sendEvent('page_view');
                document.querySelectorAll('a[href="#request-demo"]').forEach((link) => {
                    link.addEventListener('click', () => sendEvent('cta_click'));
                });
                document.querySelector('form[action="{{ route('growth.leads.store') }}"]')?.addEventListener('submit', () => sendEvent('lead_submit'));
                const csrfHeaders = { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' };
                @foreach($experiments as $experiment)
                    fetch('/growth/experiments/{{ $experiment }}/assign', {
                        method: 'POST',
                        headers: csrfHeaders,
                        body: JSON.stringify({ visitor_key: visitorKey })
                    }).then((response) => response.json()).then((data) => {
                        if (data.assigned && data.variant?.content?.headline) {
                            const heading = document.getElementById('growth-hero-title');
                            if (heading) heading.textContent = data.variant.content.headline;
                        }
                    }).catch(() => {});
                @endforeach
            };
            const consent = localStorage.getItem(consentName);
            if (consent === 'granted') {
                startTracking();
            } else if (consent !== 'denied' && banner) {
                banner.classList.remove('hidden');
            }
            document.getElementById('growth-consent-accept')?.addEventListener('click', () => {
                localStorage.setItem(consentName, 'granted');
                banner?.classList.add('hidden');
                startTracking();
            });
            document.getElementById('growth-consent-reject')?.addEventListener('click', () => {
                localStorage.setItem(consentName, 'denied');
                localStorage.removeItem(keyName);
                banner?.classList.add('hidden');
            });
        })();
    </script>

    <footer class="border-t border-white/10 px-6 py-8 text-center text-sm text-slate-500">© {{ date('Y') }} Lenya — مدیریت روشن، رشد پایدار</footer>
</body>
</html>
