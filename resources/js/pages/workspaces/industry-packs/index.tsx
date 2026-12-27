import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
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
        optionalModules: { key: string; label: string }[];
        capabilities: string[];
        routes: string[];
        navigation: string[];
        permissions: string[];
        roles: string[];
        rolePermissions: Record<string, string[]>;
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
    enabledModules: string[];
    settings: Record<string, string | boolean>;
    settingsSchema: {
        id: string;
        label: string;
        fields: {
            key: string;
            label: string;
            type: 'enum' | 'boolean';
            values?: string[];
            default: string | boolean;
        }[];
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

const roleLabel: Record<string, string> = {
    owner: 'مالک',
    admin: 'مدیر',
    manager: 'مدیر عملیاتی',
    member: 'عضو',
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
    configured: 'ماژول‌های اختیاری تغییر کرد',
    settings_updated: 'تنظیمات بسته تغییر کرد',
};

export default function WorkspaceIndustryPackIndex({
    workspace,
    pack,
    installation,
    events,
    canManage,
    enabledModules,
    settings,
    settingsSchema,
}: Props) {
    const isActive = installation?.status === 'active';
    const optionalModuleForm = useForm<{ optional_modules: string[] }>({
        optional_modules: enabledModules.filter((module) =>
            pack.optionalModules.some((optional) => optional.key === module),
        ),
    });
    const canEnable = canManage && !isActive && pack.platformCompatible;
    const canDisable = canManage && isActive;
    const settingsForm = useForm<{
        settings: Record<string, string | boolean>;
    }>({
        settings,
    });

    function submitSettings(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!canManage || !isActive || settingsForm.processing) {
            return;
        }

        settingsForm.patch(
            `/workspaces/${workspace.id}/industry-pack/settings`,
            { preserveScroll: true },
        );
    }

    function updateSetting(key: string, value: string | boolean) {
        settingsForm.setData('settings', {
            ...settingsForm.data.settings,
            [key]: value,
        });
    }

    function submitOptionalModules(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!canManage || !isActive || optionalModuleForm.processing) {
            return;
        }

        optionalModuleForm.patch(
            `/workspaces/${workspace.id}/industry-pack/configure`,
            { preserveScroll: true },
        );
    }

    function toggleOptionalModule(module: string, checked: boolean) {
        const current = optionalModuleForm.data.optional_modules;

        optionalModuleForm.setData(
            'optional_modules',
            checked
                ? [...current, module]
                : current.filter((item) => item !== module),
        );
    }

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
                <header
                    data-lenya-tour-target="industry-pack-overview"
                    className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
                >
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
                    tourTarget="industry-pack-status"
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
                                    شناسه: {pack.id} · نسخه منتشرشده:{' '}
                                    {pack.version} · حداقل نسخه پلتفرم:{' '}
                                    {pack.minPlatformVersion}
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
                                    {statusLabel[installation.status] ??
                                        installation.status}
                                </span>
                            ) : (
                                <span className="rounded-full border px-3 py-1 text-xs text-muted-foreground">
                                    ثبت نصب موجود نیست
                                </span>
                            )}
                            {installation && (
                                <span className="text-xs text-muted-foreground">
                                    نسخه بسته {installation.version} · نسخه
                                    پلتفرم {installation.platformVersion} ·
                                    بازبینی {installation.revision}
                                </span>
                            )}
                        </div>
                    </div>

                    {pack.compatibility && (
                        <p className="mt-4 rounded-lg border p-3 text-sm text-muted-foreground">
                            این بسته فقط برای سازگاری با فضای کاری قدیمی نگه‌داری
                            می‌شود.
                        </p>
                    )}
                    {!pack.platformCompatible && (
                        <p
                            role="alert"
                            className="mt-4 rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
                        >
                            این بسته به نسخه {pack.minPlatformVersion} یا بالاتر
                            از پلتفرم نیاز دارد. تا ارتقای Lenya، نصب و فعال‌سازی
                            آن مسدود است؛ امکان مشاهدهٔ وضعیت و غیرفعال‌سازی
                            همچنان برقرار است.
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
                            برای تغییر وضعیت بسته، مجوز مدیریت فضای کاری لازم
                            است.
                        </p>
                    )}
                </OrganizationSection>

                {settingsSchema && (
                    <OrganizationSection
                        title={settingsSchema.label}
                        description="مقادیر از Schema محدود و معتبر سمت سرور خوانده می‌شوند؛ کلید یا نوع ناشناخته ذخیره نخواهد شد."
                    >
                        <form onSubmit={submitSettings} className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                {settingsSchema.fields.map((field) => (
                                    <div
                                        key={field.key}
                                        className="space-y-2 rounded-xl border p-4"
                                    >
                                        {field.type === 'boolean' ? (
                                            <label className="flex items-center gap-3">
                                                <input
                                                    type="checkbox"
                                                    checked={
                                                        settingsForm.data
                                                            .settings[
                                                            field.key
                                                        ] === true
                                                    }
                                                    disabled={
                                                        !canManage ||
                                                        !isActive ||
                                                        settingsForm.processing
                                                    }
                                                    onChange={(event) =>
                                                        updateSetting(
                                                            field.key,
                                                            event.target
                                                                .checked,
                                                        )
                                                    }
                                                    className="size-4 rounded border-input"
                                                />
                                                <span className="text-sm font-medium">
                                                    {field.label}
                                                </span>
                                            </label>
                                        ) : (
                                            <>
                                                <label
                                                    htmlFor={`pack-setting-${field.key}`}
                                                    className="block text-sm font-medium"
                                                >
                                                    {field.label}
                                                </label>
                                                <select
                                                    id={`pack-setting-${field.key}`}
                                                    value={String(
                                                        settingsForm.data
                                                            .settings[
                                                            field.key
                                                        ] ?? field.default,
                                                    )}
                                                    disabled={
                                                        !canManage ||
                                                        !isActive ||
                                                        settingsForm.processing
                                                    }
                                                    onChange={(event) =>
                                                        updateSetting(
                                                            field.key,
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
                                                >
                                                    {(field.values ?? []).map(
                                                        (value) => (
                                                            <option
                                                                key={value}
                                                                value={value}
                                                            >
                                                                {value ===
                                                                'week'
                                                                    ? 'هفتگی'
                                                                    : value ===
                                                                        'month'
                                                                      ? 'ماهانه'
                                                                      : value ===
                                                                          'quarter'
                                                                        ? 'سه‌ماهه'
                                                                        : value}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </>
                                        )}
                                    </div>
                                ))}
                            </div>
                            {canManage && isActive && (
                                <div className="flex justify-end">
                                    <Button
                                        type="submit"
                                        disabled={settingsForm.processing}
                                    >
                                        {settingsForm.processing
                                            ? 'در حال ذخیره...'
                                            : 'ذخیره تنظیمات بسته'}
                                    </Button>
                                </div>
                            )}
                            {!isActive && (
                                <p className="text-xs text-muted-foreground">
                                    برای تغییر تنظیمات، ابتدا بسته صنفی را فعال
                                    کنید.
                                </p>
                            )}
                            {settingsForm.errors.settings && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {settingsForm.errors.settings}
                                </p>
                            )}
                        </form>
                    </OrganizationSection>
                )}

                <OrganizationSection
                    tourTarget="industry-pack-required-modules"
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

                {pack.optionalModules.length > 0 && (
                    <OrganizationSection
                    tourTarget="industry-pack-optional-modules"
                        title="ماژول‌های اختیاری"
                        description="این قابلیت‌ها در صورت نیاز قابل فعال یا غیرفعال‌سازی هستند. ماژول‌های الزامی بسته همیشه فعال می‌مانند."
                    >
                        <form
                            onSubmit={submitOptionalModules}
                            className="space-y-4"
                        >
                            <div className="grid gap-3 sm:grid-cols-2">
                                {pack.optionalModules.map((module) => (
                                    <label
                                        key={module.key}
                                        className="flex items-start gap-3 rounded-xl border p-4"
                                    >
                                        <input
                                            type="checkbox"
                                            checked={optionalModuleForm.data.optional_modules.includes(
                                                module.key,
                                            )}
                                            disabled={
                                                !canManage ||
                                                !isActive ||
                                                optionalModuleForm.processing
                                            }
                                            onChange={(event) =>
                                                toggleOptionalModule(
                                                    module.key,
                                                    event.target.checked,
                                                )
                                            }
                                            className="mt-1 size-4 rounded border-input"
                                        />
                                        <span className="min-w-0">
                                            <span className="block text-sm font-medium">
                                                {module.label}
                                            </span>
                                            <span className="mt-1 block text-xs text-muted-foreground">
                                                {module.key === 'branches'
                                                    ? 'مدیریت چند شعبه و دسترسی‌های وابسته به شعب.'
                                                    : module.key}
                                            </span>
                                        </span>
                                    </label>
                                ))}
                            </div>
                            {canManage && isActive && (
                                <div className="flex justify-end">
                                    <Button
                                        type="submit"
                                        disabled={optionalModuleForm.processing}
                                    >
                                        {optionalModuleForm.processing
                                            ? 'در حال ذخیره...'
                                            : 'ذخیره ماژول‌های انتخاب‌شده'}
                                    </Button>
                                </div>
                            )}
                            {!isActive && (
                                <p className="text-xs text-muted-foreground">
                                    برای تغییر انتخاب ماژول‌ها، ابتدا بسته صنفی
                                    را فعال کنید.
                                </p>
                            )}
                        </form>
                    </OrganizationSection>
                )}

                <OrganizationSection
                    tourTarget="industry-pack-capabilities"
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
                    tourTarget="industry-pack-integrations"
                    title="مشارکت‌های متصل به Lenya"
                    description="این فهرست از کاتالوگ مجاز سرور ساخته شده و مسیرها، گروه‌های ناوبری، مجوزها، نقش‌ها و گزارش‌های فعلی را مشخص می‌کند."
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        {(
                            [
                                ['مسیرهای ثبت‌شده', pack.routes],
                                ['گروه‌های ناوبری', pack.navigation],
                                ['مجوزها', pack.permissions],
                                ['نقش‌های پشتیبانی‌شده', pack.roles],
                                ['گزارش‌ها', pack.reports],
                            ] as [string, string[]][]
                        ).map(([label, values]) => (
                            <div key={label} className="rounded-lg border p-3">
                                <h3 className="text-xs font-semibold">
                                    {label}
                                </h3>
                                {values.length === 0 ? (
                                    <p className="mt-2 text-xs text-muted-foreground">
                                        موردی ثبت نشده است.
                                    </p>
                                ) : (
                                    <div className="mt-2 flex flex-wrap gap-2">
                                        {values.map((value) => (
                                            <span
                                                key={value}
                                                className="max-w-full rounded-md border bg-muted/30 px-2 py-1 text-xs break-all"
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
                    tourTarget="industry-pack-role-permissions"
                    title="ماتریس دسترسی نقش‌ها"
                    description="مجوزهای هر نقش از سیاست دسترسی داخلی Lenya خوانده شده و فقط قابلیت‌های همین بسته را نمایش می‌دهد."
                >
                    <div className="grid gap-3 sm:grid-cols-2">
                        {pack.roles.map((role) => {
                            const rolePermissions =
                                pack.rolePermissions[role] ?? [];

                            return (
                                <section
                                    key={role}
                                    className="min-w-0 rounded-lg border p-3"
                                >
                                    <h3 className="text-sm font-semibold">
                                        {roleLabel[role] ?? role}
                                    </h3>
                                    {rolePermissions.length === 0 ? (
                                        <p className="mt-2 text-xs text-muted-foreground">
                                            برای این بسته مجوزی ثبت نشده است.
                                        </p>
                                    ) : (
                                        <div className="mt-2 flex flex-wrap gap-2">
                                            {rolePermissions.map(
                                                (permission) => (
                                                    <span
                                                        key={permission}
                                                        className="max-w-full rounded-md border bg-muted/30 px-2 py-1 text-xs break-all"
                                                    >
                                                        {permission}
                                                    </span>
                                                ),
                                            )}
                                        </div>
                                    )}
                                </section>
                            );
                        })}
                    </div>
                </OrganizationSection>

                <OrganizationSection
                    tourTarget="industry-pack-history"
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
                                            {eventLabel[event.type] ??
                                                event.type}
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
