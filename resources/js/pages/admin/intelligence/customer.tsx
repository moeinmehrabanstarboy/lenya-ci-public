import { Head, Link, usePage } from '@inertiajs/react';
import {
    formatLocaleDate,
    formatLocaleDateTime,
    localeDirection,
    normalizeLocale,
    translate,
} from '@/lib/locale';
import { useMemo, type ReactNode } from 'react';
import {
    Activity,
    ArrowRight,
    Building2,
    CalendarDays,
    Clock3,
    Layers3,
    LockKeyhole,
    ShieldCheck,
    Store,
} from 'lucide-react';

import '../../../../css/lenya-intelligence.css';

type Subscription = {
    tenant_id: number;
    tenant_name: string;
    tenant_role: string;
    plan_code: string | null;
    plan_name: string | null;
    status: string | null;
    starts_at: string | null;
    ends_at: string | null;
    cancel_at_period_end: boolean;
};

type Workspace = {
    id: number;
    tenant_name: string;
    name: string;
    type: 'personal' | 'business';
    tenant_role: string;
    workspace_role: string;
    profile_name: string | null;
    profile_family: string | null;
    business_type: string | null;
    industry_type: string | null;
    contracting_type: string | null;
    active_branches: number;
    profile_modules: string[];
    licensed_modules: string[] | null;
};

type ActivityItem = {
    event_name: string;
    module: string | null;
    feature_key: string | null;
    occurred_at: string;
};

type FeatureUsageItem = {
    feature_key: string;
    label: string;
    module: string;
    uses: number;
    first_used_at: string | null;
    last_used_at: string | null;
    status: 'used' | 'not_observed';
};

type UnknownFeatureItem = {
    feature_key: string;
    module: string | null;
    uses: number;
    first_used_at: string;
    last_used_at: string;
};

type Props = {
    data: {
        user: {
            id: number;
            name: string;
            email_hint: string | null;
            created_at: string;
            is_platform_admin: boolean;
        };
        summary: {
            tenants: number;
            workspaces: number;
            active_branches: number;
            tracked_events: number;
            last_active_at: string | null;
        };
        subscriptions: Subscription[];
        workspaces: Workspace[];
        recent_activity: ActivityItem[];
        analytics_consent: boolean;
        feature_usage_status: 'partial' | 'consent_required';
        feature_usage_summary: {
            total_recorded_uses: number;
            known_feature_uses: number;
            observed_features: number;
            catalog_features: number;
            unregistered_features: number;
            most_used_feature_key: string | null;
        };
        feature_usage: FeatureUsageItem[];
        unknown_features: UnknownFeatureItem[];
    };
    generatedAt: string;
};

const number = (value: number, locale: string) =>
    new Intl.NumberFormat(locale === 'fa' ? 'fa-IR' : locale).format(value);

const eventLabels: Record<string, string> = {
    'user.registered': 'ثبت‌نام حساب',
    'workspace.created': 'ایجاد فضای کاری',
    'module.viewed': 'بازدید ماژول',
    'feature.used': 'استفاده از قابلیت',
};

