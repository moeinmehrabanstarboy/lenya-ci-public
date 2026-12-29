import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Input } from '@/components/ui/input';

type Campaign = {
    id: number;
    name: string;
    channel: string;
    status: string;
    page_views_count: number;
    leads_count: number;
    paid_conversions_count: number;
};
type Industry = { id: number; name_fa: string };
type Metrics = {
    visitors: number;
    leads: number;
    qualified_leads: number;
    demo_requests: number;
    trial_activations: number;
    paid_conversions: number;
    conversion_rate: number | null;
    customer_acquisition_cost: number | null;
    customer_acquisition_cost_by_currency: Record<string, number>;
    lifetime_value: number | null;
    retention_rate: number | null;
    churn_rate: number | null;
    revenue_attribution_minor: number | null;
    revenue_currency: string | null;
    revenue_attribution_by_currency: Record<string, number>;
    industry_performance: { id: number; industry: string; leads: number }[];
    campaign_performance: Campaign[];
    channel_performance: { channel: string; leads: number }[];
    data_window: { from: string; to: string };
};
type TrendPoint = { date: string; visitors: number; leads: number };
type ComparisonValue = {
    current: number | null;
    previous: number | null;
    change_percent: number | null;
};
type Props = {
    comparison: {
        period_from: string;
        period_to: string;
        metrics: Record<string, ComparisonValue>;
        revenue_by_currency: Record<string, ComparisonValue>;
        cac_by_currency: Record<string, ComparisonValue>;
    };
    filters: {
        from: string;
        to: string;
        industry_id: number | null;
        campaign_id: number | null;
    };
    metrics: Metrics;
    trend: TrendPoint[];
    industries: Industry[];
    campaigns: { id: number; name: string }[];
};

const number = (value: number | null) =>
    value === null ? 'داده کافی نیست' : value.toLocaleString('fa-IR');
const changeLabel = (value: number | null) =>
    value === null
        ? 'مبنای مقایسه ندارد'
        : (value > 0 ? '+' : '') +
          value.toLocaleString('fa-IR') +
          '٪ نسبت به دوره قبل';
const cards = [
    ['بازدیدکنندگان', 'visitors'],
    ['سرنخ‌ها', 'leads'],
    ['سرنخ واجد شرایط', 'qualified_leads'],
    ['درخواست دمو', 'demo_requests'],
    ['فعال‌سازی آزمایشی', 'trial_activations'],
    ['تبدیل به مشتری', 'paid_conversions'],
] as const;

