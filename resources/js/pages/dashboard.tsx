import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { ArrowLeft, Building2, CircleUserRound, Plus, Store } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import WorkspaceCard from '@/components/workspaces/core/WorkspaceCard';
import WorkspaceEmptyState from '@/components/workspaces/core/WorkspaceEmptyState';
import WorkspaceQuotaNotice from '@/components/workspaces/core/WorkspaceQuotaNotice';
import WorkspaceOwnershipRequests from '@/components/workspaces/core/WorkspaceOwnershipRequests';
import WorkspaceTenantSwitcher from '@/components/workspaces/core/WorkspaceTenantSwitcher';
import type { Tenancy, WorkspaceSummary } from '@/types';

type DashboardProps = { tenancy: Tenancy };

function StatCard({ title, value, icon }: { title: string; value: number; icon: ReactNode }) {
    return (
        <Card>
            <CardContent className="flex items-center gap-4 p-5">
                <div className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">{icon}</div>
                <div>
                    <p className="text-sm text-muted-foreground">{title}</p>
                    <p className="mt-1 text-2xl font-bold tabular-nums">{value.toLocaleString('fa-IR')}</p>
                </div>
            </CardContent>
        </Card>
    );
}

function WorkspaceGroup({ title, description, workspaces }: { title: string; description: string; workspaces: WorkspaceSummary[] }) {
    return (
        <section className="space-y-4">
            <div>
                <h2 className="text-lg font-semibold">{title}</h2>
                <p className="mt-1 text-sm text-muted-foreground">{description}</p>
            </div>
            {workspaces.length === 0 ? (
                <div className="rounded-xl border border-dashed p-5 text-sm text-muted-foreground">
                    هنوز {title.toLocaleLowerCase('fa-IR')} ثبت نشده است.
                </div>
            ) : (
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {workspaces.map((workspace) => <WorkspaceCard key={workspace.id} workspace={workspace} />)}
                </div>
            )}
        </section>
    );
}

export default function Dashboard() {
    const { tenancy } = usePage<DashboardProps>().props;
    const workspaces = tenancy.workspaces ?? [];
    const subscription = tenancy.subscription;
    const quota = subscription?.businessWorkspace;
    const personal = workspaces.filter((workspace) => workspace.type === 'personal');
    const business = workspaces.filter((workspace) => workspace.type === 'business');
    const totalBranches = business.reduce((total, workspace) => total + workspace.branches_count, 0);
    const canCreate = quota?.canCreate ?? false;

    return (
        <>
            <Head title="داشبورد" />
            <main dir="rtl" className="space-y-8 p-4 sm:p-6 lg:p-8">
                <header className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <p className="text-sm font-medium text-primary">فضای مدیریت لنیا</p>
                        <h1 className="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">داشبورد شما</h1>
                        <p className="mt-2 text-sm leading-6 text-muted-foreground">نمای کلی فضاهای شخصی و کسب‌وکارها، همراه با دسترسی سریع به تنظیمات.</p>
                    </div>
                    <div className="w-full rounded-xl border bg-card p-4 sm:w-auto sm:min-w-64">
                        <WorkspaceTenantSwitcher currentTenant={tenancy.currentTenant} tenants={tenancy.tenants ?? []} />
                        <div className="mt-4 border-t pt-3">
                            <p className="text-xs text-muted-foreground">وضعیت اشتراک فعال</p>
                            <p className="mt-1 text-sm font-semibold">{subscription ? 'پلن ' + subscription.plan.name + ' · وضعیت ' + subscription.status : 'اطلاعات اشتراک در دسترس نیست'}</p>
                            <Link href="/plans" className="mt-2 inline-flex items-center gap-1 text-sm text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                                مشاهده پلن‌ها<ArrowLeft aria-hidden="true" className="size-4" />
                            </Link>
                        </div>
                    </div>
                </header>

                <section aria-label="خلاصه فضاهای کاری" className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard title="کل فضاهای کاری" value={workspaces.length} icon={<Building2 aria-hidden="true" className="size-5" />} />
                    <StatCard title="فضاهای شخصی" value={personal.length} icon={<CircleUserRound aria-hidden="true" className="size-5" />} />
                    <StatCard title="کسب‌وکارها" value={business.length} icon={<Store aria-hidden="true" className="size-5" />} />
                    <StatCard title="مجموع شعب" value={totalBranches} icon={<Building2 aria-hidden="true" className="size-5" />} />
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
                    <WorkspaceEmptyState
                        title="هنوز فضای کاری ندارید"
                        description={canCreate ? 'برای شروع، اولین فضای کسب‌وکار خود را بسازید. اطلاعات سازمان و شعب بعداً از بخش تنظیمات قابل مدیریت هستند.' : 'برای آشنایی با امکان ایجاد فضای کسب‌وکار، پلن‌های موجود را بررسی کنید.'}
                        actionHref={canCreate ? '/workspaces/business' : '/plans'}
                        actionLabel={canCreate ? 'ایجاد اولین کسب‌وکار' : 'مشاهده پلن‌ها'}
                    />
                ) : (
                    <div className="space-y-8">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 className="text-xl font-bold">فضاهای کاری شما</h2>
                                <p className="mt-1 text-sm text-muted-foreground">برای مدیریت هر فضا، کارت مربوط به آن را انتخاب کنید.</p>
                            </div>
                            <Button asChild>
                                <Link href={canCreate ? '/workspaces/business' : '/plans'}>
                                    <Plus aria-hidden="true" className="ml-2 size-4" />
                                    {canCreate ? 'ایجاد کسب‌وکار' : 'بررسی پلن‌ها'}
                                </Link>
                            </Button>
                        </div>
                        <WorkspaceGroup title="فضاهای شخصی" description="فضاهای اختصاصی مدیریت امور شخصی." workspaces={personal} />
                        <WorkspaceGroup title="فضاهای کسب‌وکار" description="سازمان‌ها و شعبی که در حساب شما ثبت شده‌اند." workspaces={business} />
                    </div>
                )}
            </main>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'داشبورد' }],
};