const moduleLabels: Record<string, string> = {
    auth: 'احراز هویت',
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

const roleLabels: Record<string, string> = {
    owner: 'مالک',
    admin: 'مدیر',
    manager: 'مدیر فضای کاری',
    member: 'عضو',
    employee: 'کارمند',
};

const subscriptionLabels: Record<string, string> = {
    active: 'فعال',
    canceled: 'لغوشده',
    expired: 'منقضی',
    past_due: 'دارای بدهی',
    suspended: 'متوقف',
};

function Metric({
    title,
    value,
    note,
    icon,
    locale,
}: {
    title: string;
    value: number;
    note: string;
    icon: ReactNode;
    locale: string;
}) {
    return (
        <article className="intelligence-metric">
            <span className="intelligence-metric-icon">{icon}</span>
            <div className="min-w-0">
                <p className="intelligence-muted">{title}</p>
                <p className="intelligence-metric-value">{number(value, locale)}</p>
                <p className="intelligence-metric-note">{note}</p>
            </div>
        </article>
    );
}

function ChipList({
    values,
    empty,
}: {
    values: string[] | null;
    empty: string;
}) {
    if (values === null) {
        return <p className="intelligence-inline-note">{empty}</p>;
    }

    if (values.length === 0) {
        return (
            <p className="intelligence-inline-note">
                موردی در منبع داده ثبت نشده است.
            </p>
        );
    }

    return (
        <div className="intelligence-profile-chips">
            {values.map((value) => (
                <span key={value}>{value}</span>
            ))}
        </div>
    );
}

export default function IntelligenceCustomerProfile({
    data,
    generatedAt,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const date = (value: string | null) =>
        value
            ? formatLocaleDate(value, locale)
            : translate(locale, 'adminIntelligence.customer.notAvailable');
    const dateTime = (value: string | null) =>
        value
            ? formatLocaleDateTime(value, locale) ||
              translate(locale, 'adminIntelligence.customer.notAvailable')
            : translate(locale, 'adminIntelligence.customer.notAvailable');
    const formattedRecentActivity = useMemo(
        () =>
            data.recent_activity.map((event) => ({
                ...event,
                date: dateTime(event.occurred_at),
            })),
        [data.recent_activity, locale],
    );

    return (
        <>
            <Head title={data.user.name + ' · ' + translate(locale, 'adminIntelligence.customer.pageTitle')} />
            <main className="lenya-intelligence" dir={localeDirection(locale)} lang={locale}>
                <header className="intelligence-hero">
                    <div className="intelligence-hero-copy">
                        <span className="intelligence-eyebrow">
                            <ShieldCheck aria-hidden="true" />
                            {translate(locale, 'adminIntelligence.customer.eyebrow')}
                        </span>
                        <h1>{data.user.name}</h1>
                        <p>
                            {translate(locale, 'adminIntelligence.customer.description')}
                        </p>
                        <div className="intelligence-hero-meta">
                            <span>
                                <ShieldCheck aria-hidden="true" />
                                {data.user.is_platform_admin
                                    ? 'مدیر پلتفرم'
                                    : 'حساب کاربری'}
                            </span>
                            <span>
                                <CalendarDays aria-hidden="true" />
                                عضویت از {date(data.user.created_at)}
                            </span>
                            <span>
                                <Clock3 aria-hidden="true" />
                                گزارش {date(generatedAt)}
                            </span>
                        </div>
                        <div className="intelligence-profile-actions">
                            <Link
                                href="/admin/intelligence/customers"
                                className="intelligence-profile-back"
                            >
                                <ArrowRight aria-hidden="true" />
                                بازگشت به فهرست مشتریان
                            </Link>
                            <span className="intelligence-profile-email">
                                {data.user.email_hint ?? 'ایمیل ثبت نشده'}
                            </span>
                        </div>
                    </div>
                    <div className="intelligence-hero-art" aria-hidden="true">
                        <div className="intelligence-orbit intelligence-orbit--one" />
                        <div className="intelligence-orbit intelligence-orbit--two" />
                        <span className="intelligence-orbit-core">
                            <ShieldCheck />
                        </span>
                    </div>
                </header>

                <div className="intelligence-metrics-grid">
                    <Metric
                        title="عضویت سازمانی"
                        value={data.summary.tenants}
                        note="Tenantهای دارای عضویت فعال"
                        icon={<Building2 />}
                        locale={locale}
                    />
                    <Metric
                        title="فضاهای کاری"
                        value={data.summary.workspaces}
                        note="فضاهای قابل‌دسترسی و بایگانی‌نشده"
                        icon={<Layers3 />}
                        locale={locale}
                    />
                    <Metric
                        title="شعب فعال"
                        value={data.summary.active_branches}
                        note="در فضاهای کاری قابل‌دسترسی"
                        icon={<Store />}
                        locale={locale}
                    />
                    <Metric
                        title="تعاملات ثبت‌شده"
                        value={data.summary.tracked_events}
                        note="فقط رویدادهای ساختاریافته"
                        icon={<Activity />}
                        locale={locale}
                    />
                </div>

                <div className="intelligence-panel-grid">
                    <section className="intelligence-panel">
                        <div className="intelligence-panel-heading">
                            <div>
                                <span className="intelligence-kicker">
                                    TENANT & SUBSCRIPTION
                                </span>
                                <h3>سازمان‌ها و اشتراک‌های متصل</h3>
                            </div>
                        </div>
                        {data.subscriptions.length === 0 ? (
                            <div className="intelligence-empty-inline">
                                عضویت سازمانی فعالی برای این حساب ثبت نشده است.
                            </div>
                        ) : (
                            <div className="intelligence-profile-stack">
                                {data.subscriptions.map((item) => (
                                    <article
                                        className="intelligence-profile-item"
                                        key={item.tenant_id}
                                    >
                                        <div className="intelligence-profile-item-heading">
                                            <div>
                                                <strong>
                                                    {item.tenant_name}
                                                </strong>
                                                <span>
                                                    نقش:{' '}
                                                    {roleLabels[
                                                        item.tenant_role
                                                    ] ?? item.tenant_role}
                                                </span>
                                            </div>
                                            <span className="intelligence-profile-state">
                                                {item.status
                                                    ? (subscriptionLabels[
                                                          item.status
                                                      ] ?? item.status)
                                                    : 'اشتراک ثبت نشده'}
                                            </span>
                                        </div>
                                        <div className="intelligence-profile-facts">
                                            <span>
                                                پلن:{' '}
                                                {item.plan_name ?? 'تعریف نشده'}
                                            </span>
                                            <span>
                                                شروع: {date(item.starts_at)}
                                            </span>
                                            <span>
                                                پایان: {date(item.ends_at)}
                                            </span>
                                            {item.cancel_at_period_end ? (
                                                <span>
                                                    تمدید بعدی متوقف شده است
                                                </span>
                                            ) : null}
                                        </div>
                                    </article>
                                ))}
                            </div>
                        )}
                    </section>

                    <section className="intelligence-panel">
                        <div className="intelligence-panel-heading">
                            <div>
                                <span className="intelligence-kicker">
                                    ACCOUNT ACTIVITY
                                </span>
                                <h3>آخرین تعاملات ثبت‌شده</h3>
                            </div>
                            <span className="intelligence-panel-caption">
                                {data.summary.last_active_at
                                    ? date(data.summary.last_active_at)
                                    : 'بدون رویداد'}
                            </span>
                        </div>
                        {formattedRecentActivity.length === 0 ? (
                            <div className="intelligence-empty-inline">
                                هنوز رویداد محصولی برای این حساب ثبت نشده است.
                            </div>
                        ) : (
                            <div className="intelligence-activity-list">
                                {formattedRecentActivity.map((event, index) => (
                                    <div
                                        className="intelligence-activity-row"
                                        key={
                                            event.event_name +
                                            event.occurred_at +
                                            index
                                        }
                                    >
                                        <span className="intelligence-activity-dot" />
                                        <div>
                                            <strong>
                                                {eventLabels[
                                                    event.event_name
                                                ] ?? event.event_name}
                                            </strong>
                                            <span>
                                                {event.feature_key ??
                                                    (event.module
                                                        ? (moduleLabels[
                                                              event.module
                                                          ] ?? event.module)
                                                        : 'بدون ماژول')}
                                            </span>
                                        </div>
                                        <time>{event.date}</time>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                </div>

                <section className="intelligence-panel">
                    <div className="intelligence-panel-heading">
                        <div>
                            <span className="intelligence-kicker">
                                {translate(locale, 'adminIntelligence.customer.featureKicker')}
                            </span>
                            <h3>{translate(locale, 'adminIntelligence.customer.featureAdoption')}</h3>
                        </div>
                        <span className="intelligence-panel-caption">
                            {data.analytics_consent
                                ? number(data.feature_usage_summary.total_recorded_uses, locale) +
                                  ' استفاده ثبت‌شده'
                                : translate(locale, 'adminIntelligence.customer.analyticsDisabled')}
                        </span>
                    </div>

                    {!data.analytics_consent ? (
                        <div className="intelligence-empty-inline">
                            {translate(locale, 'adminIntelligence.customer.consentRequired')}
                        </div>
                    ) : (
                        <>
                            <div className="intelligence-feature-summary">
                                <article>
                                    <strong>
                                        {number(data.feature_usage_summary.observed_features, locale)}
                                    </strong>
                                    <span>{translate(locale, 'adminIntelligence.customer.featuresWithEvents')}</span>
                                </article>
                                <article>
                                    <strong>
                                        {number(data.feature_usage_summary.catalog_features, locale)}
                                    </strong>
                                    <span>{translate(locale, 'adminIntelligence.customer.trackedFeatures')}</span>
                                </article>
                                <article>
                                    <strong>
                                        {number(data.feature_usage_summary.unregistered_features, locale)}
                                    </strong>
                                    <span>{translate(locale, 'adminIntelligence.customer.unknownFeatureKeys')}</span>
                                </article>
                            </div>

                            <p className="intelligence-inline-note">
                                {translate(locale, 'adminIntelligence.customer.partialCoverage')}
                            </p>

                            <div className="intelligence-table-wrap mt-3">
                                <table className="intelligence-table">
                                    <caption className="sr-only">
                                        {translate(locale, 'adminIntelligence.customer.tableCaption')}
                                    </caption>
                                    <thead>
                                        <tr>
                                            <th scope="col">{translate(locale, 'adminIntelligence.customer.feature')}</th>
                                            <th scope="col">{translate(locale, 'adminIntelligence.customer.section')}</th>
                                            <th scope="col">{translate(locale, 'adminIntelligence.customer.usageCount')}</th>
                                            <th scope="col">{translate(locale, 'adminIntelligence.customer.firstUse')}</th>
                                            <th scope="col">{translate(locale, 'adminIntelligence.customer.lastUse')}</th>
                                            <th scope="col">{translate(locale, 'adminIntelligence.customer.dataStatus')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {data.feature_usage.map((feature) => (
                                            <tr key={feature.feature_key}>
                                                <td>
                                                    <strong>{feature.label}</strong>
                                                    <span dir="ltr">
                                                        {feature.feature_key}
                                                    </span>
                                                </td>
                                                <td>
                                                    {moduleLabels[feature.module] ??
                                                        feature.module}
                                                </td>
                                                <td>{number(feature.uses, locale)}</td>
                                                <td>
                                                    {feature.first_used_at
                                                        ? dateTime(feature.first_used_at)
                                                        : '—'}
                                                </td>
                                                <td>
                                                    {feature.last_used_at
                                                        ? dateTime(feature.last_used_at)
                                                        : '—'}
                                                </td>
                                                <td>
                                                    <span className="intelligence-profile-state">
                                                        {feature.status === 'used'
                                                            ? translate(locale, 'adminIntelligence.customer.usageRecorded')
                                                            : translate(locale, 'adminIntelligence.customer.noFeatureEvent')}
                                                    </span>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {data.unknown_features.length > 0 ? (
                                <div className="intelligence-feature-unknown">
                                    <strong>{translate(locale, 'adminIntelligence.customer.unregisteredFeatures')}</strong>
                                    <ul>
                                        {data.unknown_features.map((feature) => (
                                            <li key={feature.feature_key}>
                                                <code>{feature.feature_key}</code>
                                                <span>
                                                    {number(feature.uses, locale)} بار · اولین بار:{' '}
                                                    {dateTime(feature.first_used_at)}{' '}
                                                    · آخرین بار:{' '}
                                                    {dateTime(feature.last_used_at)}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            ) : null}
                        </>
                    )}
                </section>

                <section className="intelligence-panel">
                    <div className="intelligence-panel-heading">
                        <div>
                            <span className="intelligence-kicker">
                                WORKSPACE PROFILE
                            </span>
                            <h3>فضاها، پروفایل کسب‌وکار و مجوز ماژول‌ها</h3>
                        </div>
                        <span className="intelligence-panel-caption">
                            {number(data.workspaces.length, locale)} فضای کاری
                        </span>
                    </div>
                    {data.workspaces.length === 0 ? (
                        <div className="intelligence-empty-inline">
                            فضای کاری فعالی با عضویت معتبر برای این حساب یافت
                            نشد.
                        </div>
                    ) : (
                        <div className="intelligence-profile-workspaces">
                            {data.workspaces.map((workspace) => (
                                <article
                                    className="intelligence-profile-workspace"
                                    key={workspace.id}
                                >
                                    <div className="intelligence-profile-item-heading">
                                        <div>
                                            <strong>{workspace.name}</strong>
                                            <span>
                                                {workspace.tenant_name} ·{' '}
                                                {workspace.type === 'personal'
                                                    ? 'فضای شخصی'
                                                    : 'فضای کسب‌وکاری'}
                                            </span>
                                        </div>
                                        <span className="intelligence-profile-state">
                                            {roleLabels[
                                                workspace.workspace_role
                                            ] ?? workspace.workspace_role}
                                        </span>
                                    </div>
                                    <div className="intelligence-profile-facts">
                                        <span>
                                            پروفایل:{' '}
                                            {workspace.profile_name ??
                                                'تعریف نشده'}
                                        </span>
                                        <span>
                                            نقش سازمانی:{' '}
                                            {roleLabels[
                                                workspace.tenant_role
                                            ] ?? workspace.tenant_role}
                                        </span>
                                        <span>
                                            شعب فعال:{' '}
                                            {number(workspace.active_branches, locale)}
                                        </span>
                                    </div>
                                    <div className="intelligence-profile-module-groups">
                                        <div>
                                            <strong>
                                                ماژول‌های پایه پروفایل
                                            </strong>
                                            <ChipList
                                                values={
                                                    workspace.profile_modules
                                                }
                                                empty="پروفایل استانداردی برای این فضا ثبت نشده است."
                                            />
                                        </div>
                                        <div>
                                            <strong>
                                                ماژول‌های مجاز در پلن
                                            </strong>
                                            <ChipList
                                                values={
                                                    workspace.licensed_modules
                                                }
                                                empty="فهرست مجوز ماژول‌ها در پلن متصل ثبت نشده است؛ فعال بودن آن‌ها استنباط نمی‌شود."
                                            />
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}
                </section>

                <p className="intelligence-profile-privacy">
                    <LockKeyhole aria-hidden="true" />
                    این نمای مدیریتی فقط از عضویت‌ها و رویدادهای مجاز استفاده
                    می‌کند؛ متن مکالمات شعله، رمزها، اطلاعات پرداخت و پرونده‌های
                    خصوصی کارکنان در آن نمایش داده نمی‌شود.
                </p>
            </main>
        </>
    );
}
