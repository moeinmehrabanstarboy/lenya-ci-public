<!DOCTYPE html>
<html lang="fa" dir="rtl" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#173529">
        <title>@yield('title', config('app.name'))</title>
        <meta name="description" content="@yield('description', 'لنیا؛ مدیریت یکپارچه امور مالی شخصی و عملیات کسب‌وکار.')">
        <meta property="og:type" content="website">
        <meta property="og:title" content="@yield('title', 'لنیا | مدیریت یکپارچه')">
        <meta property="og:description" content="@yield('description', 'امور مالی و عملیات کسب‌وکار را در یک فضای منسجم مدیریت کن.')">

        <script>
            (function () {
                const appearance = @json($appearance ?? 'system');
                if (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                    document.documentElement.classList.add('dark');
                }
            })();
        </script>

        <style>
            html { background-color: #f7f8f4; scroll-behavior: smooth; scroll-padding-top: 7rem; }
            html.dark { background-color: #111a16; }
            body { min-width: 320px; }
            ::selection { background: rgba(91, 174, 111, .28); }
            :focus-visible { outline: 3px solid #65a978; outline-offset: 3px; }
            @media (prefers-reduced-motion: reduce) {
                *, *::before, *::after { scroll-behavior: auto !important; animation-duration: .01ms !important; animation-iteration-count: 1 !important; transition-duration: .01ms !important; }
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @vite(['resources/css/app.css', 'resources/css/landing.css', 'resources/css/landing-experience.css', 'resources/js/landing.ts', 'resources/js/landing-experience.ts'])
    </head>
    <body data-landing-page class="landing-page bg-[#f7f8f4] font-sans text-[#172820] antialiased dark:bg-[#111a16] dark:text-[#eef5ef]">
        @include('landing.partials.header')
        <main id="main-content">
            @yield('content')
        </main>
        @include('landing.partials.footer')
        <button type="button" data-back-to-top class="landing-back-to-top" aria-label="بازگشت به بالای صفحه" title="بازگشت به بالا">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 19V5M5 12l7-7 7 7"/>
            </svg>
        </button>
    </body>
</html>
