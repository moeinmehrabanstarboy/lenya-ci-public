import { Head, Link } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { formatPersianDate } from '@/lib/persian-calendar';
import {
    Activity,
    ArrowLeft,
    ArrowUpLeft,
    Bell,
    Building2,
    BrainCircuit,
    ChartPie,
    ClipboardCheck,
    Clock3,
    CreditCard,
    Gift,
    HardDrive,
    GitBranch,
    Layers3,
    Megaphone,
    ShieldCheck,
    Users,
    UsersRound,
} from 'lucide-react';
import type { ReactNode } from 'react';

import '../../../css/admin-dashboard-experience.css';

type Overview = {
    users: { total: number; new_this_week: number };
    tenants: number;
    workspaces: {
        total: number;
        active: number;
        archived: number;
        business: number;
        personal: number;
    };
    branches: { total: number; active: number };
    platform_admins: number;
    subscriptions: {
        active: number;
        cancel_at_period_end: number;
        past_due: number;
        suspended: number;
        canceled: number;
        expired: number;
    };
    payments: {
        pending_older_than_30m: number;
        gateway_unknown_older_than_30m: number;
        vandar_withdrawals_awaiting_reconciliation: number;
        failed_last_30d: number;
        refund_review: number;
        last_paid_at: string | null;
        by_provider_currency_status: Array<{
            provider: string;
            currency: string;
            status: string;
            payment_count: number;
            total_amount_minor: string;
            total_tax_minor: string;
            latest_paid_at: string | null;
            latest_created_at: string | null;
        }>;
        unprocessed_webhook_events_older_than_15m: number;
        unprocessed_webhook_events_by_provider: Array<{
            provider: string;
            event_count: number;
        }>;
    };
    queue: {
        driver: string;
        database_queue_available: boolean;
        pending_jobs: number | null;
        pending_older_than_15m: number | null;
        reserved_jobs: number | null;
        delayed_jobs: number | null;
        failed_jobs_available: boolean;
        failed_jobs_total: number | null;
        failed_last_24h: number | null;
        last_failed_at: string | null;
    };
    storage: {
        total_used_bytes: number;
        metered_used_bytes: number;
        configured_quota_bytes: number;
        configured_tenants: number;
        unconfigured_tenants: number;
        over_quota_tenants: number;
        percent_used: number | null;
    };
    growth_retention: {
        as_of: string;
        tracking: {
            retention_days: number;
            cutoff_at: string;
            total_events: number;
            expired_events: number;
        };
        media: {
            total_assets: number;
            expired_by_policy_date: number;
        };
    };
    retention_runs: {
        tracking: {
            last_run_status: string | null;
            last_run_mode: string | null;
            last_run_started_at: string | null;
            last_run_finished_at: string | null;
            last_run_selected_count: number;
            last_run_eligible_count: number;
            last_run_affected_count: number;
            last_run_failure_type: string | null;
            is_stale: boolean;
            last_success_at: string | null;
            last_success_affected_count: number | null;
            last_failure_at: string | null;
            last_failure_type: string | null;
        };
        media: {
            last_run_status: string | null;
            last_run_mode: string | null;
            last_run_started_at: string | null;
            last_run_finished_at: string | null;
            last_run_selected_count: number;
            last_run_eligible_count: number;
            last_run_affected_count: number;
            last_run_failure_type: string | null;
            is_stale: boolean;
            last_success_at: string | null;
            last_success_affected_count: number | null;
            last_failure_at: string | null;
            last_failure_type: string | null;
        };
        intelligence: {
            last_run_status: string | null;
            last_run_mode: string | null;
            last_run_started_at: string | null;
            last_run_finished_at: string | null;
            last_run_selected_count: number;
            last_run_eligible_count: number;
            last_run_affected_count: number;
            last_run_failure_type: string | null;
            is_stale: boolean;
            last_success_at: string | null;
            last_success_affected_count: number | null;
            last_failure_at: string | null;
            last_failure_type: string | null;
        };
    };
    workspace_memberships: number;
    workspace_capacity: {
        basis: 'base_plan_entitlement';
        tenants_with_business_workspaces: number;
        tenants_with_multiple_active_subscriptions: number;
        tenants_without_active_subscription: number;
        configured_tenants: number;
        unconfigured_tenants: number;
        tenants_over_quota: number;
        total_business_workspaces: number;
        within_base_plan_capacity: number;
        over_quota_workspaces: number;
        by_plan: Record<
            string,
            {
                tenants: number;
                workspaces: number;
                within_capacity: number;
                over_quota: number;
            }
        >;
    };
};

type RecentUser = {
    id: number;
    name: string;
    email: string;
    created_at: string | null;
};

