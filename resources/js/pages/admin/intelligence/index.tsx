import { Head, Link, usePage } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import {
    formatLocaleDate,
    formatLocaleDateTime,
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';
import {
    Activity,
    ArrowDownLeft,
    Download,
    BrainCircuit,
    Building2,
    ChartNoAxesCombined,
    CircleAlert,
    CircleCheck,
    Clock3,
    Database,
    Flame,
    LockKeyhole,
    Search,
    ShieldCheck,
    Sparkles,
    Users,
    Workflow,
    Layers3,
    MessageSquareText,
    Star,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { Input } from '@/components/ui/input';

import '../../../../css/lenya-intelligence.css';

type Section =
    | 'overview'
    | 'customers'
    | 'behavior'
    | 'needs'
    | 'products'
    | 'growth'
    | 'flame'
    | 'health'
    | 'opportunities'
    | 'personalization'
    | 'feedback'
    | 'trends'
    | 'experiments'
    | 'privacy'
    | 'reports';

type NavigationItem = { key: Section; label: string };
type TrendPoint = { date: string; count: number };
type PlanBreakdownMetric = { plan_code: string; tenants: number };
type WorkspaceProfileBreakdownMetric = {
    profile_id: string;
    workspaces: number;
    consenting_members: number;
};
type CohortTrendPoint = {
    date: string;
    new_users: number;
    active_users: number;
};
type ModuleMetric = { module: string; views: number; users: number };
type FeatureUsageMetric = { feature_key: string; uses: number; users: number };
type EventMetric = { event_name: string; total: number };
type StatusMetric = { status: string; total: number };
type SubscriptionEventMetric = { event_type: string; total: number };
type FunnelMetric = {
    event_name: string;
    event_count: number;
    unique_visitors: number;
};
type ConversionTypeMetric = { conversion_type: string; total: number };
type LeadPipelineMetric = { stage: string; status: string; total: number };
type ToolUsageMetric = { tool_key: string; total: number };
type HealthCustomer = {
    name: string;
    email_hint: string | null;
    score: number;
    status: 'healthy' | 'watch' | 'at_risk';
    last_active_at: string | null;
    tracked_events_30d: number;
    feature_uses_30d: number;
    active_subscriptions: number;
    active_workspaces: number;
};
type OpportunityMetric = {
    workspace_id: number;
    workspace_name: string;
    profile_name: string;
    eligible_members: number;
    unused_licensed_modules: string[];
    unused_module_count: number;
};
type FeedbackCategoryMetric = {
    category: string;
    total: number;
    average_rating: number;
};
type FeedbackModuleMetric = {
    module: string;
    total: number;
    average_rating: number;
};
type FeedbackItem = {
    rating: number;
    category: string;
    module: string | null;
    feature_key: string | null;
    submitted_at: string;
};
type ReportedNeedMetric = {
    module: string | null;
    feature_key: string | null;
    reports: number;
    users: number;
};
type ExperimentVariantMetric = {
    key: string;
    name: string;
    allocation_basis_points: number;
    assigned: number;
    conversions: number;
    conversion_rate: number | null;
    confidence_interval_95: { lower: number; upper: number } | null;
    sample_size_status: string;
    minimum_sample_target: number;
};
type ExperimentMetric = {
    id: number;
    name: string;
    goal_event: string;
    status: string;
    traffic_allocation: number;
    created_at: string;
    variants: ExperimentVariantMetric[];
    assigned_total: number;
    conversion_total: number;
};
type ActivityItem = {
    event_name: string;
    module: string | null;
    occurred_at: string;
};
type Customer = {
    id: number;
    name: string;
    email_hint: string | null;
    created_at: string;
    last_active_at: string | null;
    event_count: number;
    tenant_count: number;
    workspace_count: number;
};
type IntelligenceData = {
    status: string;
    message?: string;
    measurement_note?: string;
    summary?: {
        users?: number;
        tenants?: number;
        workspaces?: number;
        subscriptions?: number;
        tracked_events?: number;
        active_users?: number;
        active_workspaces?: number;
        events?: number;
        tracked_users?: number;
        plans?: number;
        pricing_views?: number;
        pricing_visitors?: number;
        payments?: number;
        subscription_events?: number;
        leads?: number;
        conversions?: number;
        requests?: number;
        request_users?: number;
        actions?: number;
        action_users?: number;
        average_response_ms?: number;
        latency_sample_size?: number;
        measured_users?: number;
        healthy?: number;
        watch?: number;
        at_risk?: number;
        observed_modules?: number;
        repeated_feature_signals?: number;
        total_feedback?: number;
        unique_users?: number;
        average_rating?: number;
        eligible_workspaces?: number;
        workspaces_with_unused_licensed_modules?: number;
        unused_module_slots?: number;
        experiments?: number;
        running?: number;
        assignments?: number;
    };
    trend?: TrendPoint[];
    modules?: ModuleMetric[];
    feature_usage?: FeatureUsageMetric[];
    event_breakdown?: EventMetric[];
    recent_activity?: ActivityItem[];
    cohort_trend?: CohortTrendPoint[];
    plan_breakdown?: PlanBreakdownMetric[];
    workspace_profile_breakdown?: WorkspaceProfileBreakdownMetric[];
    cohort_counts?: {
        all: number;
        new: number;
        active: number;
        consented: number;
    };
    selected_cohort?: 'all' | 'new' | 'active' | 'consented';
    filtered_users?: number;
    customers?: Customer[];
    subscription_statuses?: StatusMetric[];
    payment_statuses?: StatusMetric[];
    subscription_events?: SubscriptionEventMetric[];
    public_funnel?: FunnelMetric[];
    conversion_types?: ConversionTypeMetric[];
    lead_pipeline?: LeadPipelineMetric[];
    request_statuses?: StatusMetric[];
    action_statuses?: StatusMetric[];
    tool_usage?: ToolUsageMetric[];
    experiments?: ExperimentMetric[];
    health_customers?: HealthCustomer[];
    observed_modules?: ModuleMetric[];
    repeated_features?: FeatureUsageMetric[];
    opportunities?: OpportunityMetric[];
    module_interests?: ModuleMetric[];
    feature_interests?: FeatureUsageMetric[];
    categories?: FeedbackCategoryMetric[];
    feedback_modules?: FeedbackModuleMetric[];
    recent_feedback?: FeedbackItem[];
    reported_needs?: ReportedNeedMetric[];
    activity_status?: string;
    retention_days?: number;
    stored_fields?: string[];
    excluded_fields?: string[];
};
type Props = {
    section: Section;
    sectionLabel: string;
    filters: {
        from: string;
        to: string;
        search: string;
        cohort: 'all' | 'new' | 'active' | 'consented';
    };
    data: IntelligenceData;
    navigation: NavigationItem[];
    generatedAt: string;
};

const labels: Record<string, string> = {
    dashboard: 'داشبورد',
    subscriptions: 'اشتراک‌ها',
    growth: 'رشد',
    'personal-finance': 'مالی شخصی',
    workspace: 'فضای کاری',
    projects: 'پروژه‌ها',
    store: 'فروشگاه',
    operations: 'عملیات',
    manufacturing: 'تولید',
    restaurant: 'رستوران',
    hospitality: 'مهمان‌داری',
    gaming: 'گیمینگ',
    payroll: 'حقوق و دستمزد',
    reports: 'گزارش‌ها',
    settings: 'تنظیمات',
    members: 'اعضا',
    integrations: 'یکپارچه‌سازی‌ها',
};

const eventLabels: Record<string, string> = {
    page_view: 'بازدید صفحه',
    cta_click: 'کلیک فراخوان',
    lead_submit: 'ارسال درخواست',
    demo_request: 'درخواست دمو',
    trial_activation: 'فعال‌سازی آزمایشی',
    purchase: 'خرید',
    'module.viewed': 'مشاهده ماژول',
    'feature.used': 'استفاده از قابلیت',
    'workflow.started': 'شروع گردش‌کار',
    'workflow.completed': 'تکمیل گردش‌کار',
    'workflow.failed': 'شکست گردش‌کار',
    'plan.comparison.viewed': 'مشاهده مقایسه پلن‌ها',
    'checkout.started': 'شروع خرید اشتراک',
    'subscription.activated': 'فعال‌سازی اشتراک',
    'subscription.upgraded': 'ارتقای اشتراک',
    'subscription.cancelled': 'لغو اشتراک',
    'flame.action.completed': 'تکمیل عملیات شعله',
    'search.no_results': 'جست‌وجوی بدون نتیجه',
    'support.requested': 'درخواست پشتیبانی',
};

const formatNumber = (value: number | undefined, locale: string = 'fa') =>
    new Intl.NumberFormat(locale === 'fa' ? 'fa-IR' : locale).format(
        value ?? 0,
    );
const formatDate = (value: string | null | undefined, locale: string = 'fa') =>
    value ? formatLocaleDate(value, locale) : '—';
const formatDateTime = (value: string, locale: string = 'fa') =>
    formatLocaleDateTime(value, locale) || '—';

function localizedCenterValue(
    locale: string,
    scope: 'section' | 'module' | 'event' | 'subscription',
    value: string,
    fallback?: string,
): string {
    const key = 'adminIntelligence.index.' + scope + '.' + value;
    const translated = translate(locale, key);
    if (translated !== key) return translated;

    if (scope !== 'section') {
        const catalogKey = 'adminIntelligence.customer.' + scope + '.' + value;
        const catalogValue = translate(locale, catalogKey);
        if (catalogValue !== catalogKey) return catalogValue;
    }

    const legacy =
        scope === 'module'
            ? labels[value]
            : scope === 'event'
              ? eventLabels[value]
              : undefined;

    return fallback ?? legacy ?? value;
}

function localizedPlanLabel(locale: string, planCode: string): string {
    const key = 'adminIntelligence.index.customers.plan' + '.' + planCode;
    const translated = translate(locale, key);

    return translated === key ? planCode : translated;
}

function localizedWorkspaceProfileLabel(
    locale: string,
    profileId: string,
): string {
    const key = 'adminIntelligence.customer.profile.' + profileId;
    const translated = translate(locale, key);

    return translated === key ? profileId : translated;
}

function Metric({
    title,
    value,
    note,
    icon,
    tone,
    locale = 'fa',
}: {
    title: string;
    value: number | undefined;
    note: string;
    icon: ReactNode;
    tone: string;
    locale?: string;
}) {
    return (
        <article className={'intelligence-metric intelligence-metric--' + tone}>
            <span className="intelligence-metric-icon">{icon}</span>
            <div className="min-w-0">
                <p className="intelligence-muted">{title}</p>
                <p className="intelligence-metric-value">
                    {formatNumber(value, locale)}
                </p>
                <p className="intelligence-metric-note">{note}</p>
            </div>
        </article>
    );
}

function TrendChart({
    points,
    locale = 'fa',
}: {
    points: TrendPoint[];
    locale?: string;
}) {
    const max = Math.max(0, ...points.map((point) => point.count));
    if (max === 0) {
        return (
            <div className="intelligence-empty-inline">
                {translate(locale, 'adminIntelligence.index.overview.noEvents')}
            </div>
        );
    }

    return (
        <div
            className="intelligence-trend-chart"
            role="img"
            aria-label={translate(
                locale,
                'adminIntelligence.index.overview.trendAria',
            )}
        >
            {points.map((point) => (
                <div
                    key={point.date}
                    className="intelligence-trend-column"
                    title={
                        formatDate(point.date, locale) +
                        ' · ' +
                        formatNumber(point.count, locale)
                    }
                >
                    <span
                        className="intelligence-trend-bar"
                        style={{
                            height:
                                Math.max(3, (point.count / max) * 100) + '%',
                        }}
                    />
                </div>
            ))}
        </div>
    );
}

function CohortTrendChart({
    points,
    locale = 'fa',
}: {
    points: CohortTrendPoint[];
    locale?: string;
}) {
    const max = Math.max(
        0,
        ...points.flatMap((point) => [point.new_users, point.active_users]),
    );

    if (max === 0) {
        return (
            <div className="intelligence-empty-inline">
                {translate(locale, 'adminIntelligence.index.overview.noEvents')}
            </div>
        );
    }

    return (
        <div
            className="intelligence-cohort-trend"
            role="img"
            aria-label={translate(
                locale,
                'adminIntelligence.index.customers.cohortTrendTitle',
            )}
        >
            {points.map((point) => {
                const dayLabel = formatDate(point.date, locale);
                const newUsers = formatNumber(point.new_users, locale);
                const activeUsers = formatNumber(point.active_users, locale);

                return (
                    <div
                        key={point.date}
                        className="intelligence-cohort-trend-day"
                        title={
                            dayLabel +
                            ' · ' +
                            translate(
                                locale,
                                'adminIntelligence.index.customers.cohortCounts.new',
                            ) +
                            ': ' +
                            newUsers +
                            ' · ' +
                            translate(
                                locale,
                                'adminIntelligence.index.customers.cohortCounts.active',
                            ) +
                            ': ' +
                            activeUsers
                        }
                    >
                        <span
                            className="intelligence-cohort-trend-bar intelligence-cohort-trend-bar--new"
                            style={{
                                height:
                                    point.new_users > 0
                                        ? Math.max(
                                              2,
                                              (point.new_users / max) * 100,
                                          ) + '%'
                                        : '0%',
                            }}
                        />
                        <span
                            className="intelligence-cohort-trend-bar intelligence-cohort-trend-bar--active"
                            style={{
                                height:
                                    point.active_users > 0
                                        ? Math.max(
                                              2,
                                              (point.active_users / max) * 100,
                                          ) + '%'
                                        : '0%',
                            }}
                        />
                    </div>
                );
            })}
        </div>
    );
}

function PlanBreakdownPanel({
    items,
    locale = 'fa',
}: {
    items: PlanBreakdownMetric[];
    locale?: string;
}) {
    const max = Math.max(1, ...items.map((item) => item.tenants));

    return (
        <article className="intelligence-panel">
            <div className="intelligence-panel-heading">
                <div>
                    <span className="intelligence-kicker">
                        SUBSCRIPTION MIX
                    </span>
                    <h3>
                        {translate(
                            locale,
                            'adminIntelligence.index.customers.planBreakdownTitle',
                        )}
                    </h3>
                </div>
            </div>
            {items.length === 0 ? (
                <div className="intelligence-empty-inline">
                    {translate(
                        locale,
                        'adminIntelligence.index.customers.noPlanData',
                    )}
                </div>
            ) : (
                <div className="intelligence-breakdown-list">
                    {items.map((item) => (
                        <div
                            className="intelligence-breakdown-item"
                            key={item.plan_code}
                        >
                            <div className="intelligence-breakdown-item-heading">
                                <strong>
                                    {localizedPlanLabel(locale, item.plan_code)}
                                </strong>
                                <span>
                                    {formatNumber(item.tenants, locale)}{' '}
                                    {translate(
                                        locale,
                                        'adminIntelligence.index.customers.planCountLabel',
                                    )}
                                </span>
                            </div>
                            <div
                                className="intelligence-breakdown-track"
                                aria-hidden="true"
                            >
                                <span
                                    className="intelligence-breakdown-fill"
                                    style={{
                                        width: (item.tenants / max) * 100 + '%',
                                    }}
                                />
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </article>
    );
}

function WorkspaceProfileBreakdownPanel({
    items,
    locale = 'fa',
}: {
    items: WorkspaceProfileBreakdownMetric[];
    locale?: string;
}) {
    const max = Math.max(1, ...items.map((item) => item.workspaces));

    return (
        <article className="intelligence-panel">
            <div className="intelligence-panel-heading">
                <div>
                    <span className="intelligence-kicker">
                        WORKSPACE PROFILE
                    </span>
                    <h3>
                        {translate(
                            locale,
                            'adminIntelligence.index.customers.workspaceProfileBreakdownTitle',
                        )}
                    </h3>
                </div>
            </div>
            {items.length === 0 ? (
                <div className="intelligence-empty-inline">
                    {translate(
                        locale,
                        'adminIntelligence.index.customers.noWorkspaceProfileData',
                    )}
                </div>
            ) : (
                <div className="intelligence-breakdown-list">
                    {items.map((item) => (
                        <div
                            className="intelligence-breakdown-item"
                            key={item.profile_id}
                        >
                            <div className="intelligence-breakdown-item-heading">
                                <strong>
                                    {localizedWorkspaceProfileLabel(
                                        locale,
                                        item.profile_id,
                                    )}
                                </strong>
                                <span>
                                    {formatNumber(item.workspaces, locale)}{' '}
                                    {translate(
                                        locale,
                                        'adminIntelligence.index.customers.workspaceCountLabel',
                                    )}
                                    {' · '}
                                    {formatNumber(
                                        item.consenting_members,
                                        locale,
                                    )}{' '}
                                    {translate(
                                        locale,
                                        'adminIntelligence.index.customers.consentingMemberLabel',
                                    )}
                                </span>
                            </div>
                            <div
                                className="intelligence-breakdown-track"
                                aria-hidden="true"
                            >
                                <span
                                    className="intelligence-breakdown-fill"
                                    style={{
                                        width:
                                            (item.workspaces / max) * 100 + '%',
                                    }}
                                />
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </article>
    );
}

function ModuleList({
    modules,
    locale = 'fa',
}: {
    modules: ModuleMetric[];
    locale?: string;
}) {
    const max = Math.max(1, ...modules.map((item) => item.views));
    if (modules.length === 0) {
        return (
            <div className="intelligence-empty-inline">
                {translate(
                    locale,
                    'adminIntelligence.index.overview.noModuleData',
                )}
            </div>
        );
    }

    return (
        <div className="intelligence-ranking">
            {modules.map((item) => (
                <div className="intelligence-ranking-row" key={item.module}>
                    <div className="intelligence-ranking-label">
                        <strong>
                            {localizedCenterValue(
                                locale,
                                'module',
                                item.module,
                            )}
                        </strong>
                        <span>
                            {formatNumber(item.views, locale)}{' '}
                            {translate(
                                locale,
                                'adminIntelligence.index.overview.views',
                            )}{' '}
                            · {formatNumber(item.users, locale)}{' '}
                            {translate(
                                locale,
                                'adminIntelligence.index.overview.users',
                            )}
                        </span>
                    </div>
                    <div
                        className="intelligence-ranking-track"
                        aria-label={
                            formatNumber(item.views, locale) +
                            ' ' +
                            translate(
                                locale,
                                'adminIntelligence.index.overview.views',
                            )
                        }
                    >
                        <span
                            style={{ width: (item.views / max) * 100 + '%' }}
                        />
                    </div>
                </div>
            ))}
        </div>
    );
}

function StatusLine({
    status,
    locale = 'fa',
}: {
    status: string;
    locale?: string;
}) {
    const available = status === 'available';
    return (
        <span
            className={
                'intelligence-status' +
                (available ? ' is-available' : ' is-limited')
            }
        >
            {available ? (
                <CircleCheck aria-hidden="true" />
            ) : (
                <CircleAlert aria-hidden="true" />
            )}
            {available
                ? translate(locale, 'adminIntelligence.index.status.available')
                : translate(
                      locale,
                      'adminIntelligence.index.status.insufficient',
                  )}
        </span>
    );
}

function EmptySection({
    title,
    message,
    locale = 'fa',
}: {
    title: string;
    message: string;
    locale?: string;
}) {
    return (
        <section className="intelligence-empty-state">
            <span className="intelligence-empty-icon">
                <BrainCircuit aria-hidden="true" />
            </span>
            <StatusLine status="insufficient_data" locale={locale} />
            <h2>{title}</h2>
            <p>{message}</p>
            <span className="intelligence-empty-footnote">
                {translate(
                    locale,
                    'adminIntelligence.index.empty.noSyntheticData',
                )}
            </span>
        </section>
    );
}

export default function LenyaIntelligenceCenter({
    section,
    sectionLabel,
    filters,
    data,
    navigation,
    generatedAt,
}: Props) {
    const isOverview = section === 'overview' || section === 'reports';
    const isBehavior = section === 'behavior' || section === 'trends';
    const selectedLocale = normalizeLocale(
        usePage<{ locale?: string }>().props.locale,
    );
    const localizedSection = isOverview || section === 'customers';
    const locale = localizedSection ? selectedLocale : 'fa';
    const localizedSectionLabel = localizedCenterValue(
        locale,
        'section',
        section,
        sectionLabel,
    );
    const action =
        section === 'overview'
            ? '/admin/intelligence'
            : '/admin/intelligence/' + section;
    const exportAction = '/admin/intelligence/' + section + '/export';
    const exportHref =
        exportAction +
        '?' +
        new URLSearchParams({ from: filters.from, to: filters.to }).toString();

    return (
        <>
            <Head
                title={
                    localizedSectionLabel +
                    ' · ' +
                    translate(locale, 'adminIntelligence.index.title')
                }
            />
            <main
                className="lenya-intelligence"
                dir={localeDirection(locale)}
                lang={locale}
            >
                <PageContextHeader
                                    title={<>{translate(locale, 'adminIntelligence.index.title')}</>}
                                    description={<>{translate(
                                                locale,
                                                'adminIntelligence.index.description',
                                            )}</>}
                                >
                                    <div className="intelligence-hero">
                <div className="intelligence-hero-copy">
                                        <span className="intelligence-eyebrow">
                                            <Sparkles aria-hidden="true" /> LENYA INTELLIGENCE
                                            CENTER
                                        </span>
                                        
                                        
                                        <div className="intelligence-hero-meta">
                                            <span>
                                                <ShieldCheck aria-hidden="true" />{' '}
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.index.platformAccess',
                                                )}
                                            </span>
                                            <span>
                                                <Clock3 aria-hidden="true" />{' '}
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.index.updatedAt',
                                                    { date: formatDate(generatedAt, locale) },
                                                )}
                                            </span>
                                        </div>
                                    </div>
                                    <div className="intelligence-hero-art" aria-hidden="true">
                                        <div className="intelligence-orbit intelligence-orbit--one" />
                                        <div className="intelligence-orbit intelligence-orbit--two" />
                                        <span className="intelligence-orbit-core">
                                            <BrainCircuit />
                                        </span>
                                        <span className="intelligence-orbit-node intelligence-orbit-node--one" />
                                        <span className="intelligence-orbit-node intelligence-orbit-node--two" />
                                        <span className="intelligence-orbit-node intelligence-orbit-node--three" />
                                    </div>
                                    </div>
                                </PageContextHeader>

                <div className="intelligence-layout">
                    <aside
                        className="intelligence-sidebar"
                        aria-label={translate(
                            locale,
                            'adminIntelligence.index.navigationLabel',
                        )}
                    >
                        <div className="intelligence-sidebar-heading">
                            <span>INTELLIGENCE</span>
                            <strong>
                                {translate(
                                    locale,
                                    'adminIntelligence.index.analyticsNavigation',
                                )}
                            </strong>
                        </div>
                        <nav className="intelligence-nav">
                            {navigation.map((item) => (
                                <Link
                                    key={item.key}
                                    href={
                                        item.key === 'overview'
                                            ? '/admin/intelligence'
                                            : '/admin/intelligence/' + item.key
                                    }
                                    className={
                                        'intelligence-nav-link' +
                                        (section === item.key
                                            ? ' is-active'
                                            : '')
                                    }
                                    aria-current={
                                        section === item.key
                                            ? 'page'
                                            : undefined
                                    }
                                >
                                    <span>
                                        {localizedCenterValue(
                                            locale,
                                            'section',
                                            item.key,
                                            item.label,
                                        )}
                                    </span>
                                    <ArrowDownLeft aria-hidden="true" />
                                </Link>
                            ))}
                        </nav>
                        <div className="intelligence-privacy-note">
                            <LockKeyhole aria-hidden="true" />
                            <p>
                                {translate(
                                    locale,
                                    'adminIntelligence.index.privacyNotice',
                                )}
                            </p>
                        </div>
                    </aside>

                    <section className="intelligence-content">
                        <div className="intelligence-content-heading">
                            <div>
                                <span className="intelligence-kicker">
                                    PLATFORM INTELLIGENCE
                                </span>
                                <h2>{localizedSectionLabel}</h2>
                            </div>
                            <StatusLine status={data.status} />
                        </div>

                        <form
                            className="intelligence-filters"
                            method="get"
                            action={action}
                        >
                            {section === 'customers' ? (
                                <>
                                    <label className="intelligence-search">
                                        <Search aria-hidden="true" />
                                        <input
                                            name="search"
                                            type="search"
                                            defaultValue={filters.search}
                                            placeholder={translate(
                                                locale,
                                                'adminIntelligence.index.customerSearch',
                                            )}
                                        />
                                    </label>
                                    <div className="intelligence-date-filters">
                                        <label>
                                            <span>
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.index.fromDate',
                                                )}
                                            </span>
                                            <Input
                                                name="from"
                                                type="date"
                                                defaultValue={filters.from}
                                            />
                                        </label>
                                        <label>
                                            <span>
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.index.toDate',
                                                )}
                                            </span>
                                            <Input
                                                name="to"
                                                type="date"
                                                defaultValue={filters.to}
                                            />
                                        </label>
                                    </div>
                                    <label className="intelligence-cohort-filter">
                                        <span>
                                            {translate(
                                                locale,
                                                'adminIntelligence.index.customers.cohortLabel',
                                            )}
                                        </span>
                                        <select
                                            name="cohort"
                                            defaultValue={filters.cohort}
                                            aria-label={translate(
                                                locale,
                                                'adminIntelligence.index.customers.cohortLabel',
                                            )}
                                        >
                                            <option value="all">
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.index.customers.cohort.all',
                                                )}
                                            </option>
                                            <option value="new">
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.index.customers.cohort.new',
                                                )}
                                            </option>
                                            <option value="active">
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.index.customers.cohort.active',
                                                )}
                                            </option>
                                            <option value="consented">
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.index.customers.cohort.consented',
                                                )}
                                            </option>
                                        </select>
                                    </label>
                                </>
                            ) : (
                                <div className="intelligence-date-filters">
                                    <label>
                                        <span>
                                            {translate(
                                                locale,
                                                'adminIntelligence.index.fromDate',
                                            )}
                                        </span>
                                        <Input
                                            name="from"
                                            type="date"
                                            defaultValue={filters.from}
                                        />
                                    </label>
                                    <label>
                                        <span>
                                            {translate(
                                                locale,
                                                'adminIntelligence.index.toDate',
                                            )}
                                        </span>
                                        <Input
                                            name="to"
                                            type="date"
                                            defaultValue={filters.to}
                                        />
                                    </label>
                                </div>
                            )}
                            <button type="submit">
                                {translate(
                                    locale,
                                    'adminIntelligence.index.applyFilters',
                                )}
                            </button>
                            {section !== 'customers' &&
                                section !== 'privacy' && (
                                    <a
                                        href={exportHref}
                                        download
                                        className="intelligence-export-button"
                                        aria-label={translate(
                                            locale,
                                            'adminIntelligence.index.downloadCsv',
                                        )}
                                        title={translate(
                                            locale,
                                            'adminIntelligence.index.csvPrivacy',
                                        )}
                                    >
                                        <Download aria-hidden="true" />
                                        {translate(
                                            locale,
                                            'adminIntelligence.index.downloadCsv',
                                        )}
                                    </a>
                                )}
                        </form>

                        {isOverview && data.summary ? (
                            <>
                                <div className="intelligence-metrics-grid">
                                    <Metric
                                        title="کاربران ثبت‌شده"
                                        value={data.summary.users}
                                        note="حساب‌های فعال موجود در سامانه"
                                        icon={<Users />}
                                        tone="blue"
                                        locale={locale}
                                    />
                                    <Metric
                                        title="فضاهای کاری فعال"
                                        value={data.summary.workspaces}
                                        note="فضاهای بایگانی‌نشده"
                                        icon={<Layers3 />}
                                        tone="mint"
                                        locale={locale}
                                    />
                                    <Metric
                                        title="سازمان‌ها"
                                        value={data.summary.tenants}
                                        note="Tenantهای ثبت‌شده"
                                        icon={<Building2 />}
                                        tone="violet"
                                        locale={locale}
                                    />
                                    <Metric
                                        title="رویدادهای رفتاری"
                                        value={data.summary.tracked_events}
                                        note="در بازه انتخاب‌شده"
                                        icon={<Activity />}
                                        tone="amber"
                                        locale={locale}
                                    />
                                    <Metric
                                        title="اشتراک‌ها"
                                        value={data.summary.subscriptions}
                                        note="رکوردهای اشتراک موجود"
                                        icon={<ChartNoAxesCombined />}
                                        tone="slate"
                                        locale={locale}
                                    />
                                </div>
                                <div className="intelligence-panel-grid">
                                    <article className="intelligence-panel intelligence-panel--wide">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    ACTIVITY TREND
                                                </span>
                                                <h3>روند فعالیت ثبت‌شده</h3>
                                            </div>
                                            <span className="intelligence-panel-caption">
                                                {formatNumber(
                                                    data.summary.active_users,
                                                )}{' '}
                                                کاربر فعال در داده‌های ثبت‌شده
                                            </span>
                                        </div>
                                        <TrendChart points={data.trend ?? []} />
                                    </article>
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    MODULE USAGE
                                                </span>
                                                <h3>ماژول‌های پرتردد</h3>
                                            </div>
                                        </div>
                                        <ModuleList
                                            modules={data.modules ?? []}
                                        />
                                    </article>
                                </div>
                                <div className="intelligence-panel-grid">
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    LATEST SIGNALS
                                                </span>
                                                <h3>آخرین رویدادهای ثبت‌شده</h3>
                                            </div>
                                        </div>
                                        {(data.recent_activity ?? []).length ===
                                        0 ? (
                                            <div className="intelligence-empty-inline">
                                                رویدادی در این بازه ثبت نشده
                                                است.
                                            </div>
                                        ) : (
                                            <div className="intelligence-activity-list">
                                                {data.recent_activity?.map(
                                                    (item, index) => (
                                                        <div
                                                            className="intelligence-activity-row"
                                                            key={
                                                                item.event_name +
                                                                item.occurred_at +
                                                                index
                                                            }
                                                        >
                                                            <span className="intelligence-activity-dot" />
                                                            <div>
                                                                <strong>
                                                                    {localizedCenterValue(
                                                                        locale,
                                                                        'event',
                                                                        item.event_name,
                                                                        eventLabels[
                                                                            item
                                                                                .event_name
                                                                        ],
                                                                    )}
                                                                </strong>
                                                                <span>
                                                                    {item.module
                                                                        ? (labels[
                                                                              item
                                                                                  .module
                                                                          ] ??
                                                                          item.module)
                                                                        : 'بدون ماژول'}
                                                                </span>
                                                            </div>
                                                            <time>
                                                                {formatDateTime(
                                                                    item.occurred_at,
                                                                )}
                                                            </time>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </article>
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    SUBSCRIPTION HEALTH
                                                </span>
                                                <h3>وضعیت اشتراک‌ها</h3>
                                            </div>
                                        </div>
                                        {(data.subscription_statuses ?? [])
                                            .length === 0 ? (
                                            <div className="intelligence-empty-inline">
                                                داده‌ای برای وضعیت اشتراک‌ها وجود
                                                ندارد.
                                            </div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.subscription_statuses?.map(
                                                    (item) => (
                                                        <div key={item.status}>
                                                            <span>
                                                                {item.status}
                                                            </span>
                                                            <strong>
                                                                {formatNumber(
                                                                    item.total,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </article>
                                </div>
                            </>
                        ) : section === 'customers' ? (
                            <>
                                <div className="intelligence-metrics-grid intelligence-metrics-grid--four">
                                    <Metric
                                        title={translate(
                                            locale,
                                            'adminIntelligence.index.customers.cohortCounts.all',
                                        )}
                                        value={
                                            data.cohort_counts?.all ??
                                            data.summary?.users ??
                                            0
                                        }
                                        note={translate(
                                            locale,
                                            'adminIntelligence.index.customers.totalUsersNote',
                                        )}
                                        icon={<Users />}
                                        tone="blue"
                                        locale={locale}
                                    />
                                    <Metric
                                        title={translate(
                                            locale,
                                            'adminIntelligence.index.customers.cohortCounts.new',
                                        )}
                                        value={data.cohort_counts?.new ?? 0}
                                        note={translate(
                                            locale,
                                            'adminIntelligence.index.customers.cohortCounts.newNote',
                                        )}
                                        icon={<ChartNoAxesCombined />}
                                        tone="violet"
                                        locale={locale}
                                    />
                                    <Metric
                                        title={translate(
                                            locale,
                                            'adminIntelligence.index.customers.cohortCounts.active',
                                        )}
                                        value={
                                            data.cohort_counts?.active ??
                                            data.summary?.tracked_users ??
                                            0
                                        }
                                        note={translate(
                                            locale,
                                            'adminIntelligence.index.customers.cohortCounts.activeNote',
                                        )}
                                        icon={<Activity />}
                                        tone="mint"
                                        locale={locale}
                                    />
                                    <Metric
                                        title={translate(
                                            locale,
                                            'adminIntelligence.index.customers.cohortCounts.consented',
                                        )}
                                        value={
                                            data.cohort_counts?.consented ?? 0
                                        }
                                        note={translate(
                                            locale,
                                            'adminIntelligence.index.customers.cohortCounts.consentedNote',
                                        )}
                                        icon={<ShieldCheck />}
                                        tone="amber"
                                        locale={locale}
                                    />
                                </div>
                                <article className="intelligence-panel intelligence-panel--wide">
                                    <div className="intelligence-panel-heading">
                                        <div>
                                            <span className="intelligence-kicker">
                                                CUSTOMER ADOPTION
                                            </span>
                                            <h3>
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.index.customers.cohortTrendTitle',
                                                )}
                                            </h3>
                                        </div>
                                        <div className="intelligence-cohort-trend-legend">
                                            <span>
                                                <i className="intelligence-cohort-trend-swatch intelligence-cohort-trend-swatch--new" />
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.index.customers.cohortCounts.new',
                                                )}
                                            </span>
                                            <span>
                                                <i className="intelligence-cohort-trend-swatch intelligence-cohort-trend-swatch--active" />
                                                {translate(
                                                    locale,
                                                    'adminIntelligence.index.customers.cohortCounts.active',
                                                )}
                                            </span>
                                        </div>
                                    </div>
                                    <CohortTrendChart
                                        points={data.cohort_trend ?? []}
                                        locale={locale}
                                    />
                                </article>
                                <div className="intelligence-breakdown-grid">
                                    <PlanBreakdownPanel
                                        items={data.plan_breakdown ?? []}
                                        locale={locale}
                                    />
                                    <WorkspaceProfileBreakdownPanel
                                        items={
                                            data.workspace_profile_breakdown ??
                                            []
                                        }
                                        locale={locale}
                                    />
                                </div>
                                <p className="intelligence-inline-note">
                                    {translate(
                                        locale,
                                        'adminIntelligence.index.customers.cohortNote',
                                    )}
                                </p>
                                <p className="intelligence-inline-note">
                                    {translate(
                                        locale,
                                        'adminIntelligence.index.customers.dimensionMeasurementNote',
                                    )}
                                </p>
                                <article className="intelligence-panel">
                                    <div className="intelligence-panel-heading">
                                        <div>
                                            <span className="intelligence-kicker">
                                                CUSTOMER 360
                                            </span>
                                            <h3>نمای حساب‌ها و فضای کاری</h3>
                                        </div>
                                        <span className="intelligence-panel-caption">
                                            حداکثر ۵۰ نتیجه
                                        </span>
                                    </div>
                                    {(data.customers ?? []).length === 0 ? (
                                        <div className="intelligence-empty-inline">
                                            {translate(
                                                locale,
                                                'adminIntelligence.index.customers.noSearchResults',
                                            )}
                                        </div>
                                    ) : (
                                        <div className="intelligence-table-wrap">
                                            <table className="intelligence-table">
                                                <thead>
                                                    <tr>
                                                        <th>مشتری</th>
                                                        <th>فضاها</th>
                                                        <th>سازمان‌ها</th>
                                                        <th>
                                                            {translate(
                                                                locale,
                                                                'adminIntelligence.index.customers.eventsInRange',
                                                            )}
                                                        </th>
                                                        <th>آخرین فعالیت</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {data.customers?.map(
                                                        (customer) => (
                                                            <tr
                                                                key={
                                                                    customer.id
                                                                }
                                                            >
                                                                <td>
                                                                    <strong>
                                                                        {
                                                                            customer.name
                                                                        }
                                                                    </strong>
                                                                    <span>
                                                                        {customer.email_hint ??
                                                                            'ایمیل ثبت نشده'}
                                                                    </span>
                                                                    <Link
                                                                        className="intelligence-customer-link"
                                                                        href={
                                                                            '/admin/intelligence/customers/' +
                                                                            customer.id
                                                                        }
                                                                    >
                                                                        نمایه
                                                                        کامل
                                                                        مشتری
                                                                    </Link>
                                                                </td>
                                                                <td>
                                                                    {formatNumber(
                                                                        customer.workspace_count,
                                                                    )}
                                                                </td>
                                                                <td>
                                                                    {formatNumber(
                                                                        customer.tenant_count,
                                                                    )}
                                                                </td>
                                                                <td>
                                                                    {formatNumber(
                                                                        customer.event_count,
                                                                    )}
                                                                </td>
                                                                <td>
                                                                    {formatDate(
                                                                        customer.last_active_at,
                                                                    )}
                                                                </td>
                                                            </tr>
                                                        ),
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </article>
                                {data.activity_status !== 'available' ? (
                                    <p className="intelligence-inline-note">
                                        اطلاعات حساب و عضویت‌ها موجود است، اما
                                        برای تحلیل تعامل هر مشتری هنوز رویداد
                                        کافی ثبت نشده است.
                                    </p>
                                ) : null}
                            </>
                        ) : isBehavior && data.summary ? (
                            <>
                                <div className="intelligence-metrics-grid intelligence-metrics-grid--three">
                                    <Metric
                                        title="رویدادها"
                                        value={data.summary.events}
                                        note="در بازه انتخاب‌شده"
                                        icon={<Activity />}
                                        tone="blue"
                                    />
                                    <Metric
                                        title="کاربران فعال"
                                        value={data.summary.active_users}
                                        note="شناسه‌های کاربری یکتا"
                                        icon={<Users />}
                                        tone="mint"
                                    />
                                    <Metric
                                        title="فضاهای فعال"
                                        value={data.summary.active_workspaces}
                                        note="دارای رویداد"
                                        icon={<Layers3 />}
                                        tone="violet"
                                    />
                                </div>
                                <div className="intelligence-panel-grid">
                                    <article className="intelligence-panel intelligence-panel--wide">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    DAILY SIGNALS
                                                </span>
                                                <h3>تغییرات روزانه</h3>
                                            </div>
                                        </div>
                                        <TrendChart points={data.trend ?? []} />
                                    </article>
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    EVENT TYPES
                                                </span>
                                                <h3>ترکیب رویدادها</h3>
                                            </div>
                                        </div>
                                        <div className="intelligence-status-list">
                                            {(data.event_breakdown ?? []).map(
                                                (item) => (
                                                    <div key={item.event_name}>
                                                        <span>
                                                            {localizedCenterValue(
                                                                locale,
                                                                'event',
                                                                item.event_name,
                                                                eventLabels[
                                                                    item
                                                                        .event_name
                                                                ],
                                                            )}
                                                        </span>
                                                        <strong>
                                                            {formatNumber(
                                                                item.total,
                                                            )}
                                                        </strong>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    </article>
                                </div>
                                <article className="intelligence-panel">
                                    <div className="intelligence-panel-heading">
                                        <div>
                                            <span className="intelligence-kicker">
                                                MODULE DISTRIBUTION
                                            </span>
                                            <h3>توزیع فعالیت در ماژول‌ها</h3>
                                        </div>
                                    </div>
                                    <ModuleList modules={data.modules ?? []} />
                                </article>
                                <article className="intelligence-panel">
                                    <div className="intelligence-panel-heading">
                                        <div>
                                            <span className="intelligence-kicker">
                                                FEATURE ADOPTION
                                            </span>
                                            <h3>استفاده واقعی از قابلیت‌ها</h3>
                                        </div>
                                    </div>
                                    {(data.feature_usage ?? []).length === 0 ? (
                                        <div className="intelligence-empty-inline">
                                            هنوز استفاده ساختاریافته از قابلیت
                                            ثبت نشده است.
                                        </div>
                                    ) : (
                                        <div className="intelligence-status-list">
                                            {data.feature_usage?.map((item) => (
                                                <div key={item.feature_key}>
                                                    <span>
                                                        {item.feature_key} ·{' '}
                                                        {formatNumber(
                                                            item.users,
                                                        )}{' '}
                                                        کاربر
                                                    </span>
                                                    <strong>
                                                        {formatNumber(
                                                            item.uses,
                                                        )}
                                                    </strong>
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </article>
                            </>
                        ) : section === 'products' ? (
                            <>
                                <div className="intelligence-panel-grid">
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    MODULE VIEWS
                                                </span>
                                                <h3>بازدید ماژول‌ها</h3>
                                            </div>
                                        </div>
                                        <ModuleList
                                            modules={data.modules ?? []}
                                        />
                                    </article>
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    FEATURE ADOPTION
                                                </span>
                                                <h3>
                                                    استفاده واقعی از قابلیت‌ها
                                                </h3>
                                            </div>
                                        </div>
                                        {(data.feature_usage ?? []).length ===
                                        0 ? (
                                            <div className="intelligence-empty-inline">
                                                هنوز رویداد استفاده از قابلیت
                                                ثبت نشده است.
                                            </div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.feature_usage?.map(
                                                    (item) => (
                                                        <div
                                                            key={
                                                                item.feature_key
                                                            }
                                                        >
                                                            <span>
                                                                {
                                                                    item.feature_key
                                                                }{' '}
                                                                ·{' '}
                                                                {formatNumber(
                                                                    item.users,
                                                                )}{' '}
                                                                کاربر
                                                            </span>
                                                            <strong>
                                                                {formatNumber(
                                                                    item.uses,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </article>
                                </div>
                                <p className="intelligence-inline-note">
                                    {data.measurement_note}
                                </p>
                            </>
                        ) : section === 'flame' ? (
                            <>
                                <div className="intelligence-metrics-grid intelligence-metrics-grid--three">
                                    <Metric
                                        title="درخواست‌های شعله"
                                        value={data.summary?.requests}
                                        note="در بازه انتخاب‌شده"
                                        icon={<Flame />}
                                        tone="blue"
                                    />
                                    <Metric
                                        title="کاربران درخواست‌دهنده"
                                        value={data.summary?.request_users}
                                        note="حساب‌های یکتای دارای درخواست"
                                        icon={<Users />}
                                        tone="mint"
                                    />
                                    <Metric
                                        title="اجرای ابزارها"
                                        value={data.summary?.actions}
                                        note="عملیات ساختاریافته ثبت‌شده"
                                        icon={<Workflow />}
                                        tone="violet"
                                    />
                                </div>
                                <div className="intelligence-metrics-grid intelligence-metrics-grid--two">
                                    <Metric
                                        title="کاربران ابزارها"
                                        value={data.summary?.action_users}
                                        note="حساب‌های یکتای دارای اجرای ابزار"
                                        icon={<Users />}
                                        tone="amber"
                                    />
                                    {(data.summary?.latency_sample_size ?? 0) >
                                    0 ? (
                                        <Metric
                                            title="میانگین زمان پاسخ"
                                            value={
                                                data.summary
                                                    ?.average_response_ms
                                            }
                                            note={
                                                formatNumber(
                                                    data.summary
                                                        ?.latency_sample_size,
                                                ) + ' نمونه · میلی‌ثانیه'
                                            }
                                            icon={<Clock3 />}
                                            tone="slate"
                                        />
                                    ) : (
                                        <article className="intelligence-metric">
                                            <span className="intelligence-metric-icon">
                                                <Clock3 />
                                            </span>
                                            <div>
                                                <p className="intelligence-muted">
                                                    زمان پاسخ
                                                </p>
                                                <p className="intelligence-metric-value">
                                                    —
                                                </p>
                                                <p className="intelligence-metric-note">
                                                    داده زمانی کافی وجود ندارد
                                                </p>
                                            </div>
                                        </article>
                                    )}
                                </div>
                                <div className="intelligence-panel-grid">
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    REQUEST STATUS
                                                </span>
                                                <h3>وضعیت درخواست‌ها</h3>
                                            </div>
                                        </div>
                                        {(data.request_statuses ?? [])
                                            .length === 0 ? (
                                            <div className="intelligence-empty-inline">
                                                درخواستی در این بازه ثبت نشده
                                                است.
                                            </div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.request_statuses?.map(
                                                    (item) => (
                                                        <div key={item.status}>
                                                            <span>
                                                                {item.status}
                                                            </span>
                                                            <strong>
                                                                {formatNumber(
                                                                    item.total,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </article>
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    ACTION STATUS
                                                </span>
                                                <h3>نتیجه اجرای ابزارها</h3>
                                            </div>
                                        </div>
                                        {(data.action_statuses ?? []).length ===
                                        0 ? (
                                            <div className="intelligence-empty-inline">
                                                اجرای ابزاری در این بازه ثبت
                                                نشده است.
                                            </div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.action_statuses?.map(
                                                    (item) => (
                                                        <div key={item.status}>
                                                            <span>
                                                                {item.status}
                                                            </span>
                                                            <strong>
                                                                {formatNumber(
                                                                    item.total,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </article>
                                </div>
                                <article className="intelligence-panel">
                                    <div className="intelligence-panel-heading">
                                        <div>
                                            <span className="intelligence-kicker">
                                                STRUCTURED TOOL USAGE
                                            </span>
                                            <h3>ابزارهای پرکاربرد</h3>
                                        </div>
                                    </div>
                                    {(data.tool_usage ?? []).length === 0 ? (
                                        <div className="intelligence-empty-inline">
                                            داده کافی برای رتبه‌بندی ابزارها وجود
                                            ندارد.
                                        </div>
                                    ) : (
                                        <div className="intelligence-status-list">
                                            {data.tool_usage?.map((item) => (
                                                <div key={item.tool_key}>
                                                    <span>{item.tool_key}</span>
                                                    <strong>
                                                        {formatNumber(
                                                            item.total,
                                                        )}
                                                    </strong>
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                    <p className="intelligence-inline-note">
                                        {data.measurement_note}
                                    </p>
                                </article>
                            </>
                        ) : section === 'health' ? (
                            <>
                                <div className="intelligence-metrics-grid">
                                    <Metric
                                        title="حساب‌های قابل‌اندازه‌گیری"
                                        value={data.summary?.measured_users}
                                        note="فقط کاربران دارای رضایت تحلیلی"
                                        icon={<Users />}
                                        tone="blue"
                                    />
                                    <Metric
                                        title="وضعیت پایدار"
                                        value={data.summary?.healthy}
                                        note="امتیاز ۷۵ تا ۱۰۰"
                                        icon={<CircleCheck />}
                                        tone="mint"
                                    />
                                    <Metric
                                        title="نیازمند توجه"
                                        value={data.summary?.watch}
                                        note="امتیاز ۴۵ تا ۷۴"
                                        icon={<CircleAlert />}
                                        tone="amber"
                                    />
                                    <Metric
                                        title="ریسک تعامل پایین"
                                        value={data.summary?.at_risk}
                                        note="امتیاز کمتر از ۴۵"
                                        icon={<Activity />}
                                        tone="violet"
                                    />
                                </div>
                                {(data.health_customers ?? []).length === 0 ? (
                                    <EmptySection
                                        title="داده سلامت کافی نیست"
                                        message={
                                            data.measurement_note ??
                                            'برای این بازه حساب رضایت‌داده‌ای با رویداد کافی وجود ندارد.'
                                        }
                                    />
                                ) : (
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    CONSENTED CUSTOMER HEALTH
                                                </span>
                                                <h3>شاخص سلامت حساب‌ها</h3>
                                            </div>
                                        </div>
                                        <div className="intelligence-status-list">
                                            {data.health_customers?.map(
                                                (customer, index) => (
                                                    <div
                                                        key={
                                                            customer.email_hint ??
                                                            customer.name +
                                                                index
                                                        }
                                                    >
                                                        <span>
                                                            <strong>
                                                                {customer.name}
                                                            </strong>
                                                            <small className="block text-xs text-muted-foreground">
                                                                {customer.email_hint ??
                                                                    'ایمیل ثبت نشده'}{' '}
                                                                ·{' '}
                                                                {customer.last_active_at
                                                                    ? formatDate(
                                                                          customer.last_active_at,
                                                                      )
                                                                    : 'بدون فعالیت ثبت‌شده'}
                                                            </small>
                                                        </span>
                                                        <strong>
                                                            {formatNumber(
                                                                customer.score,
                                                            )}{' '}
                                                            / ۱۰۰ ·{' '}
                                                            {customer.status ===
                                                            'healthy'
                                                                ? 'پایدار'
                                                                : customer.status ===
                                                                    'watch'
                                                                  ? 'نیازمند توجه'
                                                                  : 'تعامل پایین'}
                                                        </strong>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                        <p className="intelligence-inline-note">
                                            {data.measurement_note}
                                        </p>
                                    </article>
                                )}
                            </>
                        ) : section === 'needs' ? (
                            <>
                                <div className="intelligence-metrics-grid intelligence-metrics-grid--two">
                                    <Metric
                                        title="ماژول‌های مشاهده‌شده توسط چند کاربر"
                                        value={data.summary?.observed_modules}
                                        note="حداقل دو کاربر رضایت‌داده"
                                        icon={<Layers3 />}
                                        tone="blue"
                                    />
                                    <Metric
                                        title="قابلیت‌های پرتکرار"
                                        value={
                                            data.summary
                                                ?.repeated_feature_signals
                                        }
                                        note="حداقل دو کاربر رضایت‌داده"
                                        icon={<Sparkles />}
                                        tone="mint"
                                    />
                                </div>
                                <div className="intelligence-panel-grid">
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    OBSERVED INTEREST
                                                </span>
                                                <h3>ماژول‌های مورد توجه</h3>
                                            </div>
                                        </div>
                                        <ModuleList
                                            modules={
                                                data.observed_modules ?? []
                                            }
                                        />
                                    </article>
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    REPEATED FEATURE USE
                                                </span>
                                                <h3>قابلیت‌های پرتکرار</h3>
                                            </div>
                                        </div>
                                        {(data.repeated_features ?? [])
                                            .length === 0 ? (
                                            <div className="intelligence-empty-inline">
                                                هنوز استفاده پرتکرار میان چند
                                                کاربر ثبت نشده است.
                                            </div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.repeated_features?.map(
                                                    (item) => (
                                                        <div
                                                            key={
                                                                item.feature_key
                                                            }
                                                        >
                                                            <span>
                                                                {
                                                                    item.feature_key
                                                                }{' '}
                                                                ·{' '}
                                                                {formatNumber(
                                                                    item.users,
                                                                )}{' '}
                                                                کاربر
                                                            </span>
                                                            <strong>
                                                                {formatNumber(
                                                                    item.uses,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </article>
                                </div>
                                <article className="intelligence-panel">
                                    <div className="intelligence-panel-heading">
                                        <div>
                                            <span className="intelligence-kicker">
                                                EXPLICIT FEATURE REQUESTS
                                            </span>
                                            <h3>درخواست‌های صریح قابلیت</h3>
                                        </div>
                                    </div>
                                    {(data.reported_needs ?? []).length ===
                                    0 ? (
                                        <div className="intelligence-empty-inline">
                                            درخواست صریحی برای قابلیت جدید در
                                            این بازه ثبت نشده است.
                                        </div>
                                    ) : (
                                        <div className="intelligence-status-list">
                                            {data.reported_needs?.map(
                                                (item, index) => (
                                                    <div
                                                        key={
                                                            (item.module ??
                                                                'general') +
                                                            (item.feature_key ??
                                                                index)
                                                        }
                                                    >
                                                        <span>
                                                            {item.module ??
                                                                'عمومی'}{' '}
                                                            ·{' '}
                                                            {item.feature_key ??
                                                                'قابلیت مشخص‌نشده'}{' '}
                                                            ·{' '}
                                                            {formatNumber(
                                                                item.users,
                                                            )}{' '}
                                                            کاربر
                                                        </span>
                                                        <strong>
                                                            {formatNumber(
                                                                item.reports,
                                                            )}
                                                        </strong>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    )}
                                </article>
                                <p className="intelligence-inline-note">
                                    {data.measurement_note}
                                </p>
                            </>
                        ) : section === 'opportunities' ? (
                            <>
                                <div className="intelligence-metrics-grid">
                                    <Metric
                                        title="فضاهای واجد شرایط"
                                        value={
                                            data.summary?.eligible_workspaces
                                        }
                                        note="حداقل یک عضو رضایت‌داده"
                                        icon={<Building2 />}
                                        tone="blue"
                                    />
                                    <Metric
                                        title="فضاهای دارای ماژول بدون بازدید"
                                        value={
                                            data.summary
                                                ?.workspaces_with_unused_licensed_modules
                                        }
                                        note="در بازه انتخابی"
                                        icon={<Layers3 />}
                                        tone="mint"
                                    />
                                    <Metric
                                        title="ماژول‌های استفاده‌نشده"
                                        value={
                                            data.summary?.unused_module_slots
                                        }
                                        note="مجاز در پروفایل و پلن"
                                        icon={<Sparkles />}
                                        tone="violet"
                                    />
                                </div>
                                {(data.opportunities ?? []).length === 0 ? (
                                    <EmptySection
                                        title="فرصت قابل‌مشاهده‌ای وجود ندارد"
                                        message={
                                            data.measurement_note ??
                                            'فضای واجد شرایط با مجوز ماژول و داده فعالیت کافی پیدا نشد.'
                                        }
                                    />
                                ) : (
                                    <div className="intelligence-profile-stack">
                                        {data.opportunities?.map((item) => (
                                            <article
                                                className="intelligence-panel"
                                                key={item.workspace_id}
                                            >
                                                <div className="intelligence-panel-heading">
                                                    <div>
                                                        <span className="intelligence-kicker">
                                                            LICENSED MODULE GAP
                                                        </span>
                                                        <h3>
                                                            {
                                                                item.workspace_name
                                                            }
                                                        </h3>
                                                    </div>
                                                    <span className="intelligence-panel-caption">
                                                        {formatNumber(
                                                            item.eligible_members,
                                                        )}{' '}
                                                        عضو رضایت‌داده
                                                    </span>
                                                </div>
                                                <p className="intelligence-muted">
                                                    {item.profile_name}
                                                </p>
                                                <div className="intelligence-profile-chips">
                                                    {item.unused_licensed_modules.map(
                                                        (module) => (
                                                            <span key={module}>
                                                                {module}
                                                            </span>
                                                        ),
                                                    )}
                                                </div>
                                            </article>
                                        ))}
                                    </div>
                                )}
                                <p className="intelligence-inline-note">
                                    {data.measurement_note}
                                </p>
                            </>
                        ) : section === 'personalization' ? (
                            <>
                                <div className="intelligence-panel-grid">
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    CONSENTED MODULE INTEREST
                                                </span>
                                                <h3>
                                                    علاقه‌های تجمیعی به ماژول‌ها
                                                </h3>
                                            </div>
                                        </div>
                                        <ModuleList
                                            modules={
                                                data.module_interests ?? []
                                            }
                                        />
                                    </article>
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    FEATURE INTEREST
                                                </span>
                                                <h3>قابلیت‌های مورد استفاده</h3>
                                            </div>
                                        </div>
                                        {(data.feature_interests ?? [])
                                            .length === 0 ? (
                                            <div className="intelligence-empty-inline">
                                                داده کافی برای تحلیل علاقه به
                                                قابلیت‌ها وجود ندارد.
                                            </div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.feature_interests?.map(
                                                    (item) => (
                                                        <div
                                                            key={
                                                                item.feature_key
                                                            }
                                                        >
                                                            <span>
                                                                {
                                                                    item.feature_key
                                                                }{' '}
                                                                ·{' '}
                                                                {formatNumber(
                                                                    item.users,
                                                                )}{' '}
                                                                کاربر
                                                            </span>
                                                            <strong>
                                                                {formatNumber(
                                                                    item.uses,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </article>
                                </div>
                                <p className="intelligence-inline-note">
                                    {data.measurement_note}
                                </p>
                            </>
                        ) : section === 'growth' ? (
                            <>
                                <div className="intelligence-metrics-grid">
                                    <Metric
                                        title="اشتراک‌ها"
                                        value={data.summary?.subscriptions}
                                        note="تعداد فعلی رکوردهای اشتراک"
                                        icon={<ChartNoAxesCombined />}
                                        tone="blue"
                                    />
                                    <Metric
                                        title="بازدید صفحه قیمت"
                                        value={data.summary?.pricing_views}
                                        note={
                                            formatNumber(
                                                data.summary?.pricing_visitors,
                                            ) + ' بازدیدکننده مستعار'
                                        }
                                        icon={<Activity />}
                                        tone="mint"
                                    />
                                    <Metric
                                        title="پرداخت‌ها"
                                        value={data.summary?.payments}
                                        note="رکوردهای ایجادشده در بازه"
                                        icon={<Layers3 />}
                                        tone="violet"
                                    />
                                    <Metric
                                        title="سرنخ‌ها"
                                        value={data.summary?.leads}
                                        note="رکوردهای ایجادشده در بازه"
                                        icon={<Users />}
                                        tone="amber"
                                    />
                                    <Metric
                                        title="تبدیل‌ها"
                                        value={data.summary?.conversions}
                                        note="تبدیل‌های ثبت‌شده در دفتر Growth"
                                        icon={<CircleCheck />}
                                        tone="slate"
                                    />
                                </div>
                                <div className="intelligence-panel-grid">
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    SUBSCRIPTION MIX
                                                </span>
                                                <h3>وضعیت فعلی اشتراک‌ها</h3>
                                            </div>
                                        </div>
                                        {(data.subscription_statuses ?? [])
                                            .length === 0 ? (
                                            <div className="intelligence-empty-inline">
                                                اشتراکی در منبع ثبت نشده است.
                                            </div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.subscription_statuses?.map(
                                                    (item) => (
                                                        <div key={item.status}>
                                                            <span>
                                                                {item.status}
                                                            </span>
                                                            <strong>
                                                                {formatNumber(
                                                                    item.total,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </article>
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    PAYMENT STATES
                                                </span>
                                                <h3>وضعیت پرداخت‌ها در بازه</h3>
                                            </div>
                                        </div>
                                        {(data.payment_statuses ?? [])
                                            .length === 0 ? (
                                            <div className="intelligence-empty-inline">
                                                پرداختی در این بازه ثبت نشده
                                                است.
                                            </div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.payment_statuses?.map(
                                                    (item) => (
                                                        <div key={item.status}>
                                                            <span>
                                                                {item.status}
                                                            </span>
                                                            <strong>
                                                                {formatNumber(
                                                                    item.total,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </article>
                                </div>
                                <div className="intelligence-panel-grid">
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    PUBLIC ACQUISITION EVENTS
                                                </span>
                                                <h3>مراحل مستقل جذب</h3>
                                            </div>
                                        </div>
                                        {(data.public_funnel ?? []).length ===
                                        0 ? (
                                            <div className="intelligence-empty-inline">
                                                رویداد جذب عمومی در این بازه ثبت
                                                نشده است.
                                            </div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.public_funnel?.map(
                                                    (item) => (
                                                        <div
                                                            key={
                                                                item.event_name
                                                            }
                                                        >
                                                            <span>
                                                                {localizedCenterValue(
                                                                    locale,
                                                                    'event',
                                                                    item.event_name,
                                                                    eventLabels[
                                                                        item
                                                                            .event_name
                                                                    ],
                                                                )}{' '}
                                                                ·{' '}
                                                                {formatNumber(
                                                                    item.unique_visitors,
                                                                )}{' '}
                                                                بازدیدکننده یکتا
                                                            </span>
                                                            <strong>
                                                                {formatNumber(
                                                                    item.event_count,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                        <p className="intelligence-inline-note">
                                            این مقادیر شمارش مستقل رویدادها
                                            هستند، نه نرخ تبدیل انتساب‌یافته بین
                                            مراحل.
                                        </p>
                                    </article>
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    LEAD PIPELINE
                                                </span>
                                                <h3>ترکیب سرنخ‌ها</h3>
                                            </div>
                                        </div>
                                        {(data.lead_pipeline ?? []).length ===
                                        0 ? (
                                            <div className="intelligence-empty-inline">
                                                سرنخی در این بازه ثبت نشده است.
                                            </div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.lead_pipeline?.map(
                                                    (item) => (
                                                        <div
                                                            key={
                                                                item.stage +
                                                                item.status
                                                            }
                                                        >
                                                            <span>
                                                                {item.stage} ·{' '}
                                                                {item.status}
                                                            </span>
                                                            <strong>
                                                                {formatNumber(
                                                                    item.total,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </article>
                                </div>
                                <div className="intelligence-panel-grid">
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    CONVERSION LEDGER
                                                </span>
                                                <h3>تبدیل‌های ثبت‌شده</h3>
                                            </div>
                                        </div>
                                        {(data.conversion_types ?? [])
                                            .length === 0 ? (
                                            <div className="intelligence-empty-inline">
                                                تبدیلی در دفتر Growth ثبت نشده
                                                است.
                                            </div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.conversion_types?.map(
                                                    (item) => (
                                                        <div
                                                            key={
                                                                item.conversion_type
                                                            }
                                                        >
                                                            <span>
                                                                {
                                                                    item.conversion_type
                                                                }
                                                            </span>
                                                            <strong>
                                                                {formatNumber(
                                                                    item.total,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </article>
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    SUBSCRIPTION LIFECYCLE
                                                </span>
                                                <h3>رویدادهای چرخه اشتراک</h3>
                                            </div>
                                        </div>
                                        {(data.subscription_events ?? [])
                                            .length === 0 ? (
                                            <div className="intelligence-empty-inline">
                                                رویداد چرخه اشتراکی در این بازه
                                                ثبت نشده است.
                                            </div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.subscription_events?.map(
                                                    (item) => (
                                                        <div
                                                            key={
                                                                item.event_type
                                                            }
                                                        >
                                                            <span>
                                                                {
                                                                    item.event_type
                                                                }
                                                            </span>
                                                            <strong>
                                                                {formatNumber(
                                                                    item.total,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </article>
                                </div>
                                <p className="intelligence-inline-note">
                                    {data.measurement_note}
                                </p>
                            </>
                        ) : section === 'feedback' ? (
                            <>
                                <div className="intelligence-metrics-grid">
                                    <Metric
                                        title="بازخوردهای ثبت‌شده"
                                        value={data.summary?.total_feedback}
                                        note="ارسال‌های آگاهانه کاربران"
                                        icon={<MessageSquareText />}
                                        tone="blue"
                                    />
                                    <Metric
                                        title="کاربران بازخورددهنده"
                                        value={data.summary?.unique_users}
                                        note="حساب‌های یکتای ارسال‌کننده"
                                        icon={<Users />}
                                        tone="mint"
                                    />
                                    <Metric
                                        title="میانگین رضایت"
                                        value={data.summary?.average_rating}
                                        note="از ۵ امتیاز"
                                        icon={<Star />}
                                        tone="violet"
                                    />
                                </div>
                                <div className="intelligence-panel-grid">
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    FEEDBACK CATEGORIES
                                                </span>
                                                <h3>موضوع‌های پرتکرار</h3>
                                            </div>
                                        </div>
                                        {(data.categories ?? []).length ===
                                        0 ? (
                                            <div className="intelligence-empty-inline">
                                                بازخوردی در این بازه ثبت نشده
                                                است.
                                            </div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.categories?.map(
                                                    (item) => (
                                                        <div
                                                            key={item.category}
                                                        >
                                                            <span>
                                                                {item.category}{' '}
                                                                · میانگین{' '}
                                                                {item.average_rating.toLocaleString(
                                                                    'fa-IR',
                                                                )}
                                                            </span>
                                                            <strong>
                                                                {formatNumber(
                                                                    item.total,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </article>
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading">
                                            <div>
                                                <span className="intelligence-kicker">
                                                    MODULE FEEDBACK
                                                </span>
                                                <h3>بازخورد بر اساس ماژول</h3>
                                            </div>
                                        </div>
                                        {(data.feedback_modules ?? [])
                                            .length === 0 ? (
                                            <div className="intelligence-empty-inline">
                                                ماژول مشخصی در بازخوردها انتخاب
                                                نشده است.
                                            </div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.feedback_modules?.map(
                                                    (item) => (
                                                        <div key={item.module}>
                                                            <span>
                                                                {labels[
                                                                    item.module
                                                                ] ??
                                                                    item.module}{' '}
                                                                · میانگین{' '}
                                                                {item.average_rating.toLocaleString(
                                                                    'fa-IR',
                                                                )}
                                                            </span>
                                                            <strong>
                                                                {formatNumber(
                                                                    item.total,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </article>
                                </div>
                                <article className="intelligence-panel">
                                    <div className="intelligence-panel-heading">
                                        <div>
                                            <span className="intelligence-kicker">
                                                RECENT STRUCTURED FEEDBACK
                                            </span>
                                            <h3>آخرین بازخوردها</h3>
                                        </div>
                                    </div>
                                    {(data.recent_feedback ?? []).length ===
                                    0 ? (
                                        <div className="intelligence-empty-inline">
                                            هنوز بازخوردی ثبت نشده است.
                                        </div>
                                    ) : (
                                        <div className="intelligence-status-list">
                                            {data.recent_feedback?.map(
                                                (item, index) => (
                                                    <div
                                                        key={
                                                            item.submitted_at +
                                                            item.category +
                                                            index
                                                        }
                                                    >
                                                        <span>
                                                            <strong>
                                                                {item.category}
                                                            </strong>
                                                            <small className="block text-xs text-muted-foreground">
                                                                {item.module
                                                                    ? (labels[
                                                                          item
                                                                              .module
                                                                      ] ??
                                                                      item.module)
                                                                    : 'بدون ماژول'}{' '}
                                                                ·{' '}
                                                                {item.feature_key ??
                                                                    'قابلیت مشخص‌نشده'}{' '}
                                                                ·{' '}
                                                                {formatDate(
                                                                    item.submitted_at,
                                                                )}
                                                            </small>
                                                        </span>
                                                        <strong>
                                                            {formatNumber(
                                                                item.rating,
                                                            )}{' '}
                                                            / ۵
                                                        </strong>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    )}
                                </article>
                                <p className="intelligence-inline-note">
                                    {data.measurement_note}
                                </p>
                            </>
                        ) : section === 'privacy' ? (
                            <article className="intelligence-panel">
                                <div className="intelligence-panel-heading">
                                    <div>
                                        <span className="intelligence-kicker">
                                            DATA GOVERNANCE
                                        </span>
                                        <h3>سیاست نگهداری و حداقل‌سازی</h3>
                                    </div>
                                    <LockKeyhole aria-hidden="true" />
                                </div>
                                <Metric
                                    title="مدت نگهداری رویدادها"
                                    value={data.retention_days}
                                    note="روز؛ پس از آن پاک‌سازی زمان‌بندی‌شده انجام می‌شود"
                                    icon={<Database />}
                                    tone="blue"
                                />
                                <div className="intelligence-privacy-columns">
                                    <div>
                                        <strong>فیلدهای مجاز ذخیره‌شده</strong>
                                        <ul>
                                            {data.stored_fields?.map(
                                                (field) => (
                                                    <li key={field}>{field}</li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                    <div>
                                        <strong>اطلاعات خارج از دامنه</strong>
                                        <ul>
                                            {data.excluded_fields?.map(
                                                (field) => (
                                                    <li key={field}>{field}</li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                </div>
                                <p className="intelligence-inline-note">
                                    {data.message}
                                </p>
                            </article>
                        ) : section === 'experiments' ? (
                            <>
                                <div className="intelligence-metrics-grid intelligence-metrics-grid--three">
                                    <Metric
                                        title="آزمایش‌های ثبت‌شده"
                                        value={data.summary?.experiments}
                                        note="از مخزن آزمایش‌های Growth"
                                        icon={<Workflow />}
                                        tone="blue"
                                    />
                                    <Metric
                                        title="آزمایش‌های در حال اجرا"
                                        value={data.summary?.running}
                                        note="وضعیت فعلی آزمایش‌ها"
                                        icon={<Activity />}
                                        tone="mint"
                                    />
                                    <Metric
                                        title="تخصیص‌ها در بازه"
                                        value={data.summary?.assignments}
                                        note="بازدیدکنندگان مستعار یکتا در هر آزمایش"
                                        icon={<Users />}
                                        tone="violet"
                                    />
                                </div>
                                {(data.experiments ?? []).length === 0 ? (
                                    <EmptySection
                                        title="آزمایشی ثبت نشده است"
                                        message="در منبع آزمایش‌های Growth رکوردی وجود ندارد."
                                    />
                                ) : (
                                    <div className="intelligence-profile-stack">
                                        {data.experiments?.map((experiment) => (
                                            <article
                                                className="intelligence-panel"
                                                key={experiment.id}
                                            >
                                                <div className="intelligence-panel-heading">
                                                    <div>
                                                        <span className="intelligence-kicker">
                                                            A/B EXPERIMENT ·{' '}
                                                            {experiment.status.toUpperCase()}
                                                        </span>
                                                        <h3>
                                                            {experiment.name}
                                                        </h3>
                                                    </div>
                                                    <span className="intelligence-panel-caption">
                                                        هدف:{' '}
                                                        {eventLabels[
                                                            experiment
                                                                .goal_event
                                                        ] ??
                                                            experiment.goal_event}
                                                    </span>
                                                </div>
                                                <div className="intelligence-panel-caption">
                                                    {formatNumber(
                                                        experiment.assigned_total,
                                                    )}{' '}
                                                    تخصیص ·{' '}
                                                    {formatNumber(
                                                        experiment.conversion_total,
                                                    )}{' '}
                                                    تبدیل یکتا · سهم ترافیک{' '}
                                                    {formatNumber(
                                                        experiment.traffic_allocation /
                                                            100,
                                                    )}
                                                    ٪
                                                </div>
                                                {experiment.variants.length ===
                                                0 ? (
                                                    <div className="intelligence-empty-inline">
                                                        برای این آزمایش نسخه‌ای
                                                        ثبت نشده است.
                                                    </div>
                                                ) : (
                                                    <div className="intelligence-experiment-grid">
                                                        {experiment.variants.map(
                                                            (variant) => (
                                                                <div
                                                                    className="intelligence-experiment-variant"
                                                                    key={
                                                                        variant.key
                                                                    }
                                                                >
                                                                    <div className="intelligence-profile-item-heading">
                                                                        <strong>
                                                                            {
                                                                                variant.name
                                                                            }
                                                                        </strong>
                                                                        <span>
                                                                            {formatNumber(
                                                                                variant.allocation_basis_points /
                                                                                    100,
                                                                            )}
                                                                            ٪
                                                                            تخصیص
                                                                        </span>
                                                                    </div>
                                                                    <div className="intelligence-experiment-rate">
                                                                        {variant.conversion_rate ===
                                                                        null
                                                                            ? '—'
                                                                            : variant.conversion_rate.toLocaleString(
                                                                                  'fa-IR',
                                                                              ) +
                                                                              '٪'}
                                                                    </div>
                                                                    <div className="intelligence-profile-facts">
                                                                        <span>
                                                                            {formatNumber(
                                                                                variant.assigned,
                                                                            )}{' '}
                                                                            تخصیص
                                                                        </span>
                                                                        <span>
                                                                            {formatNumber(
                                                                                variant.conversions,
                                                                            )}{' '}
                                                                            تبدیل
                                                                        </span>
                                                                    </div>
                                                                    <div className="intelligence-profile-state">
                                                                        {variant.sample_size_status ===
                                                                        'insufficient'
                                                                            ? 'نمونه ناکافی · هدف حداقل ۱۰۰ تخصیص'
                                                                            : 'نمونه جهت‌دار؛ نیازمند ارزیابی آماری کامل'}
                                                                    </div>
                                                                    {variant.confidence_interval_95 ? (
                                                                        <p className="intelligence-inline-note">
                                                                            بازه
                                                                            اطمینان
                                                                            ۹۵٪
                                                                            ویلسون:{' '}
                                                                            {variant.confidence_interval_95.lower.toLocaleString(
                                                                                'fa-IR',
                                                                            )}
                                                                            ٪ تا{' '}
                                                                            {variant.confidence_interval_95.upper.toLocaleString(
                                                                                'fa-IR',
                                                                            )}
                                                                            ٪
                                                                        </p>
                                                                    ) : (
                                                                        <p className="intelligence-inline-note">
                                                                            برای
                                                                            محاسبه
                                                                            نرخ
                                                                            تبدیل،
                                                                            تخصیصی
                                                                            در
                                                                            بازه
                                                                            وجود
                                                                            ندارد.
                                                                        </p>
                                                                    )}
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                )}
                                            </article>
                                        ))}
                                    </div>
                                )}
                                <p className="intelligence-inline-note">
                                    {data.measurement_note}
                                </p>
                            </>
                        ) : (
                            <EmptySection
                                title={sectionLabel}
                                message={
                                    data.message ??
                                    'این بخش تا زمان اتصال منبع داده واقعی و آزمون‌های امنیتی، فعال اعلام نمی‌شود.'
                                }
                            />
                        )}
                    </section>
                </div>
            </main>
        </>
    );
}
