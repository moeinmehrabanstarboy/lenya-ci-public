import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    CheckCircle2,
    Package,
    PauseCircle,
    PlayCircle,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
import OrganizationSection from '@/components/workspaces/core/OrganizationSection';

type Props = {
    workspace: { id: number; name: string; profileId: string };
    pack: {
        id: string;
        name: string;
        nameEn: string;
        family: string;
        description: string;
        version: string;
        requiredModules: string[];
        optionalModules: string[];
        capabilities: string[];
        routes: string[];
        navigation: string[];
        permissions: string[];
        roles: string[];
        reports: string[];
        minPlatformVersion: string;
        platformCompatible: boolean;
        compatibility: boolean;
    };
    installation: {
        id: number;
        version: string;
        platformVersion: string;
        status: 'active' | 'disabled' | 'failed' | 'needs_repair';
        revision: number;
        installedAt: string | null;
        upgradedAt: string | null;
        disabledAt: string | null;
    } | null;
    events: {
        id: number;
        revision: number;
        type: string;
        fromVersion: string | null;
        toVersion: string;
        createdAt: string | null;
        actor: string;
    }[];
    canManage: boolean;
};

const statusLabel: Record<string, string> = {
    active: 'فعال',
    disabled: 'غیرفعال',
    failed: 'ناموفق',
    needs_repair: 'نیازمند بررسی',
};

const eventLabel: Record<string, string> = {
    installed: 'نصب شد',
    adopted: 'از فضای کاری قبلی ثبت شد',
    upgraded: 'به‌روزرسانی شد',
    enabled: 'دوباره فعال شد',
    disabled: 'غیرفعال شد',
};