type RecentWorkspace = {
    id: number;
    name: string;
    type: string;
    tenant_name: string | null;
    created_at: string | null;
};

type Props = {
    overview: Overview;
    recentUsers: RecentUser[];
    recentWorkspaces: RecentWorkspace[];
    environment: string;
    generatedAt: string;
};

type MetricCardProps = {
    label: string;
    value: number;
    detail: string;
    icon: ReactNode;
    tone: 'blue' | 'mint' | 'violet' | 'amber' | 'slate';
};

const number = (value: number) => value.toLocaleString('fa-IR');
const gib = (bytes: number) => Math.round((bytes / 1024 ** 3) * 10) / 10;
const dateLabel = (value: string | null) => formatPersianDate(value);

function MetricCard({ label, value, detail, icon, tone }: MetricCardProps) {
    return (
        <article
            className={'admin-console-metric admin-console-metric--' + tone}
            data-dashboard-reveal
        >
            <div className="admin-console-metric-icon">{icon}</div>
            <div className="min-w-0">
                <p className="admin-console-muted">{label}</p>
                <p className="admin-console-metric-value">{number(value)}</p>
                <p className="admin-console-metric-detail">{detail}</p>
            </div>
        </article>
    );
}

function Shortcut({
    href,
    title,
    description,
    icon,
}: {
    href: string;
    title: string;
    description: string;
    icon: ReactNode;
}) {
    return (
        <Link href={href} className="admin-console-shortcut">
            <span className="admin-console-shortcut-icon">{icon}</span>
            <span className="min-w-0 flex-1">
                <strong>{title}</strong>
                <span>{description}</span>
            </span>
            <ArrowLeft aria-hidden="true" className="size-4 shrink-0" />
        </Link>
    );
}

