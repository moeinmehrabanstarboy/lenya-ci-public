import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import {
    Activity,
    Archive,
    ArrowLeft,
    Building2,
    CircleUserRound,
    Plus,
    ShieldCheck,
    Sparkles,
    Store,
    Wallet,
    Workflow,
} from 'lucide-react';

import '../../css/dashboard-experience.css';

import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import WorkspaceCard from '@/components/workspaces/core/WorkspaceCard';
import WorkspaceEmptyState from '@/components/workspaces/core/WorkspaceEmptyState';
import WorkspaceQuotaNotice from '@/components/workspaces/core/WorkspaceQuotaNotice';
import WorkspaceOwnershipRequests from '@/components/workspaces/core/WorkspaceOwnershipRequests';
import WorkspaceTenantSwitcher from '@/components/workspaces/core/WorkspaceTenantSwitcher';
import type { Tenancy, WorkspaceSummary } from '@/types';

type DashboardProps = { tenancy: Tenancy };
type WorkspaceFilter = 'all' | 'personal' | 'business';

function StatCard({
    title,
    value,
    icon,
    caption,
}: {
    title: string;
    value: number;
    icon: ReactNode;
    caption: string;
}) {
    return (
        <Card className="dashboard-stat-card" data-dashboard-reveal>
            <CardContent className="flex items-center gap-4 p-5 sm:p-5">
                <div className="dashboard-stat-icon">{icon}</div>
                <div className="min-w-0">
                    <p className="text-sm text-muted-foreground">{title}</p>
                    <p className="mt-1 text-2xl font-black tracking-tight tabular-nums">
                        {value.toLocaleString('fa-IR')}
                    </p>
                    <p className="mt-1 text-[11px] text-muted-foreground">
                        {caption}
                    </p>
                </div>
            </CardContent>
        </Card>
    );
}

function WorkspaceGroup({
    title,
    description,
    workspaces,
    kind,
}: {
    title: string;
    description: string;
    workspaces: WorkspaceSummary[];
    kind: 'personal' | 'business' | 'archived';
}) {
    return (
        <section
            className="dashboard-workspace-section is-dashboard-visible space-y-4"
            data-dashboard-reveal
            aria-labelledby={kind + '-workspaces-title'}
        >
            <div className="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <div className="flex items-center gap-2">
                        <span className="dashboard-section-marker">
                            {kind === 'personal' ? (
                                <CircleUserRound
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            ) : kind === 'business' ? (
                                <Store aria-hidden="true" className="size-4" />
                            ) : (
                                <Archive
                                    aria-hidden="true"
                                    className="size-4"
                                />
                            )}
                        </span>
                        <h2
                            id={kind + '-workspaces-title'}
                            className="text-lg font-black tracking-tight"
                        >
                            {title}
                        </h2>
                    </div>
                    <p className="mt-2 text-sm text-muted-foreground">
                        {description}
                    </p>
                </div>
                <span className="dashboard-count-pill">
                    {workspaces.length.toLocaleString('fa-IR')} فضا
                </span>
            </div>

            {totalWorkspaceCount === 0 ? (
                <div className="dashboard-group-empty">
                    <p className="text-sm text-muted-foreground">
                        هنوز {title.toLocaleLowerCase('fa-IR')} ثبت نشده است.
                    </p>
                </div>
            ) : (
                <div className="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
                    {workspaces.map((workspace) => (
                        <div
                            className="dashboard-workspace-card"
                            key={workspace.id}
                        >
                            <WorkspaceCard workspace={workspace} />
                        </div>
                    ))}
                </div>
            )}
        </section>
    );
}