export default function WorkspaceIndustryPackIndex({
    workspace,
    pack,
    installation,
    events,
    canManage,
}: Props) {
    const isActive = installation?.status === 'active';
    const canEnable = canManage && !isActive && pack.platformCompatible;
    const canDisable = canManage && isActive;

    function enablePack() {
        if (canEnable) {
            router.post(
                `/workspaces/${workspace.id}/industry-pack/enable`,
                {},
                { preserveScroll: true },
            );
        }
    }

    function disablePack() {
        if (!canDisable) return;

        if (
            !window.confirm(
                'بسته صنفی غیرفعال شود؟ داده‌های ثبت‌شده حذف نمی‌شوند، اما دسترسی به ماژول‌های این بسته محدود خواهد شد.',
            )
        ) {
            return;
        }

        router.post(
            `/workspaces/${workspace.id}/industry-pack/disable`,
            {},
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title="مدیریت بسته صنفی" />
            <main
                dir="rtl"
                className="workspace-command-page mx-auto max-w-5xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-2">
                        <p className="text-sm text-muted-foreground">
                            Lenya · Workspace OS
                        </p>
                        <h1 className="text-2xl font-bold">
                            بسته صنفی فضای کاری
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {workspace.name}
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href="/dashboard">
                            <ArrowRight
                                className="ml-2 size-4"
                                aria-hidden="true"
                            />
                            بازگشت
                        </Link>
                    </Button>
                </header>

                <OrganizationSection
                    title="مشخصات بسته"
                    description="ترکیب قابلیت‌ها از پروفایل ثبت‌شده فضای کاری و manifest نسخه‌بندی‌شده سرور خوانده می‌شود."
                >
                    <div className="flex flex-wrap items-start justify-between gap-5">
                        <div className="flex min-w-0 items-start gap-3">
                            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl border bg-muted/40">
                                <Package
                                    className="size-5"
                                    aria-hidden="true"
                                />
                            </span>
                            <div className="min-w-0 space-y-1">
                                <h2 className="text-lg font-semibold">
                                    {pack.name}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {pack.nameEn} · {pack.family}
                                </p>
                                <p className="max-w-2xl text-sm leading-6">
                                    {pack.description}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    شناسه: {pack.id} · نسخه منتشرشده: {pack.version} · حداقل نسخه پلتفرم: {pack.minPlatformVersion}
                                </p>
                            </div>
                        </div>
                        <div className="flex flex-col items-start gap-2">
                            {installation ? (
                                <span
                                    className={
                                        isActive
                                            ? 'inline-flex items-center gap-2 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1 text-xs text-emerald-700 dark:text-emerald-300'
                                            : 'inline-flex items-center gap-2 rounded-full border px-3 py-1 text-xs text-muted-foreground'
                                    }
                                >
                                    {isActive ? (
                                        <CheckCircle2 className="size-4" />
                                    ) : (
                                        <PauseCircle className="size-4" />
                                    )}
                                    {
                                        statusLabel[installation.status] ??
                                        installation.status
                                    }
                                </span>
                            ) : (
                                <span className="rounded-full border px-3 py-1 text-xs text-muted-foreground">
                                    ثبت نصب موجود نیست
                                </span>
                            )}
                            {installation && (
                                <span className="text-xs text-muted-foreground">
                                    نسخه بسته {installation.version} · نسخه پلتفرم {installation.platformVersion} · بازبینی {installation.revision}
                                </span>
                            )}
                        </div>
                    </div>

                    {pack.compatibility && (
                        <p className="mt-4 rounded-lg border p-3 text-sm text-muted-foreground">
                            این بسته فقط برای سازگاری با فضای کاری قدیمی نگه‌داری می‌شود.
                        </p>
                    )}
                    {!pack.platformCompatible && (
                        <p
                            role="alert"
                            className="mt-4 rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
                        >
                            این بسته به نسخه {pack.minPlatformVersion} یا بالاتر از پلتفرم نیاز دارد. تا ارتقای Lenya، نصب و فعال‌سازی آن مسدود است؛ امکان مشاهدهٔ وضعیت و غیرفعال‌سازی همچنان برقرار است.
                        </p>
                    )}

                    {canManage && (
                        <div className="mt-5 flex flex-wrap gap-2">
                            {canDisable && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={disablePack}
                                >
                                    <PauseCircle
                                        className="ml-2 size-4"
                                        aria-hidden="true"
                                    />
                                    غیرفعال‌سازی بسته
                                </Button>
                            )}
                            {canEnable && (
                                <Button type="button" onClick={enablePack}>
                                    <PlayCircle
                                        className="ml-2 size-4"
                                        aria-hidden="true"
                                    />
                                    نصب / فعال‌سازی مجدد
                                </Button>
                            )}
                        </div>
                    )}

                    {!canManage && (
                        <p className="mt-4 text-xs text-muted-foreground">
                            برای تغییر وضعیت بسته، مجوز مدیریت فضای کاری لازم است.
                        </p>
                    )}
                </OrganizationSection>

                <OrganizationSection
                    title="ماژول‌های مورد نیاز"
                    description="ماژول‌های الزامی پروفایل فعلی."
                >
                    <div className="flex flex-wrap gap-2">
                        {pack.requiredModules.map((module) => (
                            <span
                                key={module}
                                className="rounded-lg border px-3 py-2 text-sm"
                            >
                                {module}
                            </span>
                        ))}
                    </div>
                </OrganizationSection>

                <OrganizationSection
                    title="قابلیت‌های ثبت‌شده"
                    description="کلیدهای قابلیت داده‌شده به این نسخه از بسته."
                >
                    <div className="flex flex-wrap gap-2">
                        {pack.capabilities.map((capability) => (
                            <span
                                key={capability}
                                className="rounded-lg border px-3 py-2 text-sm"
                            >
                                {capability}
                            </span>
                        ))}
                    </div>
                </OrganizationSection>

                <OrganizationSection
                    title="مشارکت‌های متصل به Lenya"
                    description="این فهرست از کاتالوگ مجاز سرور ساخته شده و مسیرها، گروه‌های ناوبری، مجوزها، نقش‌ها و گزارش‌های فعلی را مشخص می‌کند."
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        {([
                            ['مسیرهای ثبت‌شده', pack.routes],
                            ['گروه‌های ناوبری', pack.navigation],
                            ['مجوزها', pack.permissions],
                            ['نقش‌های پشتیبانی‌شده', pack.roles],
                            ['گزارش‌ها', pack.reports],
                        ] as [string, string[]][]).map(([label, values]) => (
                            <div
                                key={label}
                                className="rounded-lg border p-3"
                            >
                                <h3 className="text-xs font-semibold">{label}</h3>
                                {values.length === 0 ? (
                                    <p className="mt-2 text-xs text-muted-foreground">
                                        موردی ثبت نشده است.
                                    </p>
                                ) : (
                                    <div className="mt-2 flex flex-wrap gap-2">
                                        {values.map((value) => (
                                            <span
                                                key={value}
                                                className="max-w-full break-all rounded-md border bg-muted/30 px-2 py-1 text-xs"
                                            >
                                                {value}
                                            </span>
                                        ))}
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                </OrganizationSection>

                <OrganizationSection
                    title="تاریخچه بسته"
                    description="رویدادهای نصب، سازگارسازی، فعال‌سازی و غیرفعال‌سازی ثبت‌شده."
                >
                    {events.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            هنوز رویدادی برای این بسته ثبت نشده است.
                        </p>
                    ) : (
                        <ol className="space-y-3">
                            {events.map((event) => (
                                <li
                                    key={event.id}
                                    className="flex flex-wrap items-start justify-between gap-3 rounded-lg border p-3"
                                >
                                    <div className="space-y-1">
                                        <p className="text-sm font-medium">
                                            {eventLabel[event.type] ?? event.type}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            نسخه مقصد {event.toVersion}
                                            {event.fromVersion
                                                ? ` · نسخه قبلی ${event.fromVersion}`
                                                : ''}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {event.actor}
                                        </p>
                                    </div>
                                    <span className="text-xs text-muted-foreground">
                                        بازبینی {event.revision}
                                        {event.createdAt
                                            ? ` · ${new Date(event.createdAt).toLocaleString('fa-IR')}`
                                            : ''}
                                    </span>
                                </li>
                            ))}
                        </ol>
                    )}
                </OrganizationSection>

                <footer className="text-center text-xs text-muted-foreground">
                    LENYA · Powered by Lenya
                </footer>
            </main>
        </>
    );
}
