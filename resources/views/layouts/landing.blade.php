<!DOCTYPE html>
<html lang="fa" dir="rtl" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#0b1720">
        <title>@yield('title', config('app.name'))</title>
        <meta name="description" content="@yield('description', 'لنیا؛ مدیریت یکپارچه امور مالی شخصی و عملیات کسب‌وکار.')">

        <script>
            (function () {
                const appearance = @json($appearance ?? 'system');
                if (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                    document.documentElement.classList.add('dark');
                }
            })();
        </script>

        <style>
            html { background-color: oklch(0.985 0.008 85); scroll-behavior: smooth; }
            html.dark { background-color: oklch(0.16 0.025 235); }
            body { min-width: 320px; }
            ::selection { background: oklch(0.78 0.13 158 / .35); }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @vite(['resources/css/app.css'])
    </head>
    <body class="bg-background font-sans text-foreground antialiased">
        @include('landing.partials.header')
        <main id="main-content">
            @yield('content')
        </main>
        @include('landing.partials.footer')
    </body>
</html>