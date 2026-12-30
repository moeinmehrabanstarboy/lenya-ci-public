import { Head, Link, router } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import {
    formatLocaleDate,
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';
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
    locale?: string;
};

const number = (value: number | null, locale: string) =>
    value === null
        ? translate(locale, 'growth.dashboard.metric.unavailable')
        : value.toLocaleString(locale === 'fa' ? 'fa-IR' : locale);
const changeLabel = (value: number | null, locale: string) =>
    value === null
        ? translate(locale, 'growth.dashboard.metric.noComparison')
        : translate(locale, 'growth.dashboard.metric.change', {
              value:
                  (value > 0 ? '+' : '') +
                  value.toLocaleString(locale === 'fa' ? 'fa-IR' : locale),
          });
const cards = [
    ['visitors', 'visitors'],
    ['leads', 'leads'],
    ['qualifiedLeads', 'qualified_leads'],
    ['demoRequests', 'demo_requests'],
    ['trialActivations', 'trial_activations'],
    ['paidConversions', 'paid_conversions'],
] as const;

export default function GrowthDashboard({
    filters,
    metrics,
    trend,
    industries,
    campaigns,
    comparison,
    locale: localePreference,
}: Props) {
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [industryId, setIndustryId] = useState(
        filters.industry_id?.toString() ?? '',
    );
    const [campaignId, setCampaignId] = useState(
        filters.campaign_id?.toString() ?? '',
    );
    const [filterError, setFilterError] = useState<string | null>(null);
    const [applying, setApplying] = useState(false);
    const maxTrend = Math.max(
        1,
        ...trend.map((point) => Math.max(point.visitors, point.leads)),
    );

    function applyFilters() {
        setFilterError(null);

        const fromTimestamp = Date.parse(from + 'T00:00:00.000Z');
        const toTimestamp = Date.parse(to + 'T00:00:00.000Z');

        if (
            !Number.isFinite(fromTimestamp) ||
            !Number.isFinite(toTimestamp) ||
            fromTimestamp > toTimestamp
        ) {
            setFilterError(
                translate(locale, 'growth.dashboard.filters.invalidRange'),
            );
            return;
        }

        if (toTimestamp - fromTimestamp >= 366 * 86400000) {
            setFilterError(
                translate(locale, 'growth.dashboard.filters.maximumRange'),
            );
            return;
        }

        setApplying(true);
        router.get(
            '/admin/growth',
            {
                from,
                to,
                industry_id: industryId || undefined,
                campaign_id: campaignId || undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                onError: () =>
                    setFilterError(
                        translate(
                            locale,
                            'growth.dashboard.filters.serverError',
                        ),
                    ),
                onFinish: () => setApplying(false),
            },
        );
    }

    return (
        <>
            <Head title={translate(locale, 'growth.dashboard.title')} />
            <div
                dir={direction}
                lang={locale}
                className="admin-growth-page space-y-8 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                                    title={<>{translate(locale, 'growth.dashboard.heading')}</>}
                                    description={<>{translate(
                                                    locale,
                                                    'growth.dashboard.description',
                                                )}</>}
                                    eyebrow={<>{translate(locale, 'growth.dashboard.eyebrow')}</>}
                                    dataTourTarget="admin-growth-overview"
                                >
                                    <div className="admin-growth-header relative overflow-hidden rounded-[2rem] p-7 sm:p-10">
                <div className="relative flex flex-col gap-5 md:flex-row md:items-end md:justify-between">
                                        
                                        <div className="flex flex-wrap items-center gap-3">
                                            <span className="admin-growth-status rounded-full border px-4 py-2 text-sm">
                                                {translate(
                                                    locale,
                                                    'growth.dashboard.liveStatus',
                                                )}
                                            </span>
                                            <Link
                                                href="/admin/growth/plans"
                                                className="admin-growth-action rounded-full border px-4 py-2 text-sm font-semibold transition"
                                            >
                                                {translate(
                                                    locale,
                                                    'growth.dashboard.plansLink',
                                                )}
                                            </Link>
                                        </div>
                                    </div>
                                    </div>
                                </PageContextHeader>

                <section
                    aria-label={translate(
                        locale,
                        'growth.dashboard.filters.title',
                    )}
                    className="grid min-w-0 gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-2 lg:grid-cols-5"
                >
                    <label className="grid min-w-0 gap-2 text-sm">
                        {translate(locale, 'growth.dashboard.filters.from')}
                        <Input
                            required
                            type="date"
                            value={from}
                            aria-invalid={Boolean(filterError)}
                            aria-describedby={
                                filterError ? 'growth-filter-error' : undefined
                            }
                            onChange={(event) => {
                                setFrom(event.target.value);
                                setFilterError(null);
                            }}
                            className="h-11 min-w-0 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <label className="grid min-w-0 gap-2 text-sm">
                        {translate(locale, 'growth.dashboard.filters.to')}
                        <Input
                            required
                            type="date"
                            value={to}
                            min={from || undefined}
                            aria-invalid={Boolean(filterError)}
                            aria-describedby={
                                filterError ? 'growth-filter-error' : undefined
                            }
                            onChange={(event) => {
                                setTo(event.target.value);
                                setFilterError(null);
                            }}
                            className="h-11 min-w-0 rounded-lg border bg-background px-3"
                        />
                    </label>
                    <label className="grid min-w-0 gap-2 text-sm">
                        {translate(locale, 'growth.dashboard.filters.industry')}
                        <select
                            value={industryId}
                            onChange={(event) => {
                                setIndustryId(event.target.value);
                                setFilterError(null);
                            }}
                            className="h-11 min-w-0 rounded-lg border bg-background px-3"
                        >
                            <option value="">
                                {translate(
                                    locale,
                                    'growth.dashboard.filters.allIndustries',
                                )}
                            </option>
                            {industries.map((industry) => (
                                <option key={industry.id} value={industry.id}>
                                    {industry.name_fa}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="grid min-w-0 gap-2 text-sm">
                        {translate(locale, 'growth.dashboard.filters.campaign')}
                        <select
                            value={campaignId}
                            onChange={(event) => {
                                setCampaignId(event.target.value);
                                setFilterError(null);
                            }}
                            className="h-11 min-w-0 rounded-lg border bg-background px-3"
                        >
                            <option value="">
                                {translate(
                                    locale,
                                    'growth.dashboard.filters.allCampaigns',
                                )}
                            </option>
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
                        disabled={applying}
                        aria-busy={applying}
                        className="min-h-11 self-end rounded-lg bg-primary px-4 py-2.5 text-sm font-bold text-primary-foreground disabled:cursor-wait disabled:opacity-60"
                    >
                        {translate(
                            locale,
                            applying
                                ? 'growth.dashboard.filters.applying'
                                : 'growth.dashboard.filters.apply',
                        )}
                    </button>
                    {filterError ? (
                        <p
                            id="growth-filter-error"
                            role="alert"
                            aria-live="assertive"
                            className="text-sm font-medium text-destructive sm:col-span-2 lg:col-span-5"
                        >
                            {filterError}
                        </p>
                    ) : null}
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
                                {translate(
                                    locale,
                                    'growth.dashboard.metric.' + label,
                                )}
                            </p>
                            <p className="mt-3 text-3xl font-black tabular-nums">
                                {number(metrics[key], locale)}
                            </p>
                            <p className="mt-2 text-xs text-muted-foreground">
                                {changeLabel(
                                    comparison.metrics[key]?.change_percent ??
                                        null,
                                    locale,
                                )}
                            </p>
                        </article>
                    ))}
                    <article className="rounded-2xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">
                            {translate(
                                locale,
                                'growth.dashboard.metric.conversionRate',
                            )}
                        </p>
                        <p className="mt-3 text-3xl font-black">
                            {metrics.conversion_rate === null
                                ? translate(
                                      locale,
                                      'growth.dashboard.metric.unavailable',
                                  )
                                : metrics.conversion_rate.toLocaleString(
                                      locale === 'fa' ? 'fa-IR' : locale,
                                  ) + '٪'}
                        </p>
                    </article>
                    <article className="rounded-2xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">
                            {translate(locale, 'growth.dashboard.metric.cac')}
                        </p>
                        <p className="mt-3 text-xl font-black text-muted-foreground">
                            {Object.keys(
                                metrics.customer_acquisition_cost_by_currency,
                            ).length === 0
                                ? translate(
                                      locale,
                                      'growth.dashboard.metric.unavailable',
                                  )
                                : Object.entries(
                                      metrics.customer_acquisition_cost_by_currency,
                                  )
                                      .map(
                                          ([currency, amount]) =>
                                              number(amount, locale) +
                                              ' ' +
                                              currency,
                                      )
                                      .join(' · ')}
                        </p>
                        <p className="mt-2 text-xs text-muted-foreground">
                            {translate(
                                locale,
                                'growth.dashboard.metric.cacNote',
                            )}
                        </p>
                        {Object.entries(comparison.cac_by_currency).length >
                            0 && (
                            <p className="mt-2 text-xs text-muted-foreground">
                                {Object.entries(comparison.cac_by_currency)
                                    .map(
                                        ([currency, value]) =>
                                            currency +
                                            ': ' +
                                            changeLabel(
                                                value.change_percent,
                                                locale,
                                            ),
                                    )
                                    .join(' · ')}
                            </p>
                        )}
                    </article>
                    <article className="rounded-2xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">
                            {translate(locale, 'growth.dashboard.metric.ltv')}
                        </p>
                        <p className="mt-3 text-xl font-black text-muted-foreground">
                            {number(metrics.lifetime_value, locale)}
                        </p>
                        <p className="mt-2 text-xs text-muted-foreground">
                            {translate(
                                locale,
                                'growth.dashboard.metric.ltvNote',
                            )}
                        </p>
                    </article>
                    <article className="rounded-2xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">
                            {translate(
                                locale,
                                'growth.dashboard.metric.retention',
                            )}
                        </p>
                        <p className="mt-3 text-xl font-black text-muted-foreground">
                            {number(metrics.retention_rate, locale)}
                        </p>
                        <p className="mt-2 text-xs text-muted-foreground">
                            {translate(
                                locale,
                                'growth.dashboard.metric.retentionNote',
                            )}
                        </p>
                    </article>
                    <article className="rounded-2xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">
                            {translate(locale, 'growth.dashboard.metric.churn')}
                        </p>
                        <p className="mt-3 text-xl font-black text-muted-foreground">
                            {number(metrics.churn_rate, locale)}
                        </p>
                        <p className="mt-2 text-xs text-muted-foreground">
                            {translate(
                                locale,
                                'growth.dashboard.metric.churnNote',
                            )}
                        </p>
                    </article>
                    <article className="rounded-2xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">
                            {translate(
                                locale,
                                'growth.dashboard.metric.revenue',
                            )}
                        </p>
                        <p className="mt-3 text-xl font-black">
                            {Object.keys(
                                metrics.revenue_attribution_by_currency,
                            ).length === 0
                                ? translate(
                                      locale,
                                      'growth.dashboard.metric.unavailable',
                                  )
                                : Object.entries(
                                      metrics.revenue_attribution_by_currency,
                                  )
                                      .map(
                                          ([currency, amount]) =>
                                              number(amount, locale) +
                                              ' ' +
                                              currency,
                                      )
                                      .join(' · ')}
                        </p>
                        <p className="mt-2 text-xs text-muted-foreground">
                            {translate(
                                locale,
                                'growth.dashboard.metric.currencyNote',
                            )}
                        </p>
                        {Object.entries(comparison.revenue_by_currency).length >
                            0 && (
                            <p className="mt-2 text-xs text-muted-foreground">
                                {Object.entries(comparison.revenue_by_currency)
                                    .map(
                                        ([currency, value]) =>
                                            currency +
                                            ': ' +
                                            changeLabel(
                                                value.change_percent,
                                                locale,
                                            ),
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
                            <h2
                                id="admin-growth-trend-title"
                                className="text-xl font-black"
                            >
                                {translate(
                                    locale,
                                    'growth.dashboard.trend.title',
                                )}
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'growth.dashboard.trend.description',
                                )}
                            </p>
                        </div>
                        <div className="flex gap-4 text-xs">
                            <span>
                                ●{' '}
                                {translate(
                                    locale,
                                    'growth.dashboard.trend.visitors',
                                )}
                            </span>
                            <span className="text-emerald-700 dark:text-emerald-300">
                                ●{' '}
                                {translate(
                                    locale,
                                    'growth.dashboard.trend.leads',
                                )}
                            </span>
                        </div>
                    </div>
                    <div
                        role="region"
                        aria-label={translate(
                            locale,
                            'growth.dashboard.trend.region',
                        )}
                        aria-labelledby="admin-growth-trend-title"
                        aria-describedby="admin-growth-trend-data"
                        tabIndex={0}
                        className="mt-8 flex h-48 items-end gap-1 overflow-x-auto border-b pb-2"
                    >
                        {trend.map((point) => (
                            <div
                                key={point.date}
                                aria-hidden="true"
                                title={
                                    formatLocaleDate(point.date, locale) +
                                    ' · ' +
                                    translate(
                                        locale,
                                        'growth.dashboard.trend.visitors',
                                    ) +
                                    ': ' +
                                    number(point.visitors, locale) +
                                    ' · ' +
                                    translate(
                                        locale,
                                        'growth.dashboard.trend.leads',
                                    ) +
                                    ': ' +
                                    number(point.leads, locale)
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
                        {translate(locale, 'growth.dashboard.trend.days', {
                            count: number(trend.length, locale),
                        })}
                    </p>
                    <div id="admin-growth-trend-data" className="sr-only">
                        <h3>
                            {translate(locale, 'growth.dashboard.trend.region')}
                        </h3>
                        <ul>
                            {trend.map((point) => (
                                <li key={point.date}>
                                    {translate(
                                        locale,
                                        'growth.dashboard.trend.daySummary',
                                        {
                                            date: formatLocaleDate(
                                                point.date,
                                                locale,
                                            ),
                                            visitors: number(
                                                point.visitors,
                                                locale,
                                            ),
                                            leads: number(point.leads, locale),
                                        },
                                    )}
                                </li>
                            ))}
                        </ul>
                    </div>
                </section>

                <section className="rounded-2xl border bg-card p-5 sm:p-7">
                    <h2
                        id="admin-growth-industries-title"
                        className="text-xl font-black"
                    >
                        {translate(locale, 'growth.dashboard.table.industries')}
                    </h2>
                    <div
                        role="region"
                        aria-labelledby="admin-growth-industries-title"
                        tabIndex={0}
                        className="mt-5 overflow-x-auto"
                    >
                        <table className="w-full min-w-[420px] text-start text-sm">
                            <caption className="sr-only">
                                {translate(
                                    locale,
                                    'growth.dashboard.table.industries',
                                )}
                            </caption>
                            <thead>
                                <tr className="border-b text-muted-foreground">
                                    <th scope="col" className="p-3">
                                        {translate(
                                            locale,
                                            'growth.dashboard.table.industry',
                                        )}
                                    </th>
                                    <th scope="col" className="p-3">
                                        {translate(
                                            locale,
                                            'growth.dashboard.table.leads',
                                        )}
                                    </th>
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
                                                {number(industry.leads, locale)}
                                            </td>
                                        </tr>
                                    ),
                                )}
                            </tbody>
                        </table>
                        {metrics.industry_performance.length === 0 && (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'growth.dashboard.table.emptyIndustries',
                                )}
                            </p>
                        )}
                    </div>
                </section>

                <section className="rounded-2xl border bg-card p-5 sm:p-7">
                    <h2
                        id="admin-growth-channels-title"
                        className="text-xl font-black"
                    >
                        {translate(locale, 'growth.dashboard.table.channels')}
                    </h2>
                    <div
                        role="region"
                        aria-labelledby="admin-growth-channels-title"
                        tabIndex={0}
                        className="mt-5 overflow-x-auto"
                    >
                        <table className="w-full min-w-[420px] text-start text-sm">
                            <caption className="sr-only">
                                {translate(
                                    locale,
                                    'growth.dashboard.table.channels',
                                )}
                            </caption>
                            <thead>
                                <tr className="border-b text-muted-foreground">
                                    <th scope="col" className="p-3">
                                        {translate(
                                            locale,
                                            'growth.dashboard.table.channel',
                                        )}
                                    </th>
                                    <th scope="col" className="p-3">
                                        {translate(
                                            locale,
                                            'growth.dashboard.table.leads',
                                        )}
                                    </th>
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
                                            {number(item.leads, locale)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {metrics.channel_performance.length === 0 && (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'growth.dashboard.table.emptyChannels',
                                )}
                                است.
                            </p>
                        )}
                    </div>
                </section>

                <section className="rounded-2xl border bg-card p-5 sm:p-7">
                    <h2
                        id="admin-growth-campaigns-title"
                        className="text-xl font-black"
                    >
                        {translate(locale, 'growth.dashboard.table.campaigns')}
                    </h2>
                    <div
                        role="region"
                        aria-labelledby="admin-growth-campaigns-title"
                        tabIndex={0}
                        className="mt-5 overflow-x-auto"
                    >
                        <table className="w-full min-w-[640px] text-start text-sm">
                            <caption className="sr-only">
                                {translate(
                                    locale,
                                    'growth.dashboard.table.campaigns',
                                )}
                            </caption>
                            <thead>
                                <tr className="border-b text-muted-foreground">
                                    <th scope="col" className="p-3">
                                        {translate(
                                            locale,
                                            'growth.dashboard.table.campaign',
                                        )}
                                    </th>
                                    <th scope="col" className="p-3">
                                        {translate(
                                            locale,
                                            'growth.dashboard.table.campaignChannel',
                                        )}
                                    </th>
                                    <th scope="col" className="p-3">
                                        {translate(
                                            locale,
                                            'growth.dashboard.table.views',
                                        )}
                                    </th>
                                    <th scope="col" className="p-3">
                                        {translate(
                                            locale,
                                            'growth.dashboard.table.leads',
                                        )}
                                    </th>
                                    <th scope="col" className="p-3">
                                        {translate(
                                            locale,
                                            'growth.dashboard.table.customers',
                                        )}
                                    </th>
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
                                                    locale,
                                                )}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {number(
                                                    campaign.leads_count,
                                                    locale,
                                                )}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {number(
                                                    campaign.paid_conversions_count,
                                                    locale,
                                                )}
                                            </td>
                                        </tr>
                                    ),
                                )}
                            </tbody>
                        </table>
                        {metrics.campaign_performance.length === 0 && (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                {translate(
                                    locale,
                                    'growth.dashboard.table.emptyCampaigns',
                                )}
                            </p>
                        )}
                    </div>
                </section>
            </div>
        </>
    );
}