export default function PlatformAdminDashboard({
    overview,
    recentUsers,
    recentWorkspaces,
    environment,
    generatedAt,
}: Props) {
    return (
        <>
            <Head title="مدیریت کل لنیا" />
            <main className="admin-console" dir="rtl">
                <PageContextHeader
                                    title={<>مرکز مدیریت کل لنیا</>}
                                    description={<>نمای متمرکز وضعیت پلتفرم، حساب‌ها، فضاهای کاری و
                                            ابزارهای مدیریتی؛ همه‌چیز از یک نقطه قابل پیگیری است.</>}
                                >
                                    <div className="admin-console-hero">
                <div className="admin-console-hero-copy">
                                        <span className="admin-console-eyebrow">
                                            <ShieldCheck
                                                aria-hidden="true"
                                                className="size-4"
                                            />
                                            LENYA / PLATFORM CONTROL CENTER
                                        </span>
                                        
                                        
                                        <div
                                            className="admin-console-hero-actions"
                                            data-lenya-tour-target="admin-shortcuts"
                                        >
                                            <Link
                                                href="/admin/intelligence"
                                                className="admin-console-primary-action"
                                            >
                                                ورود به مرکز هوشمندی
                                                <BrainCircuit
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                            </Link>
                                            <Link
                                                href="/admin/growth"
                                                className="admin-console-primary-action"
                                            >
                                                ورود به مرکز رشد
                                                <ArrowUpLeft
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                            </Link>
                                            <span className="admin-console-environment">
                                                <span aria-hidden="true" />
                                                محیط {environment}
                                            </span>
                                        </div>
                                    </div>
                                    <div className="admin-console-hero-mark" aria-hidden="true">
                                        <div className="admin-console-hero-orbit">
                                            <span className="admin-console-hero-orbit-core">
                                                <ShieldCheck className="size-9" />
                                            </span>
                                            <span className="admin-console-orbit-dot admin-console-orbit-dot--one" />
                                            <span className="admin-console-orbit-dot admin-console-orbit-dot--two" />
                                            <span className="admin-console-orbit-dot admin-console-orbit-dot--three" />
                                        </div>
                                        <div className="admin-console-hero-caption">
                                            <strong>LENYA</strong>
                                            <span>PLATFORM ADMIN</span>
                                        </div>
                                    </div>
                                    </div>
                                </PageContextHeader>

                <section
                    className="admin-console-section"
                    aria-labelledby="admin-overview-title"
                    data-dashboard-reveal
                    data-lenya-tour-target="admin-overview"
                >
                    <div className="admin-console-section-heading">
                        <div>
                            <span className="admin-console-section-kicker">
                                LIVE OVERVIEW
                            </span>
                            <h2 id="admin-overview-title">وضعیت کلی پلتفرم</h2>
                        </div>
                        <span className="admin-console-updated">
                            <Activity aria-hidden="true" className="size-4" />
                            به‌روزرسانی {dateLabel(generatedAt)}
                        </span>
                    </div>

                    <div className="admin-console-metrics">
                        <MetricCard
                            label="حساب‌های کاربری"
                            value={overview.users.total}
                            detail={
                                '+' +
                                number(overview.users.new_this_week) +
                                ' حساب جدید در این هفته'
                            }
                            icon={<Users aria-hidden="true" />}
                            tone="blue"
                        />
                        <MetricCard
                            label="حساب‌های سازمانی"
                            value={overview.tenants}
                            detail="مستقل از عضویت فضای کاری"
                            icon={<Building2 aria-hidden="true" />}
                            tone="violet"
                        />
                        <MetricCard
                            label="فضاهای کاری"
                            value={overview.workspaces.total}
                            detail={
                                number(overview.workspaces.active) +
                                ' فضای فعال'
                            }
                            icon={<Layers3 aria-hidden="true" />}
                            tone="mint"
                        />
                        <MetricCard
                            label="فضاهای آرشیوشده"
                            value={overview.workspaces.archived}
                            detail="در شمار ظرفیت مصرف‌شده باقی می‌مانند"
                            icon={<Layers3 aria-hidden="true" />}
                            tone="slate"
                        />
                        <MetricCard
                            label="شعب ثبت‌شده"
                            value={overview.branches.total}
                            detail={
                                number(overview.branches.active) + ' شعبه فعال'
                            }
                            icon={<GitBranch aria-hidden="true" />}
                            tone="amber"
                        />
                        <MetricCard
                            label="مدیران پلتفرم"
                            value={overview.platform_admins}
                            detail={
                                number(overview.workspaces.business) +
                                ' کسب‌وکار · ' +
                                number(overview.workspaces.personal) +
                                ' فضای شخصی'
                            }
                            icon={<ShieldCheck aria-hidden="true" />}
                            tone="slate"
                        />
                        <MetricCard
                            label="اشتراک‌های فعال"
                            value={overview.subscriptions.active}
                            detail={
                                number(overview.subscriptions.past_due) +
                                ' در انتظار پرداخت · ' +
                                number(overview.subscriptions.suspended) +
                                ' معلق'
                            }
                            icon={<CreditCard aria-hidden="true" />}
                            tone="blue"
                        />
                        <MetricCard
                            label="پرداخت‌های معطل"
                            value={overview.payments.pending_older_than_30m}
                            detail="پرداخت‌های pending با بیش از ۳۰ دقیقه عمر"
                            icon={<CreditCard aria-hidden="true" />}
                            tone="amber"
                        />
                        <MetricCard
                            label="نتیجه نامشخص درگاه"
                            value={
                                overview.payments.gateway_unknown_older_than_30m
                            }
                            detail="درخواست‌هایی که پاسخ نهایی درگاه برای آن‌ها تأیید نشده است"
                            icon={<Activity aria-hidden="true" />}
                            tone="amber"
                        />
                        <MetricCard
                            label="برداشت وندار در انتظار تطبیق"
                            value={
                                overview.payments
                                    .vandar_withdrawals_awaiting_reconciliation
                            }
                            detail="برداشت‌های دارای شناسه یا درخواست لغو حل‌نشده"
                            icon={<CreditCard aria-hidden="true" />}
                            tone="amber"
                        />
                        <MetricCard
                            label="پرداخت‌های ناموفق ۳۰ روز"
                            value={overview.payments.failed_last_30d}
                            detail="براساس آخرین تغییر وضعیت سند پرداخت"
                            icon={<Activity aria-hidden="true" />}
                            tone="slate"
                        />
                        <MetricCard
                            label="رکورد Webhook بدون نشانگر"
                            value={
                                overview.payments
                                    .unprocessed_webhook_events_older_than_15m
                            }
                            detail={
                                overview.payments.unprocessed_webhook_events_by_provider
                                    .map(
                                        (item) =>
                                            item.provider.toUpperCase() +
                                            ': ' +
                                            number(item.event_count),
                                    )
                                    .join(' · ') ||
                                'رکورد پردازش‌نشده‌ای وجود ندارد'
                            }
                            icon={<Activity aria-hidden="true" />}
                            tone="amber"
                        />
                        <MetricCard
                            label="بازپرداخت نیازمند بررسی"
                            value={overview.payments.refund_review}
                            detail={
                                overview.payments.last_paid_at
                                    ? 'آخرین پرداخت موفق ' +
                                      dateLabel(overview.payments.last_paid_at)
                                    : 'هنوز پرداخت موفقی ثبت نشده است'
                            }
                            icon={<CreditCard aria-hidden="true" />}
                            tone="violet"
                        />
                        {overview.queue.database_queue_available && (
                            <>
                                <MetricCard
                                    label="کارهای آماده اجرا"
                                    value={overview.queue.pending_jobs ?? 0}
                                    detail={
                                        number(
                                            overview.queue
                                                .pending_older_than_15m ?? 0,
                                        ) + ' مورد با بیش از ۱۵ دقیقه انتظار'
                                    }
                                    icon={<Activity aria-hidden="true" />}
                                    tone="amber"
                                />
                                <MetricCard
                                    label="کارهای رزروشده"
                                    value={overview.queue.reserved_jobs ?? 0}
                                    detail="در اختیار Worker؛ شامل زمان اجرای جاری"
                                    icon={<Clock3 aria-hidden="true" />}
                                    tone="blue"
                                />
                                <MetricCard
                                    label="کارهای زمان‌بندی‌شده برای Retry"
                                    value={overview.queue.delayed_jobs ?? 0}
                                    detail="تا زمان available_at در صف اجرا نمی‌شوند"
                                    icon={<Clock3 aria-hidden="true" />}
                                    tone="slate"
                                />
                            </>
                        )}
                        {!overview.queue.database_queue_available && (
                            <article
                                className="admin-console-metric admin-console-metric--slate"
                                data-dashboard-reveal
                            >
                                <div className="admin-console-metric-icon">
                                    <Activity aria-hidden="true" />
                                </div>
                                <div className="min-w-0">
                                    <p className="admin-console-muted">
                                        وضعیت صف اجرا
                                    </p>
                                    <p className="admin-console-metric-value">
                                        —
                                    </p>
                                    <p className="admin-console-metric-detail">
                                        درایور {overview.queue.driver} است؛
                                        شمارش صف پایگاه‌داده برای این درایور قابل
                                        ارائه نیست.
                                    </p>
                                </div>
                            </article>
                        )}
                        {overview.queue.failed_jobs_available ? (
                            <MetricCard
                                label="کارهای پس‌زمینه ناموفق"
                                value={overview.queue.failed_jobs_total ?? 0}
                                detail={
                                    number(
                                        overview.queue.failed_last_24h ?? 0,
                                    ) +
                                    ' شکست در ۲۴ ساعت اخیر' +
                                    (overview.queue.last_failed_at
                                        ? ' · آخرین مورد ' +
                                          dateLabel(
                                              overview.queue.last_failed_at,
                                          )
                                        : '')
                                }
                                icon={<Activity aria-hidden="true" />}
                                tone="violet"
                            />
                        ) : (
                            <article
                                className="admin-console-metric admin-console-metric--slate"
                                data-dashboard-reveal
                            >
                                <div className="admin-console-metric-icon">
                                    <Activity aria-hidden="true" />
                                </div>
                                <div className="min-w-0">
                                    <p className="admin-console-muted">
                                        کارهای پس‌زمینه ناموفق
                                    </p>
                                    <p className="admin-console-metric-value">
                                        —
                                    </p>
                                    <p className="admin-console-metric-detail">
                                        منبع شمارش کارهای ناموفق در دسترس نیست؛
                                        مقدار صفر فرض نشده است.
                                    </p>
                                </div>
                            </article>
                        )}
                        <MetricCard
                            label="مصرف ذخیره‌سازی سهمیه‌دار"
                            value={gib(overview.storage.metered_used_bytes)}
                            detail={
                                number(
                                    gib(
                                        overview.storage.configured_quota_bytes,
                                    ),
                                ) +
                                ' گیگابایت ظرفیت · ' +
                                number(overview.storage.over_quota_tenants) +
                                ' حساب بالاتر از سهمیه'
                            }
                            icon={<HardDrive aria-hidden="true" />}
                            tone="violet"
                        />
                        <MetricCard
                            label="عضویت فعال در فضاها"
                            value={overview.workspace_memberships}
                            detail="مجموع عضویت‌های فعال در Workspaceها"
                            icon={<UsersRound aria-hidden="true" />}
                            tone="mint"
                        />
                        <MetricCard
                            label="سازمان‌های دارای اشتراک فعال تکراری"
                            value={
                                overview.workspace_capacity
                                    .tenants_with_multiple_active_subscriptions
                            }
                            detail="نیازمند بازبینی وضعیت اشتراک؛ در ظرفیت فقط یک‌بار محاسبه می‌شوند"
                            icon={<CreditCard aria-hidden="true" />}
                            tone="amber"
                        />
                        <MetricCard
                            label="فضاهای بالاتر از سهمیه پایه"
                            value={
                                overview.workspace_capacity
                                    .over_quota_workspaces
                            }
                            detail={
                                number(
                                    overview.workspace_capacity
                                        .tenants_over_quota,
                                ) + ' حساب سازمانی نیازمند بازبینی ظرفیت'
                            }
                            icon={<Layers3 aria-hidden="true" />}
                            tone="amber"
                        />
                        <MetricCard
                            label="رویدادهای قدیمی Growth"
                            value={
                                overview.growth_retention.tracking
                                    .expired_events
                            }
                            detail={
                                'از ' +
                                number(
                                    overview.growth_retention.tracking
                                        .total_events,
                                ) +
                                ' رویداد · نگهداری ' +
                                number(
                                    overview.growth_retention.tracking
                                        .retention_days,
                                ) +
                                ' روز' +
                                ' · ' +
                                (overview.retention_runs.tracking
                                    .last_run_status === 'succeeded'
                                    ? 'آخرین اجرا موفق'
                                    : overview.retention_runs.tracking
                                            .last_run_status === 'failed'
                                      ? 'آخرین اجرا ناموفق'
                                      : overview.retention_runs.tracking
                                              .last_run_status === 'running'
                                        ? 'اجرا در حال انجام'
                                        : 'هنوز اجرایی ثبت نشده') +
                                (overview.retention_runs.tracking.is_stale
                                    ? ' · هشدار: اجرای قبلی بیش از ۳۰ دقیقه بدون heartbeat مانده'
                                    : '') +
                                (overview.retention_runs.tracking
                                    .last_run_finished_at
                                    ? ' · ' +
                                      new Date(
                                          overview.retention_runs.tracking
                                              .last_run_finished_at,
                                      ).toLocaleString('fa-IR')
                                    : '') +
                                ' · بررسی‌شده: ' +
                                number(
                                    overview.retention_runs.tracking
                                        .last_run_selected_count,
                                ) +
                                ' · واجد شرایط: ' +
                                number(
                                    overview.retention_runs.tracking
                                        .last_run_eligible_count,
                                ) +
                                ' · تغییر یافته: ' +
                                number(
                                    overview.retention_runs.tracking
                                        .last_run_affected_count,
                                ) +
                                ' · آخرین موفقیت: ' +
                                (overview.retention_runs.tracking
                                    .last_success_at
                                    ? new Date(
                                          overview.retention_runs.tracking
                                              .last_success_at,
                                      ).toLocaleString('fa-IR')
                                    : 'ثبت نشده') +
                                (overview.retention_runs.tracking
                                    .last_failure_type
                                    ? ' · آخرین خطا: ' +
                                      overview.retention_runs.tracking
                                          .last_failure_type +
                                      (overview.retention_runs.tracking
                                          .last_failure_at
                                          ? ' · ' +
                                            new Date(
                                                overview.retention_runs.tracking
                                                    .last_failure_at,
                                            ).toLocaleString('fa-IR')
                                          : '')
                                    : '')
                            }
                            icon={<Activity aria-hidden="true" />}
                            tone="slate"
                        />
                        <MetricCard
                            label="رسانه‌های گذشته از مهلت نگهداری"
                            value={
                                overview.growth_retention.media
                                    .expired_by_policy_date
                            }
                            detail={
                                'از ' +
                                number(
                                    overview.growth_retention.media
                                        .total_assets,
                                ) +
                                ' دارایی ثبت‌شده · ممکن است ارجاع منتشرشده داشته باشند' +
                                ' · ' +
                                (overview.retention_runs.media
                                    .last_run_status === 'succeeded'
                                    ? 'آخرین اجرا موفق'
                                    : overview.retention_runs.media
                                            .last_run_status === 'failed'
                                      ? 'آخرین اجرا ناموفق'
                                      : overview.retention_runs.media
                                              .last_run_status === 'running'
                                        ? 'اجرا در حال انجام'
                                        : 'هنوز اجرایی ثبت نشده') +
                                (overview.retention_runs.media.is_stale
                                    ? ' · هشدار: اجرای قبلی بیش از ۳۰ دقیقه بدون heartbeat مانده'
                                    : '') +
                                (overview.retention_runs.media
                                    .last_run_finished_at
                                    ? ' · ' +
                                      new Date(
                                          overview.retention_runs.media
                                              .last_run_finished_at,
                                      ).toLocaleString('fa-IR')
                                    : '') +
                                ' · بررسی‌شده: ' +
                                number(
                                    overview.retention_runs.media
                                        .last_run_selected_count,
                                ) +
                                ' · واجد شرایط: ' +
                                number(
                                    overview.retention_runs.media
                                        .last_run_eligible_count,
                                ) +
                                ' · تغییر یافته: ' +
                                number(
                                    overview.retention_runs.media
                                        .last_run_affected_count,
                                ) +
                                ' · آخرین موفقیت: ' +
                                (overview.retention_runs.media.last_success_at
                                    ? new Date(
                                          overview.retention_runs.media
                                              .last_success_at,
                                      ).toLocaleString('fa-IR')
                                    : 'ثبت نشده') +
                                (overview.retention_runs.media.last_failure_type
                                    ? ' · آخرین خطا: ' +
                                      overview.retention_runs.media
                                          .last_failure_type +
                                      (overview.retention_runs.media
                                          .last_failure_at
                                          ? ' · ' +
                                            new Date(
                                                overview.retention_runs.media
                                                    .last_failure_at,
                                            ).toLocaleString('fa-IR')
                                          : '')
                                    : '')
                            }
                            icon={<HardDrive aria-hidden="true" />}
                            tone="amber"
                        />
                        <MetricCard
                            label="رویدادهای Intelligence پاک‌سازی‌شده"
                            value={
                                overview.retention_runs.intelligence
                                    .last_run_affected_count
                            }
                            detail={
                                (overview.retention_runs.intelligence
                                    .last_run_status === 'succeeded'
                                    ? 'آخرین اجرا موفق'
                                    : overview.retention_runs.intelligence
                                            .last_run_status === 'failed'
                                      ? 'آخرین اجرا ناموفق'
                                      : overview.retention_runs.intelligence
                                              .last_run_status === 'running'
                                        ? 'اجرا در حال انجام'
                                        : 'هنوز اجرایی ثبت نشده') +
                                (overview.retention_runs.intelligence.is_stale
                                    ? ' · هشدار: heartbeat اجرا بیش از ۳۰ دقیقه به‌روز نشده'
                                    : '') +
                                ' · بررسی‌شده: ' +
                                number(
                                    overview.retention_runs.intelligence
                                        .last_run_selected_count,
                                ) +
                                ' · واجد شرایط: ' +
                                number(
                                    overview.retention_runs.intelligence
                                        .last_run_eligible_count,
                                ) +
                                ' · آخرین موفقیت: ' +
                                (overview.retention_runs.intelligence
                                    .last_success_at
                                    ? new Date(
                                          overview.retention_runs.intelligence
                                              .last_success_at,
                                      ).toLocaleString('fa-IR')
                                    : 'ثبت نشده') +
                                (overview.retention_runs.intelligence
                                    .last_failure_type
                                    ? ' · آخرین خطا: ' +
                                      overview.retention_runs.intelligence
                                          .last_failure_type
                                    : '')
                            }
                            icon={<BrainCircuit aria-hidden="true" />}
                            tone="slate"
                        />
                    </div>
                    {!overview.queue.database_queue_available && (
                        <p className="admin-console-muted" role="status">
                            پایش صف در دسترس نیست؛ درایور فعلی «
                            {overview.queue.driver}» است یا اتصال/جدول صف قابل
                            خواندن نیست. مقدار صفر به‌عنوان سلامت صف تفسیر نشود.
                        </p>
                    )}
                    {!overview.queue.failed_jobs_available && (
                        <p className="admin-console-muted" role="status">
                            شمارنده کارهای ناموفق صف در دسترس نیست؛ جدول یا
                            درایور ثبت شکست‌ها قابل خواندن نیست.
                        </p>
                    )}
                </section>

                {overview.payments.by_provider_currency_status.length > 0 && (
                    <section
                        className="admin-console-panel admin-console-section"
                        aria-labelledby="admin-payment-health-title"
                        data-dashboard-reveal
                    >
                        <div className="admin-console-panel-heading">
                            <div>
                                <span className="admin-console-section-kicker">
                                    BILLING OPERATIONS
                                </span>
                                <h2 id="admin-payment-health-title">
                                    سلامت چرخه پرداخت اشتراک
                                </h2>
                            </div>
                            <span className="admin-console-panel-count">
                                تجمیعی و تفکیک‌شده بر اساس ارز
                            </span>
                        </div>
                        <div className="admin-console-workspaces">
                            {overview.payments.by_provider_currency_status.map(
                                (item) => (
                                    <article
                                        className="admin-console-workspace-row"
                                        key={
                                            item.provider +
                                            '-' +
                                            item.currency +
                                            '-' +
                                            item.status
                                        }
                                    >
                                        <span className="admin-console-workspace-icon">
                                            <CreditCard aria-hidden="true" />
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <strong>
                                                {item.provider.toUpperCase()} ·{' '}
                                                {item.currency} ·{' '}
                                                {item.status === 'paid'
                                                    ? 'موفق'
                                                    : item.status === 'pending'
                                                      ? 'در انتظار'
                                                      : item.status === 'failed'
                                                        ? 'ناموفق'
                                                        : item.status ===
                                                            'refund_pending'
                                                          ? 'بازپرداخت در انتظار'
                                                          : item.status ===
                                                              'refund_failed'
                                                            ? 'بازپرداخت نیازمند بررسی'
                                                            : item.status ===
                                                                'gateway_unknown'
                                                              ? 'نتیجه نامشخص درگاه'
                                                              : item.status ===
                                                                  'canceled'
                                                                ? 'لغو شده'
                                                                : item.status ===
                                                                    'refunded'
                                                                  ? 'مسترد شده'
                                                                  : item.status ===
                                                                      'expired'
                                                                    ? 'منقضی'
                                                                    : item.status}
                                            </strong>
                                            <span>
                                                {number(item.payment_count)} سند
                                                · مبلغ ثبت‌شده:{' '}
                                                {item.total_amount_minor} واحد
                                                خرد · مالیات:{' '}
                                                {item.total_tax_minor} واحد خرد
                                            </span>
                                        </span>
                                        <span className="admin-console-workspace-type">
                                            {item.latest_paid_at
                                                ? 'آخرین پرداخت ' +
                                                  dateLabel(item.latest_paid_at)
                                                : item.latest_created_at
                                                  ? 'آخرین ثبت ' +
                                                    dateLabel(
                                                        item.latest_created_at,
                                                    )
                                                  : 'بدون زمان'}
                                        </span>
                                    </article>
                                ),
                            )}
                        </div>
                    </section>
                )}

                {Object.keys(overview.workspace_capacity.by_plan).length >
                    0 && (
                    <section
                        className="admin-console-panel admin-console-section"
                        aria-labelledby="admin-workspace-capacity-title"
                        data-dashboard-reveal
                    >
                        <div className="admin-console-panel-heading">
                            <div>
                                <span className="admin-console-section-kicker">
                                    WORKSPACE CAPACITY
                                </span>
                                <h2 id="admin-workspace-capacity-title">
                                    مصرف فضای کسب‌وکار به تفکیک پلن
                                </h2>
                            </div>
                            <span className="admin-console-panel-count">
                                {number(
                                    overview.workspace_capacity
                                        .total_business_workspaces,
                                )}{' '}
                                فضا
                            </span>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            {Object.entries(
                                overview.workspace_capacity.by_plan,
                            ).map(([planCode, metrics]) => (
                                <article
                                    key={planCode}
                                    className="rounded-xl border bg-card p-4"
                                >
                                    <h3 className="font-semibold">
                                        {(
                                            {
                                                personal: 'شخصی',
                                                business: 'کسب‌وکار',
                                                start: 'شروع',
                                                growth: 'توسعه',
                                                growth_3: 'توسعه سه',
                                                professional: 'حرفه‌ای',
                                                enterprise: 'سازمانی',
                                            } as Record<string, string>
                                        )[planCode] ?? planCode}
                                    </h3>
                                    <p className="mt-2 text-sm text-muted-foreground">
                                        {number(metrics.tenants)} حساب ·{' '}
                                        {number(metrics.workspaces)} فضای
                                        کسب‌وکار
                                    </p>
                                    <div className="mt-3 flex items-center justify-between gap-3 text-xs">
                                        <span className="text-muted-foreground">
                                            در ظرفیت پایه
                                        </span>
                                        <strong className="tabular-nums">
                                            {number(metrics.within_capacity)}
                                        </strong>
                                    </div>
                                    <div className="mt-2 flex items-center justify-between gap-3 text-xs">
                                        <span className="text-muted-foreground">
                                            بالاتر از ظرفیت
                                        </span>
                                        <strong className="tabular-nums">
                                            {number(metrics.over_quota)}
                                        </strong>
                                    </div>
                                </article>
                            ))}
                        </div>
                        <p className="mt-3 text-xs leading-6 text-muted-foreground">
                            این گزارش بر مبنای سهمیه تعریف‌شده روی پلن پایه است؛
                            هدیه‌های موقت اشتراک در این محاسبه منظور نشده‌اند و
                            این عدد جایگزین کنترل دسترسی زنده Workspace نیست.
                            {overview.workspace_capacity.unconfigured_tenants >
                            0
                                ? ' سهمیه ' +
                                  number(
                                      overview.workspace_capacity
                                          .unconfigured_tenants,
                                  ) +
                                  ' حساب نیازمند تکمیل تنظیمات پلن است.'
                                : ''}
                            {overview.workspace_capacity
                                .tenants_without_active_subscription > 0
                                ? ' ' +
                                  number(
                                      overview.workspace_capacity
                                          .tenants_without_active_subscription,
                                  ) +
                                  ' حساب Workspace کسب‌وکاری بدون اشتراک مؤثر دارد.'
                                : ''}
                        </p>
                    </section>
                )}

                <div
                    className="admin-console-content-grid"
                    data-dashboard-reveal
                >
                    <section
                        className="admin-console-panel"
                        aria-labelledby="admin-users-title"
                        data-lenya-tour-target="admin-users"
                    >
                        <div className="admin-console-panel-heading">
                            <div>
                                <span className="admin-console-section-kicker">
                                    LATEST ACCOUNTS
                                </span>
                                <h2 id="admin-users-title">حساب‌های تازه‌وارد</h2>
                            </div>
                            <span className="admin-console-panel-count">
                                {number(recentUsers.length)} حساب
                            </span>
                        </div>
                        {recentUsers.length === 0 ? (
                            <p className="admin-console-empty">
                                هنوز حسابی ثبت نشده است.
                            </p>
                        ) : (
                            <div className="admin-console-list">
                                {recentUsers.map((user) => (
                                    <div
                                        className="admin-console-user-row"
                                        key={user.id}
                                    >
                                        <span className="admin-console-avatar">
                                            {user.name.slice(0, 1)}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <strong>{user.name}</strong>
                                            <span>{user.email}</span>
                                        </span>
                                        <time
                                            dateTime={
                                                user.created_at ?? undefined
                                            }
                                        >
                                            {dateLabel(user.created_at)}
                                        </time>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>

                    <section
                        className="admin-console-panel"
                        aria-labelledby="admin-shortcuts-title"
                    >
                        <div className="admin-console-panel-heading">
                            <div>
                                <span className="admin-console-section-kicker">
                                    CONTROL TOOLS
                                </span>
                                <h2 id="admin-shortcuts-title">
                                    دسترسی سریع مدیریتی
                                </h2>
                            </div>
                            <span className="admin-console-panel-count">
                                مرکز فرمان
                            </span>
                        </div>
                        <div className="admin-console-shortcuts">
                            <Shortcut
                                href="/admin/account-deletion-requests"
                                title="درخواست‌های حذف حساب"
                                description="بررسی دستی درخواست‌ها و حفظ سوابق مشترک"
                                icon={<ClipboardCheck aria-hidden="true" />}
                            />
                            <Shortcut
                                href="/admin/growth"
                                title="مرکز رشد"
                                description="شاخص‌ها، جذب و تبدیل مشتری"
                                icon={<ChartPie aria-hidden="true" />}
                            />
                            <Shortcut
                                href="/admin/growth/plans"
                                title="پلن‌ها و ظرفیت"
                                description="مدیریت کاتالوگ پلن‌ها و سهمیه‌ها"
                                icon={<Layers3 aria-hidden="true" />}
                            />
                            <Shortcut
                                href="/admin/growth/announcements"
                                title="اطلاعیه‌های سراسری"
                                description="انتشار و پیگیری اعلان‌های پلتفرم"
                                icon={<Bell aria-hidden="true" />}
                            />
                            <Shortcut
                                href="/admin/growth/missions"
                                title="مأموریت‌ها و پاداش‌ها"
                                description="مدیریت مأموریت‌ها و درخواست‌های کاربران"
                                icon={<Gift aria-hidden="true" />}
                            />
                            <Shortcut
                                href="/admin/growth/leads"
                                title="سرنخ‌ها"
                                description="پیگیری سرنخ‌های ورودی پلتفرم"
                                icon={<Megaphone aria-hidden="true" />}
                            />
                        </div>
                    </section>
                </div>

                <section
                    className="admin-console-panel"
                    aria-labelledby="admin-workspaces-title"
                    data-dashboard-reveal
                >
                    <div className="admin-console-panel-heading">
                        <div>
                            <span className="admin-console-section-kicker">
                                WORKSPACE ACTIVITY
                            </span>
                            <h2 id="admin-workspaces-title">
                                فضاهای کاری اخیر
                            </h2>
                        </div>
                        <span className="admin-console-panel-count">
                            {number(overview.workspaces.total)} فضای کاری
                        </span>
                    </div>
                    {recentWorkspaces.length === 0 ? (
                        <p className="admin-console-empty">
                            هنوز فضای کاری ثبت نشده است.
                        </p>
                    ) : (
                        <div className="admin-console-workspaces">
                            {recentWorkspaces.map((workspace) => (
                                <article
                                    className="admin-console-workspace-row"
                                    key={workspace.id}
                                >
                                    <span className="admin-console-workspace-icon">
                                        {workspace.type === 'business' ? (
                                            <Building2 aria-hidden="true" />
                                        ) : (
                                            <Users aria-hidden="true" />
                                        )}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <strong>{workspace.name}</strong>
                                        <span>
                                            {workspace.tenant_name ??
                                                (workspace.type === 'business'
                                                    ? 'فضای کسب‌وکار'
                                                    : 'فضای شخصی')}
                                        </span>
                                    </span>
                                    <span className="admin-console-workspace-type">
                                        {workspace.type === 'business'
                                            ? 'کسب‌وکار'
                                            : 'شخصی'}
                                    </span>
                                </article>
                            ))}
                        </div>
                    )}
                </section>
            </main>
        </>
    );
}
