import { Head, Link } from '@inertiajs/react';
import {
    Activity,
    ArrowDownLeft,
    BrainCircuit,
    Building2,
    ChartNoAxesCombined,
    CircleAlert,
    CircleCheck,
    Clock3,
    Database,
    LockKeyhole,
    Search,
    ShieldCheck,
    Sparkles,
    Users,
    Layers3,
} from 'lucide-react';
import type { ReactNode } from 'react';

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
type ModuleMetric = { module: string; views: number; users: number };
type EventMetric = { event_name: string; total: number };
type ActivityItem = { event_name: string; module: string | null; occurred_at: string };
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
    };
    trend?: TrendPoint[];
    modules?: ModuleMetric[];
    event_breakdown?: EventMetric[];
    recent_activity?: ActivityItem[];
    customers?: Customer[];
    subscription_statuses?: { status: string; total: number }[];
    activity_status?: string;
    retention_days?: number;
    stored_fields?: string[];
    excluded_fields?: string[];
};
type Props = {
    section: Section;
    sectionLabel: string;
    filters: { from: string; to: string; search: string };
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
    'module.viewed': 'مشاهده ماژول',
    'feature.used': 'استفاده از قابلیت',
    'workflow.started': 'شروع گردش‌کار',
    'workflow.completed': 'تکمیل گردش‌کار',
    'workflow.failed': 'شکست گردش‌کار',
    'search.no_results': 'جست‌وجوی بدون نتیجه',
    'support.requested': 'درخواست پشتیبانی',
};

const formatNumber = (value: number | undefined) => (value ?? 0).toLocaleString('fa-IR');
const formatDate = (value: string | null | undefined) =>
    value
        ? new Date(value).toLocaleDateString('fa-IR', { year: 'numeric', month: 'short', day: 'numeric' })
        : '—';
const formatDateTime = (value: string) =>
    new Date(value).toLocaleString('fa-IR', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });

function Metric({
    title,
    value,
    note,
    icon,
    tone,
}: {
    title: string;
    value: number | undefined;
    note: string;
    icon: ReactNode;
    tone: string;
}) {
    return (
        <article className={'intelligence-metric intelligence-metric--' + tone}>
            <span className="intelligence-metric-icon">{icon}</span>
            <div className="min-w-0">
                <p className="intelligence-muted">{title}</p>
                <p className="intelligence-metric-value">{formatNumber(value)}</p>
                <p className="intelligence-metric-note">{note}</p>
            </div>
        </article>
    );
}

function TrendChart({ points }: { points: TrendPoint[] }) {
    const max = Math.max(0, ...points.map((point) => point.count));
    if (max === 0) {
        return <div className="intelligence-empty-inline">هنوز رویدادی در بازه انتخاب‌شده ثبت نشده است.</div>;
    }

    return (
        <div className="intelligence-trend-chart" role="img" aria-label="تعداد رویدادهای ثبت‌شده در روزهای بازه انتخاب‌شده">
            {points.map((point) => (
                <div key={point.date} className="intelligence-trend-column" title={formatDate(point.date) + ' · ' + formatNumber(point.count)}>
                    <span className="intelligence-trend-bar" style={{ height: Math.max(3, (point.count / max) * 100) + '%' }} />
                </div>
            ))}
        </div>
    );
}

function ModuleList({ modules }: { modules: ModuleMetric[] }) {
    const max = Math.max(1, ...modules.map((item) => item.views));
    if (modules.length === 0) {
        return <div className="intelligence-empty-inline">داده کافی برای مقایسه ماژول‌ها وجود ندارد.</div>;
    }

    return (
        <div className="intelligence-ranking">
            {modules.map((item) => (
                <div className="intelligence-ranking-row" key={item.module}>
                    <div className="intelligence-ranking-label">
                        <strong>{labels[item.module] ?? item.module}</strong>
                        <span>{formatNumber(item.views)} مشاهده · {formatNumber(item.users)} کاربر</span>
                    </div>
                    <div className="intelligence-ranking-track" aria-label={formatNumber(item.views) + ' مشاهده'}>
                        <span style={{ width: (item.views / max) * 100 + '%' }} />
                    </div>
                </div>
            ))}
        </div>
    );
}

function StatusLine({ status }: { status: string }) {
    const available = status === 'available';
    return (
        <span className={'intelligence-status' + (available ? ' is-available' : ' is-limited')}>
            {available ? <CircleCheck aria-hidden="true" /> : <CircleAlert aria-hidden="true" />}
            {available ? 'داده ثبت‌شده' : 'داده کافی وجود ندارد'}
        </span>
    );
}

