<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="same-origin">
    <title>{{ $format === 'poster' ? 'پوستر' : 'کاتالوگ' }} | {{ $page->title }}</title>
    <style>
        :root { color-scheme: light; font-family: Tahoma, Arial, sans-serif; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f4f1; color: #172820; font-family: Tahoma, Arial, sans-serif; }
        .screen-actions { position: sticky; top: 0; z-index: 20; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 20px; border-bottom: 1px solid #dfe7df; background: #fff; color: #172820; box-shadow: 0 8px 24px rgba(15,35,23,.08); }
        .screen-actions p { margin: 0; font-size: 13px; line-height: 1.8; }
        .screen-actions button, .screen-actions a { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; border: 1px solid #dce7dc; border-radius: 12px; padding: 10px 18px; background: #edf5ee; color: #1d603d; font-weight: 800; text-decoration: none; cursor: pointer; }
        .artifact { width: min(100% - 32px, 980px); margin: 28px auto; border: 1px solid #dfe7df; background: #fff; box-shadow: 0 18px 55px rgba(18,44,55,.12); overflow: hidden; }
        .brand { display: inline-flex; align-items: center; gap: 7px; color: inherit; font-size: 18px; font-weight: 900; letter-spacing: -.04em; }
        .brand-dot { width: 8px; height: 8px; border-radius: 50%; background: #21b581; }
        .poster { min-height: 265mm; padding: 34px; background: radial-gradient(circle at 90% 8%, #d5f7ea, transparent 26%), linear-gradient(145deg,#102c37 0%,#174b54 56%,#102b38 100%); color: #fff; }
        .poster-top { display: flex; align-items: center; justify-content: space-between; gap: 16px; }
        .poster-top .brand { color: #fff; }
        .industry-pill { display: inline-flex; max-width: 70%; border: 1px solid rgba(255,255,255,.25); border-radius: 999px; padding: 8px 13px; color: #b7f4dc; font-size: 12px; font-weight: 800; }
        .poster-hero { padding: 52px 0 32px; }
        .poster-hero h1 { max-width: 760px; margin: 0; font-size: clamp(32px,5vw,58px); line-height: 1.35; letter-spacing: -.045em; }
        .poster-hero p { max-width: 700px; margin: 22px 0 0; color: #d3e2e4; font-size: 17px; line-height: 2.1; }
        .poster-feature-image { margin: 0 0 26px; overflow: hidden; border: 1px solid rgba(255,255,255,.2); border-radius: 18px; background: rgba(255,255,255,.07); }
        .poster-feature-image img { display: block; width: 100%; max-height: 66mm; object-fit: cover; }
        .poster-feature-image figcaption { padding: 8px 14px; color: #c3d6d9; font-size: 11px; }
        .poster-highlight-label { margin: 12px 0 16px; color: #9deacb; font-size: 12px; font-weight: 900; letter-spacing: .08em; }
        .poster-highlights { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 13px; }
        .poster-highlight { min-height: 104px; border: 1px solid rgba(255,255,255,.18); border-radius: 17px; padding: 18px; background: rgba(255,255,255,.07); break-inside: avoid; }
        .poster-highlight h2 { margin: 0; color: #fff; font-size: 15px; line-height: 1.8; }
        .poster-highlight p { margin: 8px 0 0; color: #c3d6d9; font-size: 12px; line-height: 1.9; }
        .poster-footer { display: flex; align-items: center; justify-content: space-between; gap: 14px; margin-top: 40px; padding-top: 20px; border-top: 1px solid rgba(255,255,255,.18); color: #c2d7d9; font-size: 12px; line-height: 1.8; }
        .poster-footer strong { color: #9deacb; }
        .catalog { background: #fff; }
        .catalog-cover { min-height: 250mm; display: flex; flex-direction: column; justify-content: space-between; padding: 42px; color: #fff; background: radial-gradient(circle at 85% 12%, #287d69, transparent 30%), linear-gradient(145deg,#102b38,#18545a); }
        .catalog-cover .brand { color: #fff; }
        .catalog-cover .industry-pill { color: #a7f0d1; }
        .catalog-cover h1 { max-width: 720px; margin: 30px 0 0; font-size: 50px; line-height: 1.4; }
        .catalog-cover .description { max-width: 680px; color: #d0e0e2; font-size: 16px; line-height: 2.1; }
        .catalog-cover-footer { display: flex; align-items: end; justify-content: space-between; gap: 20px; color: #a9c5c8; font-size: 12px; }
        .catalog-content { padding: 30px 42px 44px; }
        .catalog-section { padding: 25px 0; border-bottom: 1px solid #e6eceb; break-inside: avoid; }
        .catalog-section:last-child { border-bottom: 0; }
        .catalog-section img { display: block; width: 100%; max-height: 90mm; margin-bottom: 20px; border-radius: 14px; object-fit: cover; }
        .catalog-section .eyebrow { margin: 0 0 8px; color: #14815e; font-size: 11px; font-weight: 900; }
        .catalog-section h2 { margin: 0; color: #102f37; font-size: 24px; line-height: 1.5; }
        .catalog-section .body { margin: 12px 0 0; color: #50636a; white-space: pre-line; font-size: 13px; line-height: 2.05; }
        .catalog-items { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 10px; margin-top: 18px; }
        .catalog-item { border: 1px solid #e1ebe7; border-radius: 12px; padding: 14px; background: #f7fbf9; break-inside: avoid; }
        .catalog-item h3 { margin: 0; color: #174e43; font-size: 13px; line-height: 1.8; }
        .catalog-item p { margin: 6px 0 0; color: #53676b; font-size: 11px; line-height: 1.9; }
        .catalog-footer { display: flex; justify-content: space-between; gap: 12px; padding: 18px 42px 26px; border-top: 1px solid #e7eceb; color: #708187; font-size: 10px; }
        @media (max-width: 640px) {
            .poster { padding: 24px 18px; }
            .poster-hero { padding-top: 36px; }
            .poster-highlights, .catalog-items { grid-template-columns: 1fr; }
            .poster-footer, .catalog-cover-footer { align-items: start; flex-direction: column; }
            .catalog-cover { min-height: 70vh; padding: 28px; }
            .catalog-cover h1 { font-size: 36px; }
            .catalog-content { padding: 20px 24px 30px; }
            .catalog-footer { padding-inline: 24px; }
        }
        @media print {
            body { background: #fff; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .screen-actions { display: none !important; }
            .artifact { width: 100%; margin: 0; box-shadow: none; overflow: visible; }
            @page { size: A4 portrait; margin: 0; }
            .poster { min-height: 297mm; padding: 24mm 18mm; }
            .catalog-cover { min-height: 297mm; break-after: page; }
            .catalog-content { padding: 14mm 16mm; }
            .catalog-section { break-inside: avoid; }
            .catalog-footer { padding: 8mm 16mm; }
        }
        .screen-actions :where(button, a):focus-visible { outline: 2px solid #28774b; outline-offset: 3px; }
        @media (prefers-reduced-motion: reduce) { .screen-actions :where(button, a) { transition: none !important; } }
    </style>
</head>
<body>
    <nav class="screen-actions" aria-label="ابزار خروجی">
        <p>این خروجی فقط از نسخه منتشرشده صفحه ساخته شده است. در پنجره چاپ، گزینه «ذخیره به‌صورت PDF» را انتخاب کنید.</p>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
            <a href="{{ $publicUrl }}" target="_blank" rel="noopener noreferrer">مشاهده صفحه عمومی</a>
            <button type="button" onclick="window.print()">چاپ / ذخیره PDF</button>
        </div>
    </nav>

    <main class="artifact">
        @if($format === 'poster')
            <article class="poster">
                <header class="poster-top">
                    <span class="brand">lenya<span class="brand-dot"></span></span>
                    <span class="industry-pill">{{ $industry->name_fa }}</span>
                </header>
                <section class="poster-hero">
                    <h1>{{ $page->title }}</h1>
                    @if($page->meta_description)
                        <p>{{ $page->meta_description }}</p>
                    @endif
                </section>
                @if($featuredImage && $featuredImage['media_url'])
                    <figure class="poster-feature-image">
                        <img src="{{ $featuredImage['media_url'] }}" alt="{{ $featuredImage['media_alt_text'] }}" loading="eager">
                        @if($featuredImage['media_caption'])
                            <figcaption>{{ $featuredImage['media_caption'] }}</figcaption>
                        @endif
                    </figure>
                @endif
                @if($highlights->isNotEmpty())
                    <p class="poster-highlight-label">گزیده‌ای از قابلیت‌ها و بخش‌های منتشرشده</p>
                    <section class="poster-highlights">
                        @foreach($highlights as $highlight)
                            <article class="poster-highlight">
                                <h2>{{ $highlight['title'] }}</h2>
                                @if($highlight['body'])
                                    <p>{{ $highlight['body'] }}</p>
                                @endif
                            </article>
                        @endforeach
                    </section>
                @endif
                <footer class="poster-footer">
                    <span>راهکارهای مدیریتی و عملیاتی متناسب با صنعت شما</span>
                    <strong>پلتفرم لنیا</strong>
                </footer>
            </article>
        @else
            <article class="catalog">
                <header class="catalog-cover">
                    <div class="catalog-cover-footer">
                        <span class="brand">lenya<span class="brand-dot"></span></span>
                        <span class="industry-pill">{{ $industry->name_fa }}</span>
                    </div>
                    <div>
                        <h1>{{ $page->title }}</h1>
                        @if($page->meta_description)
                            <p class="description">{{ $page->meta_description }}</p>
                        @endif
                    </div>
                    <footer class="catalog-cover-footer">
                        <span>کاتالوگ معرفی راهکارهای لنیا</span>
                        <span>{{ $page->published_at?->format('Y/m/d') }}</span>
                    </footer>
                </header>
                <div class="catalog-content">
                    @foreach($sections as $section)
                        <section class="catalog-section">
                            @if($section['media_url'])
                                <img src="{{ $section['media_url'] }}" alt="{{ $section['media_alt_text'] }}" loading="eager">
                                @if($section['media_caption'])
                                    <p class="eyebrow">{{ $section['media_caption'] }}</p>
                                @endif
                            @endif
                            @if($section['eyebrow'])
                                <p class="eyebrow">{{ $section['eyebrow'] }}</p>
                            @endif
                            @if($section['title'])
                                <h2>{{ $section['title'] }}</h2>
                            @endif
                            @if($section['body'])
                                <p class="body">{{ $section['body'] }}</p>
                            @endif
                            @if(count($section['items']))
                                <div class="catalog-items">
                                    @foreach($section['items'] as $item)
                                        <article class="catalog-item">
                                            <h3>{{ $item['title'] ?? '' }}</h3>
                                            @if(!empty($item['body']))
                                                <p>{{ $item['body'] }}</p>
                                            @endif
                                        </article>
                                    @endforeach
                                </div>
                            @endif
                        </section>
                    @endforeach
                </div>
                <footer class="catalog-footer">
                    <span>محتوای کاتالوگ از نسخه تأییدشده صفحه فرود استخراج شده است.</span>
                    <span>{{ $page->title }} · lenya</span>
                </footer>
            </article>
        @endif
    </main>
</body>
</html>