function DashboardHero({
    tenancy,
    canCreate,
}: {
    tenancy: Tenancy;
    canCreate: boolean;
}) {
    const activeWorkspace = tenancy.currentWorkspace;
    const activeTenant = tenancy.currentTenant;

    return (
        <section
            className="dashboard-hero"
            aria-labelledby="dashboard-title"
            data-dashboard-reveal
        >
            <div className="dashboard-hero-noise" aria-hidden="true" />
            <div
                className="dashboard-hero-glow dashboard-hero-glow-one"
                aria-hidden="true"
            />
            <div
                className="dashboard-hero-glow dashboard-hero-glow-two"
                aria-hidden="true"
            />

            <div className="dashboard-hero-grid">
                <div className="dashboard-hero-copy">
                    <span className="dashboard-hero-eyebrow">
                        <Sparkles aria-hidden="true" className="size-3.5" />
                        مرکز فرمان فضای کاری لنیا
                    </span>
                    <p className="dashboard-hero-overline">
                        WORKSPACE CONTROL CENTER
                    </p>
                    <h1 id="dashboard-title">
                        همه‌چیز از اینجا،
                        <span>در جریان است.</span>
                    </h1>
                    <p className="dashboard-hero-description">
                        از فضای شخصی تا کسب‌وکارها؛ فضاها، شعب و مسیرهای
                        مدیریتی‌ات را در یک نمای روشن دنبال کن و مستقیم به کاری
                        که نیاز داری برو.
                    </p>

                    <div className="dashboard-hero-actions">
                        <Button asChild className="dashboard-primary-action">
                            <Link
                                href={
                                    canCreate
                                        ? '/workspaces/business'
                                        : '/plans'
                                }
                            >
                                <Plus
                                    aria-hidden="true"
                                    className="ml-2 size-4"
                                />
                                {canCreate
                                    ? 'ایجاد فضای کسب‌وکار'
                                    : 'بررسی پلن‌ها'}
                                <ArrowLeft
                                    aria-hidden="true"
                                    className="mr-2 size-4"
                                />
                            </Link>
                        </Button>
                        <Button
                            asChild
                            variant="outline"
                            className="dashboard-secondary-action"
                        >
                            <Link href="#workspaces">مشاهده فضاهای من</Link>
                        </Button>
                    </div>

                    <div className="dashboard-hero-context" aria-live="polite">
                        <span
                            className="dashboard-context-dot"
                            aria-hidden="true"
                        />
                        <span>
                            {activeWorkspace
                                ? 'فضای فعال: ' + activeWorkspace.name
                                : activeTenant
                                  ? 'فضای حساب: ' + activeTenant.name
                                  : 'هنوز فضای حساب فعالی انتخاب نشده است'}
                        </span>
                    </div>
                </div>

                <div className="dashboard-network-scene" aria-hidden="true">
                    <svg
                        className="dashboard-network-lines"
                        viewBox="0 0 560 440"
                        fill="none"
                    >
                        <defs>
                            <linearGradient
                                id="dashboard-flow-line"
                                x1="30"
                                y1="30"
                                x2="530"
                                y2="410"
                                gradientUnits="userSpaceOnUse"
                            >
                                <stop stopColor="#B9F2C5" stopOpacity=".08" />
                                <stop
                                    offset=".5"
                                    stopColor="#A7E9B5"
                                    stopOpacity=".75"
                                />
                                <stop
                                    offset="1"
                                    stopColor="#B9F2C5"
                                    stopOpacity=".08"
                                />
                            </linearGradient>
                        </defs>
                        <path
                            d="M280 220 90 83M280 220 280 42M280 220 470 83M280 220 90 357M280 220 280 398M280 220 470 357"
                            stroke="url(#dashboard-flow-line)"
                            strokeWidth="1.7"
                            strokeDasharray="5 8"
                            className="dashboard-network-dash"
                        />
                        <circle
                            cx="280"
                            cy="220"
                            r="118"
                            stroke="#A8E8B6"
                            strokeOpacity=".22"
                        />
                        <circle
                            cx="280"
                            cy="220"
                            r="158"
                            stroke="#A8E8B6"
                            strokeOpacity=".12"
                            strokeDasharray="3 9"
                        />
                    </svg>

                    <div className="dashboard-network-core">
                        <span className="dashboard-network-core-orbit" />
                        <span className="dashboard-network-core-mark">ل</span>
                        <strong>لنیا</strong>
                        <small>فضای کاری یکپارچه</small>
                    </div>

                    <div className="dashboard-network-node dashboard-network-node-top-right">
                        <span>◈</span>
                        <strong>امور مالی</strong>
                    </div>
                    <div className="dashboard-network-node dashboard-network-node-top-center">
                        <span>▥</span>
                        <strong>گزارش‌ها</strong>
                    </div>
                    <div className="dashboard-network-node dashboard-network-node-top-left">
                        <span>▦</span>
                        <strong>عملیات</strong>
                    </div>
                    <div className="dashboard-network-node dashboard-network-node-bottom-right">
                        <span>♧</span>
                        <strong>اعضا و نقش‌ها</strong>
                    </div>
                    <div className="dashboard-network-node dashboard-network-node-bottom-center">
                        <span>⌂</span>
                        <strong>فضاها و شعب</strong>
                    </div>
                    <div className="dashboard-network-node dashboard-network-node-bottom-left">
                        <span>▤</span>
                        <strong>موجودی</strong>
                    </div>
                </div>
            </div>

            <div className="dashboard-hero-footer">
                <div>
                    <span>فضای حساب</span>
                    <strong>{activeTenant?.name ?? 'انتخاب نشده'}</strong>
                </div>
                <div>
                    <span>فضای کاری فعال</span>
                    <strong>{activeWorkspace?.name ?? 'انتخاب نشده'}</strong>
                </div>
                <div>
                    <span>پلن فعلی</span>
                    <strong>
                        {tenancy.subscription?.plan.name ??
                            'اطلاعات در دسترس نیست'}
                    </strong>
                </div>
            </div>
        </section>
    );
}

