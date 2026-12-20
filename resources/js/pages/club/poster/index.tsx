import { useMemo, useRef, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Download, ImageDown, Plus, Trash2 } from 'lucide-react';

import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Template = {
    key: string;
    title: string;
    description: string;
    accentColor: string;
};
type Poster = {
    id: number;
    title: string;
    canvasSize: string;
    templateTitle: string | null;
    createdAt: string | null;
};
type Design = {
    brand: string;
    headline: string;
    body: string;
    call_to_action: string;
    foreground_color: string;
    background_color: string;
    accent_color: string;
    canvas_size: 'portrait' | 'square' | 'story';
    template_key: string;
};
type Selected = {
    id: number;
    title: string;
    design: Omit<Design, 'template_key'>;
    templateKey: string;
    svgDataUri: string;
};
type Props = {
    templates: Template[];
    posters: Poster[];
    selected: Selected | null;
};

const date = (value: string | null) =>
    value
        ? new Intl.DateTimeFormat('fa-IR', { dateStyle: 'medium' }).format(
              new Date(value),
          )
        : '—';

function wrap(value: string, limit: number, maxLines: number): string[] {
    const words = value.trim().split(/\s+/u).filter(Boolean);
    const lines: string[] = [];
    let line = '';

    for (const word of words) {
        const candidate = line ? line + ' ' + word : word;
        if (candidate.length > limit && line) {
            lines.push(line);
            line = word;
        } else {
            line = candidate;
        }
        if (lines.length >= maxLines) break;
    }
    if (line && lines.length < maxLines) lines.push(line);
    return lines;
}

function PosterPreview({
    design,
    templateKey,
    svgRef,
}: {
    design: Design;
    templateKey: string;
    svgRef: React.RefObject<SVGSVGElement | null>;
}) {
    const [width, height] =
        design.canvas_size === 'square'
            ? [1080, 1080]
            : design.canvas_size === 'story'
              ? [1080, 1920]
              : [1080, 1350];
    const headlineLines = useMemo(
        () => wrap(design.headline, 23, 3),
        [design.headline],
    );
    const bodyLines = useMemo(() => wrap(design.body, 39, 8), [design.body]);
    const headlineY = Math.floor(height * 0.39);
    const bodyY = headlineY + headlineLines.length * 92 + 52;
    const ctaY = height - 150;

    return (
        <svg
            ref={svgRef}
            xmlns="http://www.w3.org/2000/svg"
            width={width}
            height={height}
            viewBox={'0 0 ' + width + ' ' + height}
            role="img"
            aria-label="پیش‌نمایش پوستر"
            className="block h-auto w-full rounded-xl"
        >
            <rect width="100%" height="100%" fill={design.background_color} />
            {templateKey === 'campaign' ? (
                <path
                    d="M0 0 H1080 V260 Q760 390 0 220 Z"
                    fill={design.accent_color}
                    opacity="0.14"
                />
            ) : templateKey === 'announcement' ? (
                <rect
                    x="70"
                    y="250"
                    width="940"
                    height={Math.max(180, height - 520)}
                    rx="52"
                    fill={design.accent_color}
                    opacity="0.08"
                />
            ) : (
                <>
                    <circle
                        cx="850"
                        cy="320"
                        r="230"
                        fill={design.accent_color}
                        opacity="0.14"
                    />
                    <circle
                        cx="1010"
                        cy="220"
                        r="92"
                        fill={design.accent_color}
                        opacity="0.12"
                    />
                </>
            )}
            <g fontFamily="Vazirmatn, Tahoma, sans-serif" direction="rtl">
                <text
                    x="980"
                    y="118"
                    textAnchor="end"
                    fontSize="28"
                    fontWeight="700"
                    fill={design.accent_color}
                >
                    {design.brand || 'LENYA'}
                </text>
                <rect
                    x="800"
                    y="165"
                    width="180"
                    height="5"
                    rx="2.5"
                    fill={design.accent_color}
                />
                <text
                    x="980"
                    y={Math.floor(height * 0.29)}
                    textAnchor="end"
                    fontSize="25"
                    fill={design.accent_color}
                    fontWeight="600"
                >
                    {templateKey === 'campaign'
                        ? 'پیشنهاد ویژه'
                        : templateKey === 'announcement'
                          ? 'اطلاعیه'
                          : 'معرفی محصول'}
                </text>
                <text
                    x="980"
                    y={headlineY}
                    textAnchor="end"
                    fontSize="74"
                    fontWeight="700"
                    fill={design.foreground_color}
                >
                    {headlineLines.map((line, index) => (
                        <tspan key={index} x="980" dy={index === 0 ? 0 : 90}>
                            {line}
                        </tspan>
                    ))}
                </text>
                <text
                    x="980"
                    y={bodyY}
                    textAnchor="end"
                    fontSize="32"
                    fill={design.foreground_color}
                    opacity="0.82"
                >
                    {bodyLines.map((line, index) => (
                        <tspan key={index} x="980" dy={index === 0 ? 0 : 53}>
                            {line}
                        </tspan>
                    ))}
                </text>
                <rect
                    x="100"
                    y={ctaY}
                    width="880"
                    height="82"
                    rx="22"
                    fill={design.accent_color}
                />
                <text
                    x="540"
                    y={ctaY + 53}
                    textAnchor="middle"
                    fontSize="30"
                    fontWeight="700"
                    fill="#FFFFFF"
                >
                    {design.call_to_action || 'بیشتر بدانید'}
                </text>
                <text
                    x="980"
                    y={height - 58}
                    textAnchor="end"
                    fontSize="18"
                    fill={design.foreground_color}
                    opacity="0.55"
                >
                    طراحی‌شده با استودیوی پوستر Lenya
                </text>
            </g>
        </svg>
    );
}

