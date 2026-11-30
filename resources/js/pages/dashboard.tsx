import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    Building2,
    ChevronLeft,
    CircleUserRound,
    Plus,
    Store,
    Users,
    Wallet,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

import type { Tenancy, WorkspaceSummary } from '@/types';

type DashboardProps = {
    tenancy: Tenancy;
};

function WorkspaceCard({ workspace }: { workspace: WorkspaceSummary }) {
    const isPersonal = workspace.type === 'personal';

    return (
        <Card className="transition-shadow hover:shadow-md">
            <CardHeader>
                <div className="flex items-start justify-between gap-3">
                    <div className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        {isPersonal ? (
                            <CircleUserRound className="size-5" />
                        ) : (
                            <Store className="size-5" />
                        )}
                    </div>

                    <span className="rounded-full bg-muted px-3 py-1 text-xs text-muted-foreground">
                        {isPersonal ? 'شخصی' : 'کسب‌وکار'}
                    </span>
                </div>

                <CardTitle className="mt-3">{workspace.name}</CardTitle>

                <CardDescription>
                    {isPersonal
                        ? 'مدیریت امور مالی و حسابداری شخصی'
                        : (workspace.organization?.name ??
                          'فضای مدیریت کسب‌وکار')}
                </CardDescription>
            </CardHeader>

            <CardContent className="space-y-4">
                <Button asChild variant="outline" className="w-full">
                    <Link href={'/workspaces/' + workspace.id + '/financial-accounts'}>
                        حساب‌های مالی
                        <Wallet className="mr-2 size-4" />
                    </Link>
                </Button>

                {!isPersonal && (
                    <div className="text-sm text-muted-foreground">
                        تعداد شعب: {workspace.branches_count}
                    </div>
                )}

                {isPersonal ? (
                    <Button variant="outline" className="w-full" disabled>
                        ورود به فضای کاری
                        <ChevronLeft className="mr-2 size-4" />
                    </Button>
                ) : (
                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
                        <Button asChild variant="outline" className="w-full">
                            <Link href={`/workspaces/${workspace.id}/branches`}>
                                مدیریت شعب
                                <ChevronLeft className="mr-2 size-4" />
                            </Link>
                        </Button>
                        <Button asChild variant="outline" className="w-full">
                            <Link href={`/workspaces/${workspace.id}/organization`}>
                                مدیریت سازمان
                                <ChevronLeft className="mr-2 size-4" />
                            </Link>
                        </Button>
                        <Button asChild variant="outline" className="w-full">
                            <Link href={`/workspaces/${workspace.id}/members`}>
                                مدیریت اعضا
                                <Users className="mr-2 size-4" />
                            </Link>
                        </Button>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function StatCard({
    title,
    value,
    icon,
}: {
    title: string;
    value: number;
    icon: ReactNode;
}) {
    return (
        <Card>
            <CardContent className="flex items-center gap-4 p-5">
                <div className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                    {icon}
                </div>

                <div>
                    <p className="text-sm text-muted-foreground">{title}</p>
                    <p className="mt-1 text-2xl font-bold">{value}</p>
                </div>
            </CardContent>
        </Card>
    );
}

export default function Dashboard() {
    const { tenancy } = usePage<DashboardProps>().props;

    const workspaces = tenancy.workspaces ?? [];
    const canCreateBusinessWorkspace =
        tenancy.subscription?.businessWorkspace.canCreate ?? false;

    const personalWorkspaces = workspaces.filter(
        (workspace) => workspace.type === 'personal',
    );

    const businessWorkspaces = workspaces.filter(
        (workspace) => workspace.type === 'business',
    );

    const totalBranches = businessWorkspaces.reduce(
        (total, workspace) => total + workspace.branches_count,
        0,
    );

    return (
        <>
            <Head title="داشبورد" />

            <div dir="rtl" className="space-y-8">
                <section className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            خوش آمدید
                        </h1>

                        <p className="mt-2 text-sm text-muted-foreground">
                            نمای کلی فضاهای کاری و کسب‌وکارهای شما در لنیا
                        </p>
                    </div>

                    <div className="rounded-lg border bg-card px-4 py-3">
                        <p className="text-xs text-muted-foreground">
                            فضای حساب فعال
                        </p>
                        <p className="mt-1 font-medium">
                            {tenancy.currentTenant?.name ?? 'بدون فضای حساب'}
                        </p>
                        <Link
                            href="/plans"
                            className="mt-2 inline-block text-sm text-primary hover:underline"
                        >
                            مشاهده و مقایسه پلن‌ها
                        </Link>
                    </div>
                </section>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        title="کل فضاهای کاری"
                        value={workspaces.length}
                        icon={<Building2 className="size-5" />}
                    />

                    <StatCard
                        title="فضاهای شخصی"
                        value={personalWorkspaces.length}
                        icon={<CircleUserRound className="size-5" />}
                    />

                    <StatCard
                        title="کسب‌وکارها"
                        value={businessWorkspaces.length}
                        icon={<Store className="size-5" />}
                    />

                    <StatCard
                        title="مجموع شعب"
                        value={totalBranches}
                        icon={<Building2 className="size-5" />}
                    />
                </section>

                <section className="space-y-5">
                    <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <div>
                            <h2 className="text-xl font-bold">
                                فضاهای کاری شما
                            </h2>

                            <p className="mt-1 text-sm text-muted-foreground">
                                فضاهای شخصی و کسب‌وکارهای ایجادشده
                            </p>
                        </div>

                        <Button asChild>
                            <Link
                                href={
                                    canCreateBusinessWorkspace
                                        ? '/workspaces/business'
                                        : '/plans'
                                }
                            >
                                <Plus className="ml-2 size-4" />
                                {canCreateBusinessWorkspace
                                    ? 'ایجاد کسب‌وکار'
                                    : 'مشاهده پلن‌ها'}
                            </Link>
                        </Button>
                    </div>

                    {workspaces.length === 0 ? (
                        <Card>
                            <CardContent className="flex flex-col items-center justify-center py-12 text-center">
                                <Building2 className="mb-4 size-12 text-muted-foreground" />

                                <h3 className="font-semibold">
                                    هنوز فضای کاری ندارید
                                </h3>

                                <p className="mt-2 text-sm text-muted-foreground">
                                    {canCreateBusinessWorkspace
                                        ? 'برای شروع، اولین کسب‌وکار خود را ایجاد کنید.'
                                        : 'برای ایجاد فضای کسب‌وکار، ابتدا پلن‌های موجود را بررسی کنید.'}
                                </p>

                                <Button asChild className="mt-5">
                                    <Link
                                        href={
                                            canCreateBusinessWorkspace
                                                ? '/workspaces/business'
                                                : '/plans'
                                        }
                                    >
                                        <Plus className="ml-2 size-4" />
                                        {canCreateBusinessWorkspace
                                            ? 'ایجاد کسب‌وکار'
                                            : 'مشاهده پلن‌ها'}
                                    </Link>
                                </Button>
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {workspaces.map((workspace) => (
                                <WorkspaceCard
                                    key={workspace.id}
                                    workspace={workspace}
                                />
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'داشبورد' }],
};