export default function GrowthDashboard({
    filters,
    metrics,
    trend,
    industries,
    campaigns,
    comparison,
}: Props) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [industryId, setIndustryId] = useState(
        filters.industry_id?.toString() ?? '',
    );
    const [campaignId, setCampaignId] = useState(
        filters.campaign_id?.toString() ?? '',
    );
    const maxTrend = Math.max(
        1,
        ...trend.map((point) => Math.max(point.visitors, point.leads)),
    );

    function applyFilters() {
        router.get(
            '/admin/growth',
            {
                from,
                to,
                industry_id: industryId || undefined,
                campaign_id: campaignId || undefined,
            },
            { preserveState: true, preserveScroll: true },
        );
    }

    return (
        <>
            <Head title="داشبورد رشد لنیا" />
            <div
                dir="rtl"
                className="admin-growth-page space-y-8 p-4 sm:p-6 lg:p-8"
            >
                <header
                    className="admin-growth-header relative overflow-hidden rounded-[2rem] p-7 sm:p-10"
                    data-lenya-tour-target="admin-growth-overview"
                >
                    <div className="relative flex flex-col gap-5 md:flex-row md:items-end md:justify-between">
                        <div>
                            <p className="admin-growth-kicker text-sm font-bold tracking-widest">
                                LENYA GROWTH / CONTROL CENTER
                            </p>
                            <h1 className="admin-growth-title mt-4 text-3xl font-black sm:text-4xl">
                                مرکز فرمان رشد
                            </h1>
                            <p className="admin-growth-description mt-3 max-w-2xl leading-8">
                                عملکرد جذب، سرنخ‌ها و تبدیل مشتری را بر پایه
                                داده‌های ثبت‌شده در Growth دنبال کنید.
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-3">
                            <span className="admin-growth-status rounded-full border px-4 py-2 text-sm">
                                داده‌های واقعی سیستم
                            </span>
                            <Link
                                href="/admin/growth/plans"
                                className="admin-growth-action rounded-full border px-4 py-2 text-sm font-semibold transition"
                            >
                                مدیریت پلن‌ها و ظرفیت
                            </Link>
                        </div>
                    </div>
                </header>

                <section className="grid gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-2 lg:grid-cols-5">
                    <label className="grid gap-2 text-sm">
                        از تاریخ
                        <Input
                            type="date"
                            value={from}
                            onChange={(event) => setFrom(event.target.value)}
                            className="h-11 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <label className="grid gap-2 text-sm">
                        تا تاریخ
                        <Input
                            type="date"
                            value={to}
                            onChange={(event) => setTo(event.target.value)}
                            className="h-11 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <label className="grid gap-2 text-sm">
                        صنعت
                        <select
                            value={industryId}
                            onChange={(event) =>
                                setIndustryId(event.target.value)
                            }
                            className="h-11 rounded-lg border bg-background px-3"
                        >
                            <option value="">همه صنایع</option>
                            {industries.map((industry) => (
                                <option key={industry.id} value={industry.id}>
                                    {industry.name_fa}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="grid gap-2 text-sm">
                        کمپین
                        <select
                            value={campaignId}
                            onChange={(event) =>
                                setCampaignId(event.target.value)
                            }
                            className="h-11 rounded-lg border bg-background px-3"
                        >
                            <option value="">همه کمپین‌ها</option>
                            {campaigns.map((campaign) => (
                                <option key={campaign.id} value={campaign.id}>
                                    {campaign.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <button
                        type="button"
                        onClick={applyFilters}
                        className="self-end rounded-lg bg-primary px-4 py-2.5 text-sm font-bold text-primary-foreground"
                    >
                        اعمال فیلتر
                    </button>
                </section>

                <section
                    className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                    data-lenya-tour-target="admin-growth-kpis"
                >
                    {cards.map(([label, key]) => (
                        <article
                            key={key}
                            className="rounded-2xl border bg-card p-5 transition hover:-translate-y-1 hover:shadow-lg"
                        >
                            <p className="text-sm text-muted-foreground">
                                {label}
                            </p>
                            <p className="mt-3 text-3xl font-black tabular-nums">
                                {number(metrics[key])}
                            </p>
                            <p className="mt-2 text-xs text-muted-foreground">
                                {changeLabel(
                                    comparison.metrics[key]?.change_percent ??
                                        null,
                                )}
                            </p>
                        </article>
                    ))}
                    <article className="rounded-2xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">
                            نرخ تبدیل بازدید به سرنخ
                        </p>
                        <p className="mt-3 text-3xl font-black">
                            {metrics.conversion_rate === null
                                ? 'داده کافی نیست'
                                : metrics.conversion_rate.toLocaleString(
                                      'fa-IR',
                                  ) + '٪'}
                        </p>
                    </article>
                    <article className="rounded-2xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">
                            هزینه جذب مشتری (CAC)
                        </p>
                        <p className="mt-3 text-xl font-black text-muted-foreground">
                            {Object.keys(
                                metrics.customer_acquisition_cost_by_currency,
                            ).length === 0
                                ? 'داده کافی نیست'
                                : Object.entries(
                                      metrics.customer_acquisition_cost_by_currency,
                                  )
                                      .map(
                                          ([currency, amount]) =>
                                              number(amount) + ' ' + currency,
                                      )
                                      .join(' · ')}
                        </p>
                        <p className="mt-2 text-xs text-muted-foreground">
                            بر پایه هزینه خالص ثبت‌شده پس از برگشت و مشتریان
                            پرداخت‌کننده یکتا، به تفکیک ارز.
                        </p>
                        {Object.entries(comparison.cac_by_currency).length >
                            0 && (
                            <p className="mt-2 text-xs text-muted-foreground">
                                {Object.entries(comparison.cac_by_currency)
                                    .map(
                                        ([currency, value]) =>
                                            currency +
                                            ': ' +
                                            changeLabel(value.change_percent),
                                    )
                                    .join(' · ')}
                            </p>
                        )}
                    </article>
                    <article className="rounded-2xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">
                            ارزش طول عمر مشتری (LTV)
                        </p>
                        <p className="mt-3 text-xl font-black text-muted-foreground">
                            {number(metrics.lifetime_value)}
                        </p>
                        <p className="mt-2 text-xs text-muted-foreground">
                            به داده درآمد و حاشیه سود در طول عمر مشتری نیاز
                            دارد.
                        </p>
                    </article>
                    <article className="rounded-2xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">
                            ماندگاری مشتری
                        </p>
                        <p className="mt-3 text-xl font-black text-muted-foreground">
                            {number(metrics.retention_rate)}
                        </p>
                        <p className="mt-2 text-xs text-muted-foreground">
                            تا زمان شکل‌گیری داده‌های cohort قابل محاسبه نیست.
                        </p>
                    </article>
                    <article className="rounded-2xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">
                            نرخ ریزش
                        </p>
                        <p className="mt-3 text-xl font-black text-muted-foreground">
                            {number(metrics.churn_rate)}
                        </p>
                        <p className="mt-2 text-xs text-muted-foreground">
                            به وضعیت اشتراک و مشتری در ابتدا و انتهای دوره نیاز
                            دارد.
                        </p>
                    </article>
                    <article className="rounded-2xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">
                            درآمد منتسب به بازاریابی
                        </p>
                        <p className="mt-3 text-xl font-black">
                            {Object.keys(
                                metrics.revenue_attribution_by_currency,
                            ).length === 0
                                ? 'داده کافی نیست'
                                : Object.entries(
                                      metrics.revenue_attribution_by_currency,
                                  )
                                      .map(
                                          ([currency, amount]) =>
                                              number(amount) + ' ' + currency,
                                      )
                                      .join(' · ')}
                        </p>
                        <p className="mt-2 text-xs text-muted-foreground">
                            درآمدها به تفکیک ارز گزارش می‌شوند و با هم جمع
                            نمی‌شوند.
                        </p>
                        {Object.entries(comparison.revenue_by_currency).length >
                            0 && (
                            <p className="mt-2 text-xs text-muted-foreground">
                                {Object.entries(comparison.revenue_by_currency)
                                    .map(
                                        ([currency, value]) =>
                                            currency +
                                            ': ' +
                                            changeLabel(value.change_percent),
                                    )
                                    .join(' · ')}
                            </p>
                        )}
                    </article>
                </section>

                <section
                    className="rounded-2xl border bg-card p-5 sm:p-7"
                    data-lenya-tour-target="admin-growth-trends"
                >
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 className="text-xl font-black">روند روزانه</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                مقایسه بازدیدکنندگان یکتا و سرنخ‌های ثبت‌شده
                            </p>
                        </div>
                        <div className="flex gap-4 text-xs">
                            <span>● بازدید</span>
                            <span className="text-emerald-700 dark:text-emerald-300">● سرنخ</span>
                        </div>
                    </div>
                    <div
                        role="region"
                        aria-label="نمودار روند بازدید و سرنخ؛ پیمایش افقی"
                        tabIndex={0}
                        className="mt-8 flex h-48 items-end gap-1 overflow-x-auto border-b pb-2"
                    >
                        {trend.map((point) => (
                            <div
                                key={point.date}
                                title={
                                    point.date +
                                    ' · بازدید: ' +
                                    point.visitors +
                                    ' · سرنخ: ' +
                                    point.leads
                                }
                                className="flex h-full min-w-3 flex-1 items-end gap-0.5"
                            >
                                <div
                                    className="w-1/2 rounded-t bg-slate-400/70"
                                    style={{
                                        height:
                                            Math.max(
                                                2,
                                                (point.visitors / maxTrend) *
                                                    100,
                                            ) + '%',
                                    }}
                                />
                                <div
                                    className="w-1/2 rounded-t bg-emerald-500"
                                    style={{
                                        height:
                                            Math.max(
                                                2,
                                                (point.leads / maxTrend) * 100,
                                            ) + '%',
                                    }}
                                />
                            </div>
                        ))}
                    </div>
                    <p className="mt-3 text-xs text-muted-foreground">
                        {trend.length.toLocaleString('fa-IR')} روز در بازه
                        انتخاب‌شده
                    </p>
                </section>

                <section className="rounded-2xl border bg-card p-5 sm:p-7">
                    <h2 className="text-xl font-black">عملکرد صنایع</h2>
                    <div
                        role="region"
                        aria-label="جدول عملکرد صنایع؛ پیمایش افقی"
                        tabIndex={0}
                        className="mt-5 overflow-x-auto"
                    >
                        <table className="w-full min-w-[420px] text-right text-sm">
                            <thead>
                                <tr className="border-b text-muted-foreground">
                                    <th className="p-3">صنعت</th>
                                    <th className="p-3">سرنخ‌های ثبت‌شده</th>
                                </tr>
                            </thead>
                            <tbody>
                                {metrics.industry_performance.map(
                                    (industry) => (
                                        <tr
                                            key={industry.id}
                                            className="border-b last:border-0"
                                        >
                                            <td className="p-3 font-semibold">
                                                {industry.industry}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {number(industry.leads)}
                                            </td>
                                        </tr>
                                    ),
                                )}
                            </tbody>
                        </table>
                        {metrics.industry_performance.length === 0 && (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                هنوز داده‌ای برای نمایش صنایع ثبت نشده است.
                            </p>
                        )}
                    </div>
                </section>

                <section className="rounded-2xl border bg-card p-5 sm:p-7">
                    <h2 className="text-xl font-black">
                        جذب سرنخ بر اساس کانال
                    </h2>
                    <div
                        role="region"
                        aria-label="جدول جذب سرنخ بر اساس کانال؛ پیمایش افقی"
                        tabIndex={0}
                        className="mt-5 overflow-x-auto"
                    >
                        <table className="w-full min-w-[420px] text-right text-sm">
                            <thead>
                                <tr className="border-b text-muted-foreground">
                                    <th className="p-3">کانال کمپین</th>
                                    <th className="p-3">سرنخ ثبت‌شده</th>
                                </tr>
                            </thead>
                            <tbody>
                                {metrics.channel_performance.map((item) => (
                                    <tr
                                        key={item.channel}
                                        className="border-b last:border-0"
                                    >
                                        <td className="p-3 font-semibold">
                                            {item.channel}
                                        </td>
                                        <td className="p-3 tabular-nums">
                                            {number(item.leads)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {metrics.channel_performance.length === 0 && (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                برای این بازه سرنخی با انتساب کمپین ثبت نشده
                                است.
                            </p>
                        )}
                    </div>
                </section>

                <section className="rounded-2xl border bg-card p-5 sm:p-7">
                    <h2 className="text-xl font-black">عملکرد کمپین‌ها</h2>
                    <div
                        role="region"
                        aria-label="جدول عملکرد کمپین‌ها؛ پیمایش افقی"
                        tabIndex={0}
                        className="mt-5 overflow-x-auto"
                    >
                        <table className="w-full min-w-[640px] text-right text-sm">
                            <thead>
                                <tr className="border-b text-muted-foreground">
                                    <th className="p-3">کمپین</th>
                                    <th className="p-3">کانال</th>
                                    <th className="p-3">بازدید</th>
                                    <th className="p-3">سرنخ</th>
                                    <th className="p-3">مشتری پرداخت‌کننده</th>
                                </tr>
                            </thead>
                            <tbody>
                                {metrics.campaign_performance.map(
                                    (campaign) => (
                                        <tr
                                            key={campaign.id}
                                            className="border-b last:border-0"
                                        >
                                            <td className="p-3 font-semibold">
                                                {campaign.name}
                                            </td>
                                            <td className="p-3">
                                                {campaign.channel}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {number(
                                                    campaign.page_views_count,
                                                )}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {number(campaign.leads_count)}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {number(
                                                    campaign.paid_conversions_count,
                                                )}
                                            </td>
                                        </tr>
                                    ),
                                )}
                            </tbody>
                        </table>
                        {metrics.campaign_performance.length === 0 && (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                هنوز داده‌ای برای نمایش کمپین‌ها ثبت نشده است.
                            </p>
                        )}
                    </div>
                </section>
            </div>
        </>
    );
}
