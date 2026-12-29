import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Variant = { key: string; name: string; allocation: number };
type Experiment = {
    id: number;
    name: string;
    slug: string;
    goal_event: string;
    status: string;
    traffic_allocation: number;
    assignments_count: number;
    variants: Variant[];
};
type Report = {
    experiment: string;
    goal_event: string;
    variants: {
        variant: string;
        assigned: number;
        conversions: number;
        conversion_rate: number | null;
        confidence_interval_95: { lower: number; upper: number } | null;
        sample_size_status: 'insufficient' | 'directional';
        minimum_sample_target: number;
    }[];
    note: string;
};
type Props = { experiments: { data: Experiment[]; total: number } };
const statusLabels: Record<string, string> = {
    draft: 'پیش‌نویس',
    running: 'در حال اجرا',
    paused: 'متوقف',
    completed: 'تکمیل‌شده',
};

export default function GrowthExperiments({ experiments }: Props) {
    const [report, setReport] = useState<Report | null>(null);
    const [reportError, setReportError] = useState('');
    const [baselineConversionRate, setBaselineConversionRate] = useState('5');
    const [minimumDetectableLift, setMinimumDetectableLift] = useState('20');

    const baseline = Number(baselineConversionRate) / 100;
    const relativeLift = Number(minimumDetectableLift) / 100;
    const expectedVariantRate = baseline * (1 + relativeLift);
    let sampleSizePerVariant: number | null = null;

    if (
        Number.isFinite(baseline) &&
        Number.isFinite(relativeLift) &&
        baseline > 0 &&
        baseline <= 0.8 &&
        relativeLift > 0 &&
        relativeLift <= 2 &&
        expectedVariantRate > baseline &&
        expectedVariantRate < 1
    ) {
        const pooledRate = (baseline + expectedVariantRate) / 2;
        const numerator =
            (1.96 * Math.sqrt(2 * pooledRate * (1 - pooledRate)) +
                0.841621 *
                    Math.sqrt(
                        baseline * (1 - baseline) +
                            expectedVariantRate * (1 - expectedVariantRate),
                    )) **
            2;
        sampleSizePerVariant = Math.ceil(
            numerator / (expectedVariantRate - baseline) ** 2,
        );
    }
    const form = useForm({
        name: '',
        goal_event: 'lead_submit',
        traffic_allocation: '10000',
        variants: [
            {
                key: 'a',
                name: 'نسخه A',
                allocation: 5000,
                content: { headline: '' },
            },
            {
                key: 'b',
                name: 'نسخه B',
                allocation: 5000,
                content: { headline: '' },
            },
        ],
    });

    function submit(event: React.FormEvent) {
        event.preventDefault();
        form.post('/admin/growth/experiments', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    async function showReport(id: number) {
        setReportError('');
        try {
            const response = await fetch(
                '/admin/growth/experiments/' + id + '/report',
                {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                },
            );
            if (!response.ok) throw new Error('گزارش دریافت نشد.');
            setReport((await response.json()) as Report);
        } catch {
            setReportError('گزارش آزمایش در دسترس نیست.');
        }
    }

    return (
        <>
            <Head title="آزمایش A/B | Lenya Growth" />
            <div
                dir="rtl"
                className="admin-growth-page admin-growth-page--experiments space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header
                    className="admin-growth-page-header flex flex-wrap items-end justify-between gap-4"
                    data-lenya-tour-target="admin-growth-experiments-overview"
                >
                    <div>
                        <p className="text-sm font-bold text-emerald-600">
                            LENYA GROWTH / EXPERIMENTS
                        </p>
                        <h1 className="mt-2 text-3xl font-black">
                            آزمایش و بهینه‌سازی A/B
                        </h1>
                        <p className="mt-2 text-sm text-muted-foreground">
                            تخصیص پایدار بازدیدکننده، ثبت تبدیل و مقایسه نسخه‌ها.
                        </p>
                    </div>
                    <Link
                        href="/admin/growth"
                        className="rounded-lg border px-4 py-2 text-sm"
                    >
                        بازگشت به داشبورد
                    </Link>
                </header>
                <section className="grid gap-4 rounded-2xl border bg-card p-5 md:grid-cols-[1.2fr_1fr_1fr]">
                    <div className="md:col-span-3">
                        <h2 className="font-black">برنامه‌ریز حجم نمونه A/B</h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            برآورد اولیه تعداد تخصیص لازم برای هر نسخه، پیش از
                            شروع آزمایش.
                        </p>
                    </div>
                    <label className="grid gap-1 text-sm">
                        نرخ تبدیل پایه (٪)
                        <input
                            type="number"
                            min="0.1"
                            max="80"
                            step="0.1"
                            value={baselineConversionRate}
                            onChange={(event) =>
                                setBaselineConversionRate(event.target.value)
                            }
                            className="h-11 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        حداقل بهبود نسبی قابل تشخیص (٪)
                        <input
                            type="number"
                            min="1"
                            max="200"
                            step="1"
                            value={minimumDetectableLift}
                            onChange={(event) =>
                                setMinimumDetectableLift(event.target.value)
                            }
                            className="h-11 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <div className="flex flex-col justify-center rounded-xl bg-muted/40 p-4">
                        <p className="text-xs text-muted-foreground">
                            نمونه هدف برای هر نسخه
                        </p>
                        <p className="mt-1 text-2xl font-black tabular-nums">
                            {sampleSizePerVariant === null
                                ? '—'
                                : sampleSizePerVariant.toLocaleString('fa-IR')}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {sampleSizePerVariant === null
                                ? 'ورودی‌ها را طوری تنظیم کنید که نرخ تبدیل مورد انتظار کمتر از ۱۰۰٪ باشد.'
                                : 'مجموع دو نسخه: ' +
                                  (sampleSizePerVariant * 2).toLocaleString(
                                      'fa-IR',
                                  ) +
                                  ' تخصیص'}
                        </p>
                    </div>
                    <p className="text-xs leading-6 text-muted-foreground md:col-span-3">
                        فرض‌ها: آزمون دوطرفه با خطای نوع اول ۵٪، توان ۸۰٪ و تخصیص
                        برابر؛ محاسبه با تقریب نرمال دو نسبت انجام می‌شود. برای
                        چند نسخه، آزمون‌های متعدد، خوشه‌بندی یا تحلیل ترتیبی باید
                        اصلاح آماری جداگانه اعمال شود. تا رسیدن به حجم نمونه از
                        پیش تعیین‌شده نتیجه را برنده قطعی تلقی نکنید و با مشاهده
                        مکرر داده‌ها زمان توقف را تغییر ندهید.
                    </p>
                </section>
                <form
                    onSubmit={submit}
                    data-lenya-tour-target="admin-growth-experiments-create"
                    className="grid gap-4 rounded-2xl border bg-card p-5 md:grid-cols-2"
                >
                    <div className="md:col-span-2">
                        <h2 className="font-black">ساخت آزمایش جدید</h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            آزمایش ابتدا پیش‌نویس است؛ برای شروع باید دو نسخه و
                            وزن معتبر داشته باشد.
                        </p>
                    </div>
                    <label className="grid gap-1 text-sm">
                        نام آزمایش
                        <input
                            required
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            className="h-11 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <label className="grid gap-1 text-sm">
                        رویداد هدف
                        <select
                            value={form.data.goal_event}
                            onChange={(e) =>
                                form.setData('goal_event', e.target.value)
                            }
                            className="h-11 rounded-lg border bg-background px-3"
                        >
                            <option value="lead_submit">ثبت سرنخ</option>
                            <option value="demo_request">درخواست دمو</option>
                            <option value="cta_click">کلیک CTA</option>
                            <option value="trial_activation">
                                فعال‌سازی آزمایشی
                            </option>
                            <option value="purchase">خرید</option>
                        </select>
                    </label>
                    <div className="grid gap-4 md:col-span-2 md:grid-cols-2">
                        {form.data.variants.map((variant, index) => (
                            <div
                                key={variant.key}
                                className="space-y-3 rounded-xl border p-4"
                            >
                                <h3 className="font-bold">
                                    نسخه {variant.key.toUpperCase()}
                                </h3>
                                <label className="grid gap-1 text-sm">
                                    نام نسخه
                                    <input
                                        value={variant.name}
                                        onChange={(e) =>
                                            form.setData(
                                                'variants',
                                                form.data.variants.map(
                                                    (item, i) =>
                                                        i === index
                                                            ? {
                                                                  ...item,
                                                                  name: e.target
                                                                      .value,
                                                              }
                                                            : item,
                                                ),
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    تیتر این نسخه
                                    <input
                                        value={String(
                                            variant.content.headline ?? '',
                                        )}
                                        onChange={(e) =>
                                            form.setData(
                                                'variants',
                                                form.data.variants.map(
                                                    (item, i) =>
                                                        i === index
                                                            ? {
                                                                  ...item,
                                                                  content: {
                                                                      headline:
                                                                          e
                                                                              .target
                                                                              .value,
                                                                  },
                                                              }
                                                            : item,
                                                ),
                                            )
                                        }
                                        className="h-11 rounded-lg border bg-background px-3"
                                    />
                                </label>
                                <p className="text-xs text-muted-foreground">
                                    سهم تخصیص: ۵۰٪
                                </p>
                            </div>
                        ))}
                    </div>
                    <div className="md:col-span-2">
                        <p className="text-xs text-muted-foreground">
                            تخصیص ترافیک آزمایش: ۱۰۰٪ · وزن نسخه‌ها: ۵۰٪ / ۵۰٪
                        </p>
                        <button
                            disabled={form.processing}
                            className="mt-3 rounded-lg bg-primary px-6 py-3 font-bold text-primary-foreground"
                        >
                            ساخت پیش‌نویس آزمایش
                        </button>
                    </div>
                    {Object.values(form.errors).length > 0 && (
                        <p className="text-sm text-rose-600 md:col-span-2">
                            {Object.values(form.errors).join(' · ')}
                        </p>
                    )}
                </form>
                <section
                    className="overflow-hidden rounded-2xl border bg-card"
                    data-lenya-tour-target="admin-growth-experiments-list"
                >
                    <div className="border-b p-4">
                        <h2 className="font-black">
                            آزمایش‌های ثبت‌شده (
                            {experiments.total.toLocaleString('fa-IR')})
                        </h2>
                    </div>
                    <div
                        role="region"
                        aria-label="جدول آزمایش‌ها؛ پیمایش افقی"
                        tabIndex={0}
                        className="overflow-x-auto"
                    >
                        <table className="w-full min-w-[800px] text-right text-sm">
                            <thead className="bg-muted/40 text-muted-foreground">
                                <tr>
                                    <th className="p-4">آزمایش</th>
                                    <th className="p-4">رویداد هدف</th>
                                    <th className="p-4">نسخه‌ها</th>
                                    <th className="p-4">تخصیص‌ها</th>
                                    <th className="p-4">وضعیت</th>
                                    <th className="p-4">گزارش</th>
                                </tr>
                            </thead>
                            <tbody>
                                {experiments.data.map((experiment) => (
                                    <tr
                                        key={experiment.id}
                                        className="border-t"
                                    >
                                        <td className="p-4 font-bold">
                                            {experiment.name}
                                            <p className="mt-1 text-xs font-normal text-muted-foreground">
                                                {experiment.slug}
                                            </p>
                                        </td>
                                        <td className="p-4">
                                            {experiment.goal_event}
                                        </td>
                                        <td className="p-4">
                                            {experiment.variants
                                                .map(
                                                    (v) =>
                                                        v.name +
                                                        ' (' +
                                                        (
                                                            v.allocation / 100
                                                        ).toLocaleString(
                                                            'fa-IR',
                                                        ) +
                                                        '٪)',
                                                )
                                                .join(' · ')}
                                        </td>
                                        <td className="p-4 tabular-nums">
                                            {experiment.assignments_count.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </td>
                                        <td className="p-4">
                                            <select
                                                aria-label={
                                                    'وضعیت آزمایش ' +
                                                    experiment.name
                                                }
                                                value={experiment.status}
                                                onChange={(e) =>
                                                    router.patch(
                                                        '/admin/growth/experiments/' +
                                                            experiment.id +
                                                            '/status',
                                                        {
                                                            status: e.target
                                                                .value,
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                                className="h-9 rounded-lg border bg-background px-2"
                                            >
                                                {Object.entries(
                                                    statusLabels,
                                                ).map(([key, label]) => (
                                                    <option
                                                        key={key}
                                                        value={key}
                                                    >
                                                        {label}
                                                    </option>
                                                ))}
                                            </select>
                                        </td>
                                        <td className="p-4">
                                            <button
                                                onClick={() =>
                                                    showReport(experiment.id)
                                                }
                                                className="rounded-lg border px-3 py-2 text-xs"
                                            >
                                                مشاهده
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {experiments.data.length === 0 && (
                            <p className="py-10 text-center text-sm text-muted-foreground">
                                هنوز آزمایشی ساخته نشده است.
                            </p>
                        )}
                    </div>
                </section>
                {reportError && (
                    <p role="alert" className="text-sm text-rose-600">
                        {reportError}
                    </p>
                )}
                {report && (
                    <section className="space-y-4 rounded-2xl border bg-card p-5">
                        <div>
                            <h2 className="text-xl font-black">
                                گزارش: {report.experiment}
                            </h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                رویداد هدف: {report.goal_event}
                            </p>
                        </div>
                        <div className="grid gap-3 md:grid-cols-2">
                            {report.variants.map((variant) => (
                                <article
                                    key={variant.variant}
                                    className="rounded-xl bg-muted/40 p-4"
                                >
                                    <h3 className="font-bold">
                                        {variant.variant}
                                    </h3>
                                    <p className="mt-3 text-sm">
                                        تخصیص:{' '}
                                        {variant.assigned.toLocaleString(
                                            'fa-IR',
                                        )}
                                    </p>
                                    <p className="mt-1 text-sm">
                                        تبدیل یکتا:{' '}
                                        {variant.conversions.toLocaleString(
                                            'fa-IR',
                                        )}
                                    </p>
                                    <p className="mt-2 text-2xl font-black">
                                        {variant.conversion_rate === null
                                            ? 'داده کافی نیست'
                                            : variant.conversion_rate.toLocaleString(
                                                  'fa-IR',
                                              ) + '٪'}
                                    </p>
                                    <p className="mt-2 text-xs text-muted-foreground">
                                        {variant.confidence_interval_95
                                            ? 'بازه اطمینان ۹۵٪: ' +
                                              variant.confidence_interval_95.lower.toLocaleString(
                                                  'fa-IR',
                                              ) +
                                              '٪ تا ' +
                                              variant.confidence_interval_95.upper.toLocaleString(
                                                  'fa-IR',
                                              ) +
                                              '٪'
                                            : 'بازه اطمینان قابل محاسبه نیست'}
                                    </p>
                                    <p className="mt-1 text-xs">
                                        {variant.sample_size_status ===
                                        'insufficient'
                                            ? 'نمونه فعلی کمتر از حد راهنمای اولیه است'
                                            : 'حجم نمونه اولیه برای بررسی جهت‌گیری حاصل شده است'}
                                    </p>
                                </article>
                            ))}
                        </div>
                        <p className="text-xs leading-6 text-muted-foreground">
                            {report.note}
                        </p>
                    </section>
                )}
            </div>
        </>
    );
}
