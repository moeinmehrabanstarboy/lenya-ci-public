import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    ChevronLeft,
    CircleUserRound,
    Plus,
    Store,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { dashboard } from '@/routes';
import type { Tenancy, WorkspaceSummary } from '@/types';

type DashboardProps = {
    tenancy: Tenancy;
};

function WorkspaceCard({ workspace }: { workspace: WorkspaceSummary }) {
    const isPersonal = workspace.type === 'personal';

    return (
        <Card className="transition-colors hover:border-primary/40">
            <CardHeader className="flex flex-row items-start justify-between space-y-0">
                <div className="flex items-center gap-3">
                    <div className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        {isPersonal ? (
                            <CircleUserRound className="size-5" />
                        ) : (
                            <Building2 className="size-5" />
                        )}
                    </div>

                    <div>
                        <CardTitle className="text-base">
                            {workspace.name}
                        </CardTitle>
                        <CardDescription className="mt-1">
                            {isPersonal ? 'فضای شخصی' : 'فضای کسبوکار'}
                        </CardDescription>
                    </div>
                </div>

                <span className="rounded-full bg-muted px-2.5 py-1 text-xs text-muted-foreground">
                    فعال
                </span>
            </CardHeader>

            <CardContent>
                {isPersonal ? (
                    <p className="text-sm text-muted-foreground">
                        مدیریت امور مالی و حسابداری شخصی
                    </p>
                ) : (
                    <div className="space-y-2">
                        {workspace.organization && (
                            <p className="text-sm text-muted-foreground">
                                {workspace.organization.name}
                            </p>
                        )}

                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Store className="size-4" />
                            {workspace.branches_count} شعبه
                        </div>
                    </div>
                )}

                <div className="mt-5 flex justify-end">
                    <Button variant="outline" size="sm" disabled>
                        ورود به فضای کاری
                        <ChevronLeft className="mr-2 size-4" />
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}

export default function Dashboard() {
    const { tenancy } = usePage<DashboardProps>().props;

    const workspaces = tenancy.workspaces;
    const personalWorkspaces = workspaces.filter(
        (workspace) => workspace.type === 'personal',
    );
    const businessWorkspaces = workspaces.filter(
        (workspace) => workspace.type === 'business',
    );

    return (
        <>
            <Head title="داشبورد" />

            <div dir="rtl" className="flex flex-1 flex-col gap-8 p-4 md:p-8">
                <section className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <p className="text-sm text-muted-foreground">
                            خوش آمدید
                        </p>

                        <h1 className="mt-1 text-2xl font-bold tracking-tight">
                            داشبورد لنیا
                        </h1>

                        <p className="mt-2 text-sm text-muted-foreground">
                            نمای کلی فضای کاری و کسبوکارهای شما
                        </p>
                    </div>

                    <div className="flex items-center gap-2 rounded-xl border bg-card px-4 py-3">
                        <Building2 className="size-5 text-primary" />
                        <div>
                            <p className="text-xs text-muted-foreground">
                                فضای حساب فعال
                            </p>
                            <p className="text-sm font-semibold">
                                {tenancy.currentTenant?.name ?? 'بدون فضای حساب'}
                            </p>
                        </div>
                    </div>
                </section>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Card>
                        <CardContent className="flex items-center gap-4 p-5">
                            <div className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                <Building2 className="size-5" />
                            </div>
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    کل فضاهای کاری
                                </p>
                                <p className="text-2xl font-bold">
                                    {workspaces.length}
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center gap-4 p-5">
                            <div className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                <CircleUserRound className="size-5" />
                            </div>
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    فضای شخصی
                                </p>
                                <p className="text-2xl font-bold">
                                    {personalWorkspaces.length}
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center gap-4 p-5">
                            <div className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                <Store className="size-5" />
                            </div>
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    کسبوکارها
                                </p>
                                <p className="text-2xl font-bold">
                                    {businessWorkspaces.length}
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="flex items-center gap-4 p-5">
                            <div className="flex size-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                <Store className="size-5" />
                            </div>
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    مجموع شعب
                                </p>
                                <p className="text-2xl font-bold">
                                    {businessWorkspaces.reduce(
                                        (total, workspace) =>
                                            total + workspace.branches_count,
                                        0,
                                    )}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                </section>

                <section className="space-y-4">
                    <div className="flex items-center justify-between gap-3">
                        <div>
                            <h2 className="text-lg font-semibold">
                                فضاهای کاری شما
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                فضاهای شخصی و کسبوکارهای متصل به این حساب
                            </p>
                        </div>

                        <Button asChild>
                            <Link href="/workspaces/business">
                                <Plus className="ml-2 size-4" />
                                ایجاد کسبوکار
                            </Link>
                        </Button>
                    </div>

                    {workspaces.length === 0 ? (
                        <Card>
                            <CardContent className="flex flex-col items-center justify-center py-12 text-center">
                                <Building2 className="size-10 text-muted-foreground" />
                                <h3 className="mt-4 font-semibold">
                                    هنوز فضای کاری ندارید
                                </h3>
                                <p className="mt-2 text-sm text-muted-foreground">
                                    با ایجاد یک فضای کاری استفاده از لنیا را شروع کنید.
                                </p>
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
    breadcrumbs: [
        {
            title: 'داشبورد',
            href: dashboard(),
        },
    ],
};