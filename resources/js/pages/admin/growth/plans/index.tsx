import { Head, Link, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';
import type { FormEvent } from 'react';

type AvailableModule = { key: string; label: string };
type PlanConfiguration = {
    id: number;
    code: string;
    name: string;
    isActive: boolean;
    isPublished: boolean;
    monthlyPriceAmount: number | null;
    yearlyPriceAmount: number | null;
    priceCurrency: string;
    stripeMonthlyPriceId: string | null;
    stripeYearlyPriceId: string | null;
    taxInclusive: boolean;
    businessWorkspaceLimit: number | null;
    memberLimit: number | null;
    branchLimit: number | null;
    storageLimitBytes: number | null;
    storageQuotaLocked: boolean;
    modules: string[];
    activeSubscriptions: number;
    pendingPayments: number;
    isProtected: boolean;
};
type EnterpriseTenantStorage = {
    tenantId: number;
    tenantName: string;
    ownerName: string;
    ownerEmail: string | null;
    storageLimitBytes: number | null;
    usedBytes: number;
    remainingBytes: number | null;
    hasCustomQuota: boolean;
    storageQuotaLocked: boolean;
};
type Props = {
    plans: PlanConfiguration[];
    availableModules: AvailableModule[];
    enterpriseTenants: EnterpriseTenantStorage[];
};

function formatAdminStorage(bytes: number): string {
    if (bytes >= 1024 * 1024 * 1024) {
        return (
            new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 1 }).format(
                bytes / (1024 * 1024 * 1024),
            ) + ' گیگابایت'
        );
    }

    return (
        new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 0 }).format(
            bytes / (1024 * 1024),
        ) + ' مگابایت'
    );
}

function PlanQuotaCard({
    plan,
    availableModules,
}: {
    plan: PlanConfiguration;
    availableModules: AvailableModule[];
}) {
    const form = useForm({
        business_workspace_limit: plan.businessWorkspaceLimit?.toString() ?? '',
        workspace_members_limit: plan.memberLimit?.toString() ?? '',
        workspace_branches_limit: plan.branchLimit?.toString() ?? '',
        modules: [...plan.modules],
    });

    const storageForm = useForm({
        storage_quota_mb:
            plan.storageLimitBytes === null
                ? ''
                : String(Math.round(plan.storageLimitBytes / (1024 * 1024))),
    });

    const commercialForm = useForm({
        monthly_price_amount: plan.monthlyPriceAmount?.toString() ?? '',
        yearly_price_amount: plan.yearlyPriceAmount?.toString() ?? '',
        price_currency: plan.priceCurrency,
        stripe_monthly_price_id: plan.stripeMonthlyPriceId ?? '',
        stripe_yearly_price_id: plan.stripeYearlyPriceId ?? '',
        tax_inclusive: plan.taxInclusive,
        is_active: plan.isActive,
        is_published: plan.isPublished,
    });

    function toggleModule(key: string, checked: boolean) {
        const next = new Set(form.data.modules);
        if (checked) next.add(key);
        else next.delete(key);
        form.setData('modules', Array.from(next));
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (plan.isProtected || form.processing) return;

        form.patch('/admin/growth/plans/' + plan.id + '/quotas', {
            preserveScroll: true,
        });
    }

    function submitStorage(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (
            plan.code !== 'enterprise' ||
            plan.storageQuotaLocked ||
            storageForm.processing
        )
            return;

        storageForm.patch('/admin/growth/plans/' + plan.id + '/storage', {
            preserveScroll: true,
        });
    }

    function submitCommercial(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (commercialForm.processing) return;

        commercialForm.patch('/admin/growth/plans/' + plan.id + '/commercial', {
            preserveScroll: true,
        });
    }

    return (
        <article className="space-y-5 rounded-2xl border bg-card p-5 shadow-sm sm:p-6">
            <header className="admin-growth-page-header flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-muted-foreground">
                        {plan.code}
                    </p>
                    <h2 className="mt-1 text-xl font-black">{plan.name}</h2>
                    <div className="mt-2 flex flex-wrap gap-2 text-xs">
                        <span className="rounded-full border px-2.5 py-1">
                            {plan.isPublished ? 'منتشرشده' : 'پیش‌نویس'}
                        </span>
                        <span
                            className={`rounded-full border px-2.5 py-1 ${
                                plan.isActive
                                    ? 'text-[var(--lenya-color-success)]'
                                    : 'text-muted-foreground'
                            }`}
                        >
                            {plan.isActive ? 'فعال' : 'غیرفعال'}
                        </span>
                    </div>
                </div>
                <div className="rounded-xl bg-muted/60 px-3 py-2 text-left text-xs">
                    <p className="font-semibold tabular-nums">
                        {plan.activeSubscriptions.toLocaleString('fa-IR')}
                    </p>
                    <p className="text-muted-foreground">اشتراک فعال</p>
                    <p className="mt-2 font-semibold tabular-nums">
                        {plan.pendingPayments.toLocaleString('fa-IR')}
                    </p>
                    <p className="text-muted-foreground">پرداخت در جریان</p>
                </div>
            </header>

            {plan.isProtected && (
                <div
                    className="rounded-xl border border-amber-500/30 bg-amber-500/5 p-3 text-sm leading-7"
                    role="status"
                >
                    این تعریف تا پایان اشتراک‌های فعال یا تعیین تکلیف پرداخت‌های
                    در جریان قفل است تا شرایط مالی و ظرفیت کاربران فعلی تغییر
                    نکند.
                </div>
            )}

            <form onSubmit={submit} className="space-y-5">
                <div className="grid gap-4 sm:grid-cols-3">
                    <label className="grid gap-2 text-sm font-medium">
                        ظرفیت فضای کسب‌وکاری
                        <input
                            required
                            type="number"
                            min="1"
                            max="10000"
                            value={form.data.business_workspace_limit}
                            disabled={plan.isProtected}
                            onChange={(event) =>
                                form.setData(
                                    'business_workspace_limit',
                                    event.target.value,
                                )
                            }
                            className="h-11 rounded-lg border bg-background px-3 tabular-nums disabled:opacity-60"
                        />
                        <span className="text-xs font-normal text-muted-foreground">
                            ظرفیت مشترک تجاری، صنعتی و پیمانکاری
                        </span>
                        {form.errors.business_workspace_limit && (
                            <span className="text-xs text-destructive">
                                {form.errors.business_workspace_limit}
                            </span>
                        )}
                    </label>

                    <label className="grid gap-2 text-sm font-medium">
                        سقف اعضای تیم
                        <input
                            type="number"
                            min="1"
                            max="100000"
                            value={form.data.workspace_members_limit}
                            disabled={plan.isProtected}
                            onChange={(event) =>
                                form.setData(
                                    'workspace_members_limit',
                                    event.target.value,
                                )
                            }
                            className="h-11 rounded-lg border bg-background px-3 tabular-nums disabled:opacity-60"
                        />
                        <span className="text-xs font-normal text-muted-foreground">
                            تعداد اعضای مجاز در هر فضای کاری؛ مالک نیز در این
                            ظرفیت محاسبه می‌شود
                        </span>
                        {form.errors.workspace_members_limit && (
                            <span className="text-xs text-destructive">
                                {form.errors.workspace_members_limit}
                            </span>
                        )}
                    </label>

                    <label className="grid gap-2 text-sm font-medium">
                        سقف شعب
                        <input
                            type="number"
                            min="1"
                            max="10000"
                            value={form.data.workspace_branches_limit}
                            disabled={plan.isProtected}
                            onChange={(event) =>
                                form.setData(
                                    'workspace_branches_limit',
                                    event.target.value,
                                )
                            }
                            className="h-11 rounded-lg border bg-background px-3 tabular-nums disabled:opacity-60"
                        />
                        <span className="text-xs font-normal text-muted-foreground">
                            تعداد شعب مجاز برای هر فضای کاری
                        </span>
                        {form.errors.workspace_branches_limit && (
                            <span className="text-xs text-destructive">
                                {form.errors.workspace_branches_limit}
                            </span>
                        )}
                    </label>
                </div>

                <fieldset className="space-y-3">
                    <legend className="text-sm font-bold">
                        ماژول‌های مجاز در این پلن
                    </legend>
                    <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        {availableModules.map((module) => (
                            <label
                                key={module.key}
                                className="flex min-h-11 items-center gap-3 rounded-lg border px-3 py-2 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    checked={form.data.modules.includes(
                                        module.key,
                                    )}
                                    disabled={plan.isProtected}
                                    onChange={(event) =>
                                        toggleModule(
                                            module.key,
                                            event.target.checked,
                                        )
                                    }
                                    className="size-4 accent-primary"
                                />
                                <span>{module.label}</span>
                            </label>
                        ))}
                    </div>
                    {form.errors.modules && (
                        <p className="text-xs text-destructive">
                            {form.errors.modules}
                        </p>
                    )}
                    {form.errors['modules.0'] && (
                        <p className="text-xs text-destructive">
                            {form.errors['modules.0']}
                        </p>
                    )}
                </fieldset>

                {(form.errors as Record<string, string | undefined>).plan && (
                    <p className="rounded-lg border border-destructive/30 p-3 text-sm text-destructive">
                        {
                            (form.errors as Record<string, string | undefined>)
                                .plan
                        }
                    </p>
                )}

                <footer className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                    <p className="text-xs leading-6 text-muted-foreground">
                        قیمت‌گذاری، شناسه‌های درگاه و انتشار پلن در این بخش تغییر
                        نمی‌کنند.
                    </p>
                    <button
                        type="submit"
                        disabled={plan.isProtected || form.processing}
                        className="rounded-lg bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {form.processing
                            ? 'در حال ذخیره…'
                            : 'ذخیره ظرفیت و ماژول‌ها'}
                    </button>
                </footer>
            </form>

            {plan.code === 'enterprise' && (
                <form
                    onSubmit={submitStorage}
                    className="space-y-4 border-t pt-5"
                >
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 className="text-base font-black">
                                ظرفیت ذخیره‌سازی سازمانی
                            </h3>
                            <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                سهمیه کل فایل‌های حساب سازمانی بر حسب مگابایت؛ تا
                                زمان تخصیص اولیه، بارگذاری فایل برای این پلن
                                بسته می‌ماند.
                            </p>
                        </div>
                        <span className="rounded-full border px-3 py-1 text-xs">
                            {plan.storageLimitBytes === null
                                ? 'هنوز تخصیص نیافته'
                                : formatAdminStorage(plan.storageLimitBytes)}
                        </span>
                    </div>

                    <label className="grid gap-2 text-sm font-medium">
                        ظرفیت کل حساب (مگابایت)
                        <input
                            type="number"
                            min="1"
                            max="1048576"
                            inputMode="numeric"
                            placeholder="مثلاً 5120 برای ۵ گیگابایت"
                            value={storageForm.data.storage_quota_mb}
                            disabled={plan.storageQuotaLocked}
                            onChange={(event) =>
                                storageForm.setData(
                                    'storage_quota_mb',
                                    event.target.value,
                                )
                            }
                            className="h-11 rounded-lg border bg-background px-3 tabular-nums disabled:opacity-60"
                        />
                        {storageForm.errors.storage_quota_mb && (
                            <span className="text-xs text-destructive">
                                {storageForm.errors.storage_quota_mb}
                            </span>
                        )}
                    </label>

                    {plan.storageQuotaLocked && (
                        <p
                            className="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-xs leading-6 text-amber-800 dark:text-amber-200"
                            role="status"
                        >
                            این ظرفیت به اشتراک فعال یا پرداخت در جریان متصل است
                            و برای حفظ قرارداد قابل تغییر نیست.
                        </p>
                    )}

                    <footer className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                        <p className="text-xs leading-6 text-muted-foreground">
                            ظرفیت به‌صورت مشترک میان فضای شخصی و تمام فضاهای کاری
                            حساب مصرف می‌شود.
                        </p>
                        <button
                            type="submit"
                            disabled={
                                plan.storageQuotaLocked ||
                                storageForm.processing
                            }
                            className="rounded-lg bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {storageForm.processing
                                ? 'در حال ذخیره…'
                                : 'ذخیره ظرفیت سازمانی'}
                        </button>
                    </footer>
                </form>
            )}

            <form
                onSubmit={submitCommercial}
                className="space-y-5 border-t pt-5"
            >
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 className="text-base font-black">
                            قیمت‌گذاری و انتشار
                        </h3>
                        <p className="mt-1 text-xs leading-6 text-muted-foreground">
                            مبلغ‌ها را فقط پس از تصویب تجاری ثبت کنید. شناسه‌های
                            Stripe از داشبورد پذیرنده خوانده می‌شوند؛ این فرم هیچ
                            درگاه یا پرداخت زنده‌ای را فعال نمی‌کند.
                        </p>
                    </div>
                    <span className="rounded-full border px-3 py-1 text-xs">
                        {commercialForm.data.is_published
                            ? 'نمایش در کاتالوگ'
                            : 'پیش‌نویس'}
                    </span>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <label className="grid gap-2 text-sm font-medium">
                        قیمت ماهانه
                        <input
                            type="number"
                            min="1"
                            max="999999999999"
                            inputMode="numeric"
                            value={commercialForm.data.monthly_price_amount}
                            disabled={plan.isProtected}
                            onChange={(event) =>
                                commercialForm.setData(
                                    'monthly_price_amount',
                                    event.target.value,
                                )
                            }
                            className="h-11 rounded-lg border bg-background px-3 tabular-nums disabled:opacity-60"
                        />
                        {commercialForm.errors.monthly_price_amount && (
                            <span className="text-xs text-destructive">
                                {commercialForm.errors.monthly_price_amount}
                            </span>
                        )}
                    </label>
                    <label className="grid gap-2 text-sm font-medium">
                        قیمت سالانه
                        <input
                            type="number"
                            min="1"
                            max="999999999999"
                            inputMode="numeric"
                            value={commercialForm.data.yearly_price_amount}
                            disabled={plan.isProtected}
                            onChange={(event) =>
                                commercialForm.setData(
                                    'yearly_price_amount',
                                    event.target.value,
                                )
                            }
                            className="h-11 rounded-lg border bg-background px-3 tabular-nums disabled:opacity-60"
                        />
                        {commercialForm.errors.yearly_price_amount && (
                            <span className="text-xs text-destructive">
                                {commercialForm.errors.yearly_price_amount}
                            </span>
                        )}
                    </label>
                    <label className="grid gap-2 text-sm font-medium">
                        کد ارز (ISO)
                        <input
                            required
                            maxLength={3}
                            minLength={3}
                            autoCapitalize="characters"
                            value={commercialForm.data.price_currency}
                            disabled={plan.isProtected}
                            onChange={(event) =>
                                commercialForm.setData(
                                    'price_currency',
                                    event.target.value.toUpperCase(),
                                )
                            }
                            className="h-11 rounded-lg border bg-background px-3 uppercase disabled:opacity-60"
                        />
                        {commercialForm.errors.price_currency && (
                            <span className="text-xs text-destructive">
                                {commercialForm.errors.price_currency}
                            </span>
                        )}
                    </label>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <label className="grid gap-2 text-sm font-medium">
                        شناسه قیمت ماهانه Stripe
                        <input
                            type="text"
                            autoComplete="off"
                            placeholder="price_..."
                            value={commercialForm.data.stripe_monthly_price_id}
                            disabled={plan.isProtected}
                            onChange={(event) =>
                                commercialForm.setData(
                                    'stripe_monthly_price_id',
                                    event.target.value.trim(),
                                )
                            }
                            className="h-11 rounded-lg border bg-background px-3 font-mono text-xs disabled:opacity-60"
                        />
                        {commercialForm.errors.stripe_monthly_price_id && (
                            <span className="text-xs text-destructive">
                                {commercialForm.errors.stripe_monthly_price_id}
                            </span>
                        )}
                    </label>
                    <label className="grid gap-2 text-sm font-medium">
                        شناسه قیمت سالانه Stripe
                        <input
                            type="text"
                            autoComplete="off"
                            placeholder="price_..."
                            value={commercialForm.data.stripe_yearly_price_id}
                            disabled={plan.isProtected}
                            onChange={(event) =>
                                commercialForm.setData(
                                    'stripe_yearly_price_id',
                                    event.target.value.trim(),
                                )
                            }
                            className="h-11 rounded-lg border bg-background px-3 font-mono text-xs disabled:opacity-60"
                        />
                        {commercialForm.errors.stripe_yearly_price_id && (
                            <span className="text-xs text-destructive">
                                {commercialForm.errors.stripe_yearly_price_id}
                            </span>
                        )}
                    </label>
                </div>

                <fieldset className="grid gap-3 rounded-xl border p-4 text-sm sm:grid-cols-3">
                    <legend className="px-1 text-xs font-bold text-muted-foreground">
                        وضعیت پلن
                    </legend>
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            checked={commercialForm.data.tax_inclusive}
                            disabled={plan.isProtected}
                            onChange={(event) =>
                                commercialForm.setData(
                                    'tax_inclusive',
                                    event.target.checked,
                                )
                            }
                        />
                        قیمت شامل مالیات است
                    </label>
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            checked={commercialForm.data.is_active}
                            onChange={(event) =>
                                commercialForm.setData(
                                    'is_active',
                                    event.target.checked,
                                )
                            }
                        />
                        فعال برای انتخاب جدید
                    </label>
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            checked={commercialForm.data.is_published}
                            onChange={(event) =>
                                commercialForm.setData(
                                    'is_published',
                                    event.target.checked,
                                )
                            }
                        />
                        انتشار در صفحه پلن‌ها
                    </label>
                </fieldset>

                {(commercialForm.errors as Record<string, string | undefined>)
                    .commercial && (
                    <p className="rounded-lg border border-destructive/30 p-3 text-sm text-destructive">
                        {
                            (
                                commercialForm.errors as Record<
                                    string,
                                    string | undefined
                                >
                            ).commercial
                        }
                    </p>
                )}
                {(commercialForm.errors as Record<string, string | undefined>)
                    .is_published && (
                    <p className="rounded-lg border border-destructive/30 p-3 text-sm text-destructive">
                        {
                            (
                                commercialForm.errors as Record<
                                    string,
                                    string | undefined
                                >
                            ).is_published
                        }
                    </p>
                )}

                <footer className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                    <p className="text-xs leading-6 text-muted-foreground">
                        واحد IRR ریال است؛ قیمت سایر ارزها در کوچک‌ترین واحد همان
                        ارز ذخیره می‌شود. انتشار به‌تنهایی به‌معنای فعال بودن
                        پرداخت نیست.
                    </p>
                    <button
                        type="submit"
                        disabled={commercialForm.processing}
                        className="rounded-lg bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {commercialForm.processing
                            ? 'در حال ذخیره…'
                            : 'ذخیره قیمت و وضعیت انتشار'}
                    </button>
                </footer>
            </form>
        </article>
    );
}

function EnterpriseTenantStorageCard({
    tenant,
}: {
    tenant: EnterpriseTenantStorage;
}) {
    const form = useForm({
        storage_quota_mb:
            tenant.storageLimitBytes === null
                ? ''
                : String(Math.round(tenant.storageLimitBytes / (1024 * 1024))),
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (tenant.storageQuotaLocked || form.processing) return;

        form.patch(
            '/admin/growth/plans/tenants/' + tenant.tenantId + '/storage',
            {
                preserveScroll: true,
            },
        );
    }

    const usagePercent =
        tenant.storageLimitBytes !== null && tenant.storageLimitBytes > 0
            ? Math.min(
                  100,
                  Math.ceil(
                      (tenant.usedBytes / tenant.storageLimitBytes) * 100,
                  ),
              )
            : 0;

    return (
        <article className="space-y-4 rounded-2xl border bg-card p-5 shadow-sm">
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="font-bold">{tenant.tenantName}</h3>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {tenant.ownerName}
                        {tenant.ownerEmail ? ' · ' + tenant.ownerEmail : ''}
                    </p>
                </div>
                <span className="rounded-full border px-3 py-1 text-xs">
                    {tenant.hasCustomQuota
                        ? 'سهمیه اختصاصی قرارداد'
                        : 'استفاده از ظرفیت پیش‌فرض سازمانی'}
                </span>
            </header>

            <div className="flex flex-wrap items-end justify-between gap-2 text-sm">
                <p className="font-semibold tabular-nums">
                    مصرف فعلی: {formatAdminStorage(tenant.usedBytes)}
                </p>
                <p className="text-xs text-muted-foreground">
                    {tenant.storageLimitBytes === null
                        ? 'ظرفیت هنوز تخصیص نیافته'
                        : tenant.remainingBytes === 0
                          ? 'فضای باقی‌مانده: صفر'
                          : formatAdminStorage(tenant.remainingBytes ?? 0) +
                            ' باقی‌مانده'}
                </p>
            </div>

            {tenant.storageLimitBytes !== null && (
                <div
                    className="h-2 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    aria-label={'مصرف فضای ذخیره‌سازی حساب ' + tenant.tenantName}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={usagePercent}
                >
                    <div
                        className="h-full rounded-full bg-primary"
                        style={{ width: usagePercent + '%' }}
                    />
                </div>
            )}

            <form
                onSubmit={submit}
                className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end"
            >
                <label className="grid gap-2 text-sm font-medium">
                    سهمیه قراردادی این حساب (مگابایت)
                    <input
                        type="number"
                        required
                        min="1"
                        max="1048576"
                        inputMode="numeric"
                        placeholder="مثلاً 5120 برای ۵ گیگابایت"
                        value={form.data.storage_quota_mb}
                        disabled={tenant.storageQuotaLocked}
                        onChange={(event) =>
                            form.setData('storage_quota_mb', event.target.value)
                        }
                        className="h-11 rounded-lg border bg-background px-3 tabular-nums disabled:opacity-60"
                    />
                    {form.errors.storage_quota_mb && (
                        <span className="text-xs text-destructive">
                            {form.errors.storage_quota_mb}
                        </span>
                    )}
                </label>
                <button
                    type="submit"
                    disabled={tenant.storageQuotaLocked || form.processing}
                    className="rounded-lg bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground disabled:cursor-not-allowed disabled:opacity-50"
                >
                    {form.processing ? 'در حال ذخیره…' : 'ثبت سهمیه قرارداد'}
                </button>
            </form>

            {tenant.storageQuotaLocked && (
                <p
                    className="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-xs leading-6 text-amber-800 dark:text-amber-200"
                    role="status"
                >
                    سهمیه اختصاصی به قرارداد فعال متصل است و برای حفظ مفاد
                    قرارداد قابل تغییر نیست.
                </p>
            )}
        </article>
    );
}

export default function GrowthPlans({
    plans,
    availableModules,
    enterpriseTenants,
}: Props) {
    return (
        <>
            <Head title="مدیریت ظرفیت پلن‌ها | Lenya" />
            <div
                dir="rtl"
                className="admin-growth-page admin-growth-page--plans space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <PageContextHeader
                    title={<>مدیریت پلن‌ها و ظرفیت‌ها</>}
                    description={
                        <>
                            ظرفیت مشترک فضاهای کسب‌وکاری و دسترسی ماژول‌ها را از
                            یک مرجع مرکزی مدیریت کنید. هر پلن برای فضاهای تجاری،
                            صنعتی و پیمانکاری از همین سهمیه استفاده می‌کند.
                        </>
                    }
                    backAction={
                        <>
                            <Link
                                href="/admin/growth"
                                className="rounded-lg border px-4 py-2 text-sm"
                            >
                                بازگشت به مرکز رشد
                            </Link>
                        </>
                    }
                    eyebrow={<>LENYA BILLING / PLAN CONTROL</>}
                    dataTourTarget="admin-growth-plans-overview"
                ></PageContextHeader>

                <section className="rounded-2xl border bg-muted/30 p-4 text-sm leading-7">
                    قیمت و شناسه‌های درگاه را فقط مطابق توافق تجاری ثبت کنید.
                    تغییر قیمت پلنی که مشترک فعال یا پرداخت تعیین‌تکلیف‌نشده دارد
                    قفل است؛ غیرفعال‌سازی یا خارج‌کردن پلن از کاتالوگ، قرارداد
                    کاربران فعلی را لغو نمی‌کند. سقف اعضا و شعب تا تصویب سیاست
                    تجاری خالی می‌ماند و نباید نامحدود معرفی شود. انتشار پلن
                    به‌تنهایی پرداخت زنده را فعال نمی‌کند.
                </section>

                <section
                    className="grid gap-5 xl:grid-cols-2"
                    data-lenya-tour-target="admin-growth-plans-list"
                >
                    {plans.map((plan) => (
                        <PlanQuotaCard
                            key={plan.id}
                            plan={plan}
                            availableModules={availableModules}
                        />
                    ))}
                </section>

                <section
                    className="space-y-4"
                    data-lenya-tour-target="admin-growth-plans-storage"
                    aria-label="سهمیه ذخیره‌سازی قراردادهای سازمانی"
                >
                    <div>
                        <h2 className="text-xl font-black">
                            ظرفیت ذخیره‌سازی قراردادهای سازمانی
                        </h2>
                        <p className="mt-1 text-sm leading-7 text-muted-foreground">
                            هر حساب Enterprise می‌تواند سهمیه قراردادی مستقل
                            داشته باشد. مقدار پیش‌فرض پلن فقط برای حساب‌هایی
                            استفاده می‌شود که سهمیه اختصاصی ندارند.
                        </p>
                    </div>
                    {enterpriseTenants.length === 0 ? (
                        <p className="rounded-xl border border-dashed p-5 text-sm text-muted-foreground">
                            در حال حاضر حسابی با قرارداد سازمانی فعال وجود
                            ندارد.
                        </p>
                    ) : (
                        <div className="grid gap-4 xl:grid-cols-2">
                            {enterpriseTenants.map((tenant) => (
                                <EnterpriseTenantStorageCard
                                    key={tenant.tenantId}
                                    tenant={tenant}
                                />
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}