export default function Dashboard() {
    const { tenancy } = usePage<DashboardProps>().props;
    const [workspaceFilter, setWorkspaceFilter] =
        useState<WorkspaceFilter>('all');

    const workspaces = tenancy.workspaces ?? [];
    const archivedWorkspaces = tenancy.archivedWorkspaces ?? [];
    const subscription = tenancy.subscription;
    const quota = subscription?.businessWorkspace;
    const personal = useMemo(
        () => tenancy.personalWorkspace
            ? [tenancy.personalWorkspace]
            : workspaces.filter((workspace) => workspace.type === 'personal'),
        [tenancy.personalWorkspace, workspaces],
    );
    const business = useMemo(
        () => workspaces.filter((workspace) => workspace.type === 'business'),
        [workspaces],
    );
    const totalBranches = business.reduce(
        (total, workspace) => total + workspace.branches_count,
        0,
    );
    const totalWorkspaceCount = personal.length + business.length;
    const canCreate = quota?.canCreate ?? false;

    useEffect(() => {
        const elements = Array.from(
            document.querySelectorAll<HTMLElement>('[data-dashboard-reveal]'),
        );
        const motionPreference = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        );

        const showAll = () => {
            elements.forEach((element) => {
                element.classList.add('is-dashboard-visible');
            });
        };

        if (motionPreference.matches || !('IntersectionObserver' in window)) {
            showAll();
            return;
        }

        document.documentElement.classList.add('dashboard-motion-ready');

        const observer = new IntersectionObserver(
            (entries, currentObserver) => {
                entries.forEach((entry) => {
                    if (!entry.isIntersecting) return;

                    entry.target.classList.add('is-dashboard-visible');
                    currentObserver.unobserve(entry.target);
                });
            },
            {
                threshold: 0.1,
                rootMargin: '0px 0px -32px 0px',
            },
        );

        elements.forEach((element, index) => {
            element.style.setProperty(
                '--dashboard-reveal-delay',
                String((index % 4) * 65) + 'ms',
            );
            observer.observe(element);
        });

        const handleMotionChange = (event: MediaQueryListEvent) => {
            if (!event.matches) return;

            document.documentElement.classList.remove('dashboard-motion-ready');
            observer.disconnect();
            showAll();
        };

        motionPreference.addEventListener?.('change', handleMotionChange);

        return () => {
            observer.disconnect();
            motionPreference.removeEventListener?.(
                'change',
                handleMotionChange,
            );
            document.documentElement.classList.remove('dashboard-motion-ready');
        };
    }, []);

    const visibleGroups = useMemo(
        () => ({
            // The authenticated user's own personal workspace is a permanent
            // entry point and is never hidden by business-family filters.
            personal: true,
            business:
                workspaceFilter === 'all' || workspaceFilter === 'business',
        }),
        [workspaceFilter],
    );

    const filterOptions: {
        value: WorkspaceFilter;
        label: string;
        count: number;
    }[] = [
        { value: 'all', label: 'همه فضاها', count: totalWorkspaceCount },
        { value: 'personal', label: 'شخصی', count: personal.length },
        { value: 'business', label: 'کسب‌وکار', count: business.length },
    ];

    return (
        <>
            <Head title="خانه Lenya" />
            <main
                dir="rtl"
                className="dashboard-experience space-y-8 p-4 sm:p-6 lg:p-8"
            >
                <DashboardHero tenancy={tenancy} canCreate={canCreate} />

                <section
                    className="dashboard-account-bar"
                    aria-label="تنظیمات فضای حساب و اشتراک"
                    data-dashboard-reveal
                >
                    <div className="dashboard-account-switcher">
                        <div className="dashboard-account-icon">
                            <Building2 aria-hidden="true" className="size-5" />
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="dashboard-account-label">
                                حساب انتخاب‌شده
                            </p>
                            <WorkspaceTenantSwitcher
                                currentTenant={tenancy.currentTenant}
                                tenants={tenancy.tenants ?? []}
                            />
                        </div>
                    </div>

                    <div className="dashboard-plan-summary">
                        <div className="dashboard-plan-icon">
                            <Wallet aria-hidden="true" className="size-5" />
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="dashboard-account-label">
                                وضعیت اشتراک فعال
                            </p>
                            <p className="mt-1 truncate text-sm font-bold">
                                {subscription
                                    ? 'پلن ' +
                                      subscription.plan.name +
                                      ' · وضعیت ' +
                                      subscription.status
                                    : 'اطلاعات اشتراک در دسترس نیست'}
                            </p>
                        </div>
                        <Link href="/plans" className="dashboard-plan-link">
                            پلن‌ها{' '}
                            <ArrowLeft aria-hidden="true" className="size-4" />
                        </Link>
                    </div>
                </section>

                <section
                    aria-label="خلاصه فضاهای کاری"
                    className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
                >
                    <StatCard
                        title="فضاهای کاری فعال"
                        value={totalWorkspaceCount}
                        caption="فضاهای قابل استفاده در حساب"
                        icon={
                            <Building2 aria-hidden="true" className="size-5" />
                        }
                    />
                    <StatCard
                        title="فضاهای شخصی"
                        value={personal.length}
                        caption="مدیریت امور شخصی"
                        icon={
                            <CircleUserRound
                                aria-hidden="true"
                                className="size-5"
                            />
                        }
                    />
                    <StatCard
                        title="کسب‌وکارها"
                        value={business.length}
                        caption="فضاهای سازمانی"
                        icon={<Store aria-hidden="true" className="size-5" />}
                    />
                    <StatCard
                        title="مجموع شعب"
                        value={totalBranches}
                        caption="شعب ثبت‌شده در فضاها"
                        icon={
                            <Activity aria-hidden="true" className="size-5" />
                        }
                    />
                </section>

                <WorkspaceQuotaNotice
                    planName={subscription?.plan.name}
                    used={quota?.used ?? business.length}
                    limit={quota?.limit ?? null}
                    canCreate={canCreate}
                    mode={quota?.mode ?? 'none'}
                />

                <WorkspaceOwnershipRequests
                    transfers={tenancy.pendingOwnershipTransfers ?? []}
                    currentTenantId={tenancy.currentTenant?.id ?? null}
                />

                {workspaces.length === 0 ? (
                    <section id="workspaces" data-dashboard-reveal>
                        <WorkspaceEmptyState
                            title="هنوز فضای کاری فعالی ندارید"
                            description={
                                archivedWorkspaces.length > 0
                                    ? 'فضاهای بایگانی‌شده در بخش جداگانه بایگانی در دسترس هستند و در صورت داشتن مجوز می‌توانید آن‌ها را بازیابی کنید.'
                                    : canCreate
                                      ? 'برای شروع، اولین فضای کسب‌وکار خود را بسازید. اطلاعات سازمان و شعب بعداً از بخش تنظیمات قابل مدیریت هستند.'
                                      : 'برای آشنایی با امکان ایجاد فضای کسب‌وکار، پلن‌های موجود را بررسی کنید.'
                            }
                            actionHref={
                                canCreate ? '/workspaces/business' : '/plans'
                            }
                            actionLabel={
                                canCreate
                                    ? 'ایجاد اولین کسب‌وکار'
                                    : 'مشاهده پلن‌ها'
                            }
                        />
                    </section>
                ) : (
                    <section
                        id="workspaces"
                        className="dashboard-workspaces space-y-7"
                        aria-labelledby="workspaces-heading"
                    >
                        <div
                            className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
                            data-dashboard-reveal
                        >
                            <div>
                                <span className="dashboard-section-kicker">
                                    <Workflow
                                        aria-hidden="true"
                                        className="size-3.5"
                                    />
                                    WORKSPACE OVERVIEW
                                </span>
                                <h2
                                    id="workspaces-heading"
                                    className="mt-2 text-2xl font-black tracking-tight"
                                >
                                    فضاهای کاری شما
                                </h2>
                                <p className="mt-2 text-sm leading-7 text-muted-foreground">
                                    فضای موردنظرت را انتخاب کن تا به ابزارها و
                                    بخش‌های مجاز همان فضا دسترسی پیدا کنی.
                                </p>
                            </div>
                            <div
                                className="flex flex-wrap gap-2"
                                role="group"
                                aria-label="فیلتر فضاهای کاری"
                            >
                                {filterOptions.map((option) => (
                                    <button
                                        key={option.value}
                                        type="button"
                                        className="dashboard-filter-button"
                                        aria-pressed={
                                            workspaceFilter === option.value
                                        }
                                        onClick={() =>
                                            setWorkspaceFilter(option.value)
                                        }
                                    >
                                        {option.label}
                                        <span>
                                            {option.count.toLocaleString(
                                                'fa-IR',
                                            )}
                                        </span>
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="space-y-8">
                            {visibleGroups.personal && (
                                <WorkspaceGroup
                                    kind="personal"
                                    title="فضاهای شخصی"
                                    description="فضاهای اختصاصی مدیریت امور شخصی."
                                    workspaces={personal}
                                />
                            )}
                            {visibleGroups.business && (
                                <WorkspaceGroup
                                    kind="business"
                                    title="فضاهای کسب‌وکار"
                                    description="سازمان‌ها و شعبی که در حساب شما ثبت شده‌اند."
                                    workspaces={business}
                                />
                            )}
                        </div>
                    </section>
                )}

                {archivedWorkspaces.length > 0 && (
                    <WorkspaceGroup
                        kind="archived"
                        title="بایگانی فضاهای کاری"
                        description={
                            'این فضاها از فهرست فعال خارج شده‌اند. فقط مالک هر فضای کاری امکان بازیابی آن را دارد.'
                        }
                        workspaces={archivedWorkspaces}
                    />
                )}

                <section
                    className="dashboard-security-note"
                    data-dashboard-reveal
                >
                    <span className="dashboard-security-icon">
                        <ShieldCheck aria-hidden="true" className="size-5" />
                    </span>
                    <div>
                        <h2>هر فضا، محدوده و دسترسی مشخص خودش را دارد.</h2>
                        <p>
                            مسیرهای مالی، عملیاتی و مدیریتی هر فضای کاری بر اساس
                            دسترسی‌هایی نمایش داده می‌شوند که سرور برای همان فضا
                            تعیین کرده است. تغییر فضای حساب و فضای کاری نیز از
                            مسیرهای فعلی سیستم انجام می‌شود.
                        </p>
                    </div>
                </section>
            </main>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'خانه Lenya' }],
};