export default function LenyaClubPosterStudio({
    templates,
    posters,
    selected,
}: Props) {
    const svgRef = useRef<SVGSVGElement>(null);
    const [pngBusy, setPngBusy] = useState(false);
    const [pngError, setPngError] = useState<string | null>(null);
    const initialDesign = selected?.design;
    const initialTemplate =
        selected?.templateKey ?? templates[0]?.key ?? 'product';
    const initialAccent =
        selected?.design.accent_color ??
        templates.find((item) => item.key === initialTemplate)?.accentColor ??
        '#8B5CF6';
    const form = useForm<Design & { title: string }>({
        title: selected?.title ?? '',
        template_key: initialTemplate,
        brand: initialDesign?.brand ?? 'LENYA',
        headline: initialDesign?.headline ?? 'محصولی که دوستش دارید',
        body:
            initialDesign?.body ?? 'کیفیت، سادگی و تجربه‌ای متفاوت برای هر روز.',
        call_to_action: initialDesign?.call_to_action ?? 'همین حالا ببینید',
        foreground_color: initialDesign?.foreground_color ?? '#172554',
        background_color: initialDesign?.background_color ?? '#FFFFFF',
        accent_color: initialAccent,
        canvas_size: initialDesign?.canvas_size ?? 'portrait',
    });

    function selectTemplate(template: Template) {
        form.setData((current) => ({
            ...current,
            template_key: template.key,
            accent_color: template.accentColor,
        }));
    }

    function save(event: React.FormEvent) {
        event.preventDefault();
        form.post('/club/posters', { preserveScroll: true });
    }

    async function downloadPng() {
        const svg = svgRef.current;
        if (!svg) return;

        setPngBusy(true);
        setPngError(null);
        let objectUrl: string | null = null;

        try {
            const markup = new XMLSerializer().serializeToString(svg);
            const blob = new Blob([markup], {
                type: 'image/svg+xml;charset=utf-8',
            });
            objectUrl = URL.createObjectURL(blob);
            const image = new Image();

            await new Promise<void>((resolve, reject) => {
                image.onload = () => resolve();
                image.onerror = () =>
                    reject(new Error('تصویر پوستر برای خروجی PNG آماده نشد.'));
                image.src = objectUrl as string;
            });

            const canvas = document.createElement('canvas');
            const bounds = svg.viewBox.baseVal;
            canvas.width = bounds.width || 1080;
            canvas.height = bounds.height || 1350;
            const context = canvas.getContext('2d');
            if (!context)
                throw new Error('امکان آماده‌سازی خروجی تصویری وجود ندارد.');

            context.drawImage(image, 0, 0, canvas.width, canvas.height);
            const png = await new Promise<Blob>((resolve, reject) => {
                canvas.toBlob(
                    (result) =>
                        result
                            ? resolve(result)
                            : reject(new Error('ساخت فایل PNG انجام نشد.')),
                    'image/png',
                );
            });
            const pngUrl = URL.createObjectURL(png);
            const anchor = document.createElement('a');
            anchor.href = pngUrl;
            anchor.download = 'lenya-poster.png';
            anchor.click();
            URL.revokeObjectURL(pngUrl);
        } catch (error) {
            setPngError(
                error instanceof Error ? error.message : 'خروجی PNG ساخته نشد.',
            );
        } finally {
            if (objectUrl) URL.revokeObjectURL(objectUrl);
            setPngBusy(false);
        }
    }

    function removePoster(poster: Poster) {
        if (!window.confirm('طرح «' + poster.title + '» حذف شود؟')) return;
        router.delete('/club/posters/' + poster.id, { preserveScroll: true });
    }

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Lenya Club', href: '/club' },
                { title: 'استودیوی پوستر', href: '/club/posters' },
            ]}
        >
            <Head title="استودیوی پوستر | Lenya Club" />
            <main
                dir="rtl"
                className="mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="space-y-2">
                    <p className="text-sm font-bold text-primary">
                        استودیوی خلاقانه فضای شخصی
                    </p>
                    <h1 className="text-3xl font-black tracking-tight">
                        استودیوی پوستر
                    </h1>
                    <p className="max-w-3xl text-sm leading-7 text-muted-foreground">
                        از قالب‌های آماده شروع کن، متن و رنگ‌ها را تغییر بده و
                        خروجی SVG یا PNG با اندازه بزرگ بگیر. طرح‌ها فقط در فضای
                        شخصی خودت ذخیره می‌شوند.
                    </p>
                </header>

                <div className="grid gap-5 xl:grid-cols-[1fr_0.9fr]">
                    <div className="space-y-5">
                        <Card>
                            <CardHeader>
                                <CardTitle>انتخاب قالب</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-3 sm:grid-cols-3">
                                {templates.map((template) => (
                                    <button
                                        key={template.key}
                                        type="button"
                                        onClick={() => selectTemplate(template)}
                                        className={
                                            'rounded-xl border p-3 text-right transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ' +
                                            (form.data.template_key ===
                                            template.key
                                                ? 'border-primary bg-primary/5'
                                                : 'hover:border-primary/40')
                                        }
                                    >
                                        <span
                                            className="mb-3 block h-2 rounded-full"
                                            style={{
                                                backgroundColor:
                                                    template.accentColor,
                                            }}
                                        />
                                        <span className="block text-sm font-bold">
                                            {template.title}
                                        </span>
                                        <span className="mt-1 block text-xs leading-5 text-muted-foreground">
                                            {template.description}
                                        </span>
                                    </button>
                                ))}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>محتوا و ظاهر</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={save}
                                    className="grid gap-4 sm:grid-cols-2"
                                >
                                    <label className="grid gap-1.5 text-sm sm:col-span-2">
                                        نام طرح
                                        <input
                                            required
                                            maxLength={120}
                                            value={form.data.title}
                                            onChange={(event) =>
                                                form.setData(
                                                    'title',
                                                    event.target.value,
                                                )
                                            }
                                            className="h-11 rounded-xl border bg-background px-3"
                                            placeholder="پوستر معرفی محصول جدید"
                                        />
                                        {form.errors.title && (
                                            <span className="text-xs text-destructive">
                                                {form.errors.title}
                                            </span>
                                        )}
                                    </label>
                                    <label className="grid gap-1.5 text-sm">
                                        نام برند
                                        <input
                                            maxLength={60}
                                            value={form.data.brand}
                                            onChange={(event) =>
                                                form.setData(
                                                    'brand',
                                                    event.target.value,
                                                )
                                            }
                                            className="h-11 rounded-xl border bg-background px-3"
                                        />
                                    </label>
                                    <label className="grid gap-1.5 text-sm">
                                        اندازه پوستر
                                        <select
                                            value={form.data.canvas_size}
                                            onChange={(event) =>
                                                form.setData(
                                                    'canvas_size',
                                                    event.target
                                                        .value as Design['canvas_size'],
                                                )
                                            }
                                            className="h-11 rounded-xl border bg-background px-3"
                                        >
                                            <option value="portrait">
                                                عمودی ۴:۵
                                            </option>
                                            <option value="square">
                                                مربع ۱:۱
                                            </option>
                                            <option value="story">
                                                استوری ۹:۱۶
                                            </option>
                                        </select>
                                    </label>
                                    <label className="grid gap-1.5 text-sm sm:col-span-2">
                                        عنوان اصلی
                                        <input
                                            required
                                            maxLength={100}
                                            value={form.data.headline}
                                            onChange={(event) =>
                                                form.setData(
                                                    'headline',
                                                    event.target.value,
                                                )
                                            }
                                            className="h-11 rounded-xl border bg-background px-3"
                                        />
                                        {form.errors.headline && (
                                            <span className="text-xs text-destructive">
                                                {form.errors.headline}
                                            </span>
                                        )}
                                    </label>
                                    <label className="grid gap-1.5 text-sm sm:col-span-2">
                                        توضیحات
                                        <textarea
                                            rows={4}
                                            maxLength={500}
                                            value={form.data.body}
                                            onChange={(event) =>
                                                form.setData(
                                                    'body',
                                                    event.target.value,
                                                )
                                            }
                                            className="rounded-xl border bg-background p-3 leading-7"
                                        />
                                    </label>
                                    <label className="grid gap-1.5 text-sm sm:col-span-2">
                                        متن دکمه یا فراخوان
                                        <input
                                            maxLength={60}
                                            value={form.data.call_to_action}
                                            onChange={(event) =>
                                                form.setData(
                                                    'call_to_action',
                                                    event.target.value,
                                                )
                                            }
                                            className="h-11 rounded-xl border bg-background px-3"
                                        />
                                    </label>
                                    <div className="grid grid-cols-3 gap-2 sm:col-span-2">
                                        {[
                                            ['foreground_color', 'متن'],
                                            ['background_color', 'زمینه'],
                                            ['accent_color', 'رنگ تأکیدی'],
                                        ].map(([key, label]) => (
                                            <label
                                                key={key}
                                                className="grid gap-2 rounded-xl border p-3 text-xs"
                                            >
                                                <span>{label}</span>
                                                <input
                                                    type="color"
                                                    value={
                                                        form.data[
                                                            key as keyof Design
                                                        ] as string
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            key as keyof Design,
                                                            event.target
                                                                .value as never,
                                                        )
                                                    }
                                                    className="h-9 w-full cursor-pointer rounded-lg border bg-background p-1"
                                                />
                                            </label>
                                        ))}
                                    </div>
                                    <div className="sm:col-span-2">
                                        <Button
                                            disabled={
                                                form.processing ||
                                                !form.data.title.trim() ||
                                                !form.data.headline.trim()
                                            }
                                            className="w-full sm:w-auto"
                                        >
                                            <Plus className="ml-2 size-4" />{' '}
                                            ذخیره طرح در فضای شخصی
                                        </Button>
                                    </div>
                                    {Object.values(form.errors).map((error) => (
                                        <p
                                            key={error}
                                            className="text-xs text-destructive sm:col-span-2"
                                        >
                                            {error}
                                        </p>
                                    ))}
                                </form>
                            </CardContent>
                        </Card>
                    </div>

                    <div className="space-y-4">
                        <Card className="overflow-hidden">
                            <CardHeader>
                                <CardTitle>پیش‌نمایش زنده</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="mx-auto w-full max-w-[420px] overflow-hidden rounded-xl border bg-muted p-2">
                                    <PosterPreview
                                        design={form.data}
                                        templateKey={form.data.template_key}
                                        svgRef={svgRef}
                                    />
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={downloadPng}
                                        disabled={pngBusy}
                                        className="flex-1"
                                    >
                                        <ImageDown className="ml-2 size-4" />
                                        {pngBusy
                                            ? 'در حال ساخت PNG…'
                                            : 'دریافت PNG'}
                                    </Button>
                                    {selected && (
                                        <a
                                            download
                                            href={
                                                '/club/posters/' +
                                                selected.id +
                                                '/download'
                                            }
                                            className="inline-flex h-10 flex-1 items-center justify-center gap-2 rounded-xl border px-3 text-sm font-semibold"
                                        >
                                            <Download className="size-4" />{' '}
                                            دریافت SVG ذخیره‌شده
                                        </a>
                                    )}
                                </div>
                                {pngError && (
                                    <p
                                        role="alert"
                                        className="text-xs text-destructive"
                                    >
                                        {pngError}
                                    </p>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>طرح‌های ذخیره‌شده</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {posters.length ? (
                                    posters.map((poster) => (
                                        <div
                                            key={poster.id}
                                            className="flex items-center justify-between gap-3 rounded-xl border p-3"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-bold">
                                                    {poster.title}
                                                </p>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {poster.templateTitle ||
                                                        'قالب قبلی'}{' '}
                                                    · {date(poster.createdAt)}
                                                </p>
                                            </div>
                                            <div className="flex shrink-0 items-center gap-1">
                                                <Link
                                                    href={
                                                        '/club/posters?selected=' +
                                                        poster.id
                                                    }
                                                    className="rounded-lg border px-2.5 py-2 text-xs font-semibold"
                                                >
                                                    باز کردن
                                                </Link>
                                                <a
                                                    download
                                                    href={
                                                        '/club/posters/' +
                                                        poster.id +
                                                        '/download'
                                                    }
                                                    aria-label={
                                                        'دریافت ' + poster.title
                                                    }
                                                    className="flex size-9 items-center justify-center rounded-lg border"
                                                >
                                                    <Download className="size-4" />
                                                </a>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        removePoster(poster)
                                                    }
                                                    aria-label={
                                                        'حذف ' + poster.title
                                                    }
                                                    className="flex size-9 items-center justify-center rounded-lg border text-destructive"
                                                >
                                                    <Trash2 className="size-4" />
                                                </button>
                                            </div>
                                        </div>
                                    ))
                                ) : (
                                    <p className="text-sm text-muted-foreground">
                                        هنوز طرحی ذخیره نشده است.
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
                <p className="text-xs leading-6 text-muted-foreground">
                    خروجی PNG در مرورگر از پیش‌نمایش برداری ساخته می‌شود؛ خروجی
                    SVG نیز از سرور تولید و به‌صورت خصوصی دانلود می‌شود. بارگذاری
                    تصویر اختصاصی هنوز در این نسخه فعال نشده است.
                </p>
            </main>
        </AppLayout>
    );
}