function EmptySection({ title, message }: { title: string; message: string }) {
    return (
        <section className="intelligence-empty-state">
            <span className="intelligence-empty-icon"><BrainCircuit aria-hidden="true" /></span>
            <StatusLine status="insufficient_data" />
            <h2>{title}</h2>
            <p>{message}</p>
            <span className="intelligence-empty-footnote">هیچ مقدار نمونه یا تخمینی به‌جای داده واقعی نمایش داده نمی‌شود.</span>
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
    const action = section === 'overview' ? '/admin/intelligence' : '/admin/intelligence/' + section;

    return (
        <>
            <Head title={sectionLabel + ' · مرکز هوشمندی لنیا'} />
            <main className="lenya-intelligence" dir="rtl">
                <header className="intelligence-hero">
                    <div className="intelligence-hero-copy">
                        <span className="intelligence-eyebrow"><Sparkles aria-hidden="true" /> LENYA INTELLIGENCE CENTER</span>
                        <h1>مرکز هوشمندی لنیا</h1>
                        <p>شناخت مبتنی بر داده از مشتریان، رفتار محصول و فرصت‌های رشد؛ بدون حدس، داده نمایشی یا ورود به محتوای خصوصی کاربران.</p>
                        <div className="intelligence-hero-meta">
                            <span><ShieldCheck aria-hidden="true" /> دسترسی مدیریت پلتفرم</span>
                            <span><Clock3 aria-hidden="true" /> به‌روزرسانی {formatDate(generatedAt)}</span>
                        </div>
                    </div>
                    <div className="intelligence-hero-art" aria-hidden="true">
                        <div className="intelligence-orbit intelligence-orbit--one" />
                        <div className="intelligence-orbit intelligence-orbit--two" />
                        <span className="intelligence-orbit-core"><BrainCircuit /></span>
                        <span className="intelligence-orbit-node intelligence-orbit-node--one" />
                        <span className="intelligence-orbit-node intelligence-orbit-node--two" />
                        <span className="intelligence-orbit-node intelligence-orbit-node--three" />
                    </div>
                </header>

                <div className="intelligence-layout">
                    <aside className="intelligence-sidebar" aria-label="بخش‌های مرکز هوشمندی">
                        <div className="intelligence-sidebar-heading">
                            <span>INTELLIGENCE</span>
                            <strong>ناوبری تحلیلی</strong>
                        </div>
                        <nav className="intelligence-nav">
                            {navigation.map((item) => (
                                <Link
                                    key={item.key}
                                    href={item.key === 'overview' ? '/admin/intelligence' : '/admin/intelligence/' + item.key}
                                    className={'intelligence-nav-link' + (section === item.key ? ' is-active' : '')}
                                    aria-current={section === item.key ? 'page' : undefined}
                                >
                                    <span>{item.label}</span>
                                    <ArrowDownLeft aria-hidden="true" />
                                </Link>
                            ))}
                        </nav>
                        <div className="intelligence-privacy-note">
                            <LockKeyhole aria-hidden="true" />
                            <p>فقط داده‌های ضروری و ساختاریافته ذخیره می‌شوند. متن مکالمات شعله و محتوای آزاد کاربران وارد تحلیل بازاریابی نمی‌شود.</p>
                        </div>
                    </aside>

                    <section className="intelligence-content">
                        <div className="intelligence-content-heading">
                            <div>
                                <span className="intelligence-kicker">PLATFORM INTELLIGENCE</span>
                                <h2>{sectionLabel}</h2>
                            </div>
                            <StatusLine status={data.status} />
                        </div>

                        <form className="intelligence-filters" method="get" action={action}>
                            {section === 'customers' ? (
                                <label className="intelligence-search">
                                    <Search aria-hidden="true" />
                                    <input name="search" type="search" defaultValue={filters.search} placeholder="جست‌وجوی نام یا ایمیل مشتری" />
                                </label>
                            ) : (
                                <div className="intelligence-date-filters">
                                    <label><span>از تاریخ</span><input name="from" type="date" defaultValue={filters.from} /></label>
                                    <label><span>تا تاریخ</span><input name="to" type="date" defaultValue={filters.to} /></label>
                                </div>
                            )}
                            <button type="submit">اعمال فیلتر</button>
                        </form>

                        {isOverview && data.summary ? (
                            <>
                                <div className="intelligence-metrics-grid">
                                    <Metric title="کاربران ثبت‌شده" value={data.summary.users} note="حساب‌های فعال موجود در سامانه" icon={<Users />} tone="blue" />
                                    <Metric title="فضاهای کاری فعال" value={data.summary.workspaces} note="فضاهای بایگانی‌نشده" icon={<Layers3 />} tone="mint" />
                                    <Metric title="سازمان‌ها" value={data.summary.tenants} note="Tenantهای ثبت‌شده" icon={<Building2 />} tone="violet" />
                                    <Metric title="رویدادهای رفتاری" value={data.summary.tracked_events} note="در بازه انتخاب‌شده" icon={<Activity />} tone="amber" />
                                    <Metric title="اشتراک‌ها" value={data.summary.subscriptions} note="رکوردهای اشتراک موجود" icon={<ChartNoAxesCombined />} tone="slate" />
                                </div>
                                <div className="intelligence-panel-grid">
                                    <article className="intelligence-panel intelligence-panel--wide">
                                        <div className="intelligence-panel-heading">
                                            <div><span className="intelligence-kicker">ACTIVITY TREND</span><h3>روند فعالیت ثبت‌شده</h3></div>
                                            <span className="intelligence-panel-caption">{formatNumber(data.summary.active_users)} کاربر فعال در داده‌های ثبت‌شده</span>
                                        </div>
                                        <TrendChart points={data.trend ?? []} />
                                    </article>
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading"><div><span className="intelligence-kicker">MODULE USAGE</span><h3>ماژول‌های پرتردد</h3></div></div>
                                        <ModuleList modules={data.modules ?? []} />
                                    </article>
                                </div>
                                <div className="intelligence-panel-grid">
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading"><div><span className="intelligence-kicker">LATEST SIGNALS</span><h3>آخرین رویدادهای ثبت‌شده</h3></div></div>
                                        {(data.recent_activity ?? []).length === 0 ? (
                                            <div className="intelligence-empty-inline">رویدادی در این بازه ثبت نشده است.</div>
                                        ) : (
                                            <div className="intelligence-activity-list">
                                                {data.recent_activity?.map((item, index) => (
                                                    <div className="intelligence-activity-row" key={item.event_name + item.occurred_at + index}>
                                                        <span className="intelligence-activity-dot" />
                                                        <div><strong>{eventLabels[item.event_name] ?? item.event_name}</strong><span>{item.module ? labels[item.module] ?? item.module : 'بدون ماژول'}</span></div>
                                                        <time>{formatDateTime(item.occurred_at)}</time>
                                                    </div>
                                                ))}
                                            </div>
                                        )}
                                    </article>
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading"><div><span className="intelligence-kicker">SUBSCRIPTION HEALTH</span><h3>وضعیت اشتراک‌ها</h3></div></div>
                                        {(data.subscription_statuses ?? []).length === 0 ? (
                                            <div className="intelligence-empty-inline">داده‌ای برای وضعیت اشتراک‌ها وجود ندارد.</div>
                                        ) : (
                                            <div className="intelligence-status-list">
                                                {data.subscription_statuses?.map((item) => <div key={item.status}><span>{item.status}</span><strong>{formatNumber(item.total)}</strong></div>)}
                                            </div>
                                        )}
                                    </article>
                                </div>
                            </>
                        ) : section === 'customers' ? (
                            <>
                                <div className="intelligence-metrics-grid intelligence-metrics-grid--two">
                                    <Metric title="کل کاربران" value={data.summary?.users} note="از جدول اصلی کاربران" icon={<Users />} tone="blue" />
                                    <Metric title="کاربران دارای رویداد" value={data.summary?.tracked_users} note="فقط بر اساس رویدادهای ثبت‌شده" icon={<Activity />} tone="mint" />
                                </div>
                                <article className="intelligence-panel">
                                    <div className="intelligence-panel-heading">
                                        <div><span className="intelligence-kicker">CUSTOMER 360</span><h3>نمای حساب‌ها و فضای کاری</h3></div>
                                        <span className="intelligence-panel-caption">حداکثر ۵۰ نتیجه</span>
                                    </div>
                                    {(data.customers ?? []).length === 0 ? (
                                        <div className="intelligence-empty-inline">مشتری‌ای مطابق جست‌وجو پیدا نشد.</div>
                                    ) : (
                                        <div className="intelligence-table-wrap">
                                            <table className="intelligence-table">
                                                <thead><tr><th>مشتری</th><th>فضاها</th><th>سازمان‌ها</th><th>رویدادها</th><th>آخرین فعالیت</th></tr></thead>
                                                <tbody>
                                                    {data.customers?.map((customer) => (
                                                        <tr key={customer.id}>
                                                            <td><strong>{customer.name}</strong><span>{customer.email_hint ?? 'ایمیل ثبت نشده'}</span></td>
                                                            <td>{formatNumber(customer.workspace_count)}</td>
                                                            <td>{formatNumber(customer.tenant_count)}</td>
                                                            <td>{formatNumber(customer.event_count)}</td>
                                                            <td>{formatDate(customer.last_active_at)}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </article>
                                {data.activity_status !== 'available' ? <p className="intelligence-inline-note">اطلاعات حساب و عضویت‌ها موجود است، اما برای تحلیل تعامل هر مشتری هنوز رویداد کافی ثبت نشده است.</p> : null}
                            </>
                        ) : isBehavior && data.summary ? (
                            <>
                                <div className="intelligence-metrics-grid intelligence-metrics-grid--three">
                                    <Metric title="رویدادها" value={data.summary.events} note="در بازه انتخاب‌شده" icon={<Activity />} tone="blue" />
                                    <Metric title="کاربران فعال" value={data.summary.active_users} note="شناسه‌های کاربری یکتا" icon={<Users />} tone="mint" />
                                    <Metric title="فضاهای فعال" value={data.summary.active_workspaces} note="دارای رویداد" icon={<Layers3 />} tone="violet" />
                                </div>
                                <div className="intelligence-panel-grid">
                                    <article className="intelligence-panel intelligence-panel--wide">
                                        <div className="intelligence-panel-heading"><div><span className="intelligence-kicker">DAILY SIGNALS</span><h3>تغییرات روزانه</h3></div></div>
                                        <TrendChart points={data.trend ?? []} />
                                    </article>
                                    <article className="intelligence-panel">
                                        <div className="intelligence-panel-heading"><div><span className="intelligence-kicker">EVENT TYPES</span><h3>ترکیب رویدادها</h3></div></div>
                                        <div className="intelligence-status-list">
                                            {(data.event_breakdown ?? []).map((item) => <div key={item.event_name}><span>{eventLabels[item.event_name] ?? item.event_name}</span><strong>{formatNumber(item.total)}</strong></div>)}
                                        </div>
                                    </article>
                                </div>
                                <article className="intelligence-panel">
                                    <div className="intelligence-panel-heading"><div><span className="intelligence-kicker">MODULE DISTRIBUTION</span><h3>توزیع فعالیت در ماژول‌ها</h3></div></div>
                                    <ModuleList modules={data.modules ?? []} />
                                </article>
                            </>
                        ) : section === 'products' ? (
                            <article className="intelligence-panel">
                                <div className="intelligence-panel-heading"><div><span className="intelligence-kicker">PRODUCT ANALYTICS</span><h3>استفاده از ماژول‌ها</h3></div></div>
                                <ModuleList modules={data.modules ?? []} />
                                <p className="intelligence-inline-note">{data.measurement_note}</p>
                            </article>
                        ) : section === 'growth' ? (
                            <>
                                <div className="intelligence-metrics-grid intelligence-metrics-grid--two">
                                    <Metric title="اشتراک‌ها" value={data.summary?.subscriptions} note="رکوردهای ثبت‌شده" icon={<ChartNoAxesCombined />} tone="blue" />
                                    <Metric title="پلن‌ها" value={data.summary?.plans} note="تعریف‌شده در کاتالوگ" icon={<Layers3 />} tone="violet" />
                                </div>
                                <article className="intelligence-panel">
                                    <div className="intelligence-panel-heading"><div><span className="intelligence-kicker">SUBSCRIPTION MIX</span><h3>ترکیب وضعیت اشتراک‌ها</h3></div></div>
                                    <div className="intelligence-status-list">{(data.subscription_statuses ?? []).map((item) => <div key={item.status}><span>{item.status}</span><strong>{formatNumber(item.total)}</strong></div>)}</div>
                                    <p className="intelligence-inline-note">{data.measurement_note}</p>
                                </article>
                            </>
                        ) : section === 'privacy' ? (
                            <article className="intelligence-panel">
                                <div className="intelligence-panel-heading">
                                    <div><span className="intelligence-kicker">DATA GOVERNANCE</span><h3>سیاست نگهداری و حداقل‌سازی</h3></div>
                                    <LockKeyhole aria-hidden="true" />
                                </div>
                                <Metric title="مدت نگهداری رویدادها" value={data.retention_days} note="روز؛ پس از آن پاک‌سازی زمان‌بندی‌شده انجام می‌شود" icon={<Database />} tone="blue" />
                                <div className="intelligence-privacy-columns">
                                    <div><strong>فیلدهای مجاز ذخیره‌شده</strong><ul>{data.stored_fields?.map((field) => <li key={field}>{field}</li>)}</ul></div>
                                    <div><strong>اطلاعات خارج از دامنه</strong><ul>{data.excluded_fields?.map((field) => <li key={field}>{field}</li>)}</ul></div>
                                </div>
                                <p className="intelligence-inline-note">{data.message}</p>
                            </article>
                        ) : (
                            <EmptySection title={sectionLabel} message={data.message ?? 'این بخش تا زمان اتصال منبع داده واقعی و آزمون‌های امنیتی، فعال اعلام نمی‌شود.'} />
                        )}
                    </section>
                </div>
            </main>
        </>
    );
}
