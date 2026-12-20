import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { ArrowRight, Check, CircleX, Layers3 } from 'lucide-react';

import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type Plan = {
    code: string;
    isDowngrade: boolean;
    name: string;
    tagline: string;
    description: string | null;
    level: number;
    monthlyPriceAmount: number | null;
    yearlyPriceAmount: number | null;
    priceCurrency: string;
    taxInclusive: boolean;
    workspaceModules: { key: string; label: string }[];
    purchasable: boolean;
    yearlyPurchasable: boolean;
    directDebitPurchasable: boolean;
    stripeMonthlyPurchasable: boolean;
    stripeYearlyPurchasable: boolean;
    personalFinanceEnabled: boolean;
    businessWorkspaceMode: 'none' | 'limited' | 'multi';
    businessWorkspaceLimit: number | null;
    memberLimit: number | null;
    branchLimit: number | null;
    storageLimitBytes: number | null;
};

type VandarBank = {
    code: string;
    name: string;
    logo: string;
};

type DowngradeWorkspace = {
    id: number;
    name: string;
    profileName: string;
    family: 'commercial' | 'industrial' | 'contracting';
    isArchived: boolean;
    organizationName: string | null;
};

type CurrentSubscription = {
    status: string | null;
    isEffective: boolean;
    startsAt: string | null;
    endsAt: string | null;
    cancelAtPeriodEnd: boolean;
    plan: { code: string; name: string; tagline: string | null } | null;
    storage: {
        planCode: string | null;
        limitBytes: number | null;
        usedBytes: number;
        remainingBytes: number | null;
        percentUsed: number | null;
        configured: boolean;
    };
    businessWorkspaceQuota: {
        mode: 'none' | 'limited' | 'multi';
        limit: number | null;
        used: number;
        remaining: number | null;
        exceeded: boolean;
    };
};

type SubscriptionHistoryItem = {
    id: number;
    eventType: string;
    label: string;
    fromPlanName: string | null;
    toPlanName: string | null;
    occurredAt: string | null;
};

type PaymentHistoryItem = {
    id: number;
    planName: string | null;
    providerName: string;
    status: string;
    statusLabel: string;
    amount: number;
    currency: string;
    billingInterval: string;
    invoiceNumber: string | null;
    paidAt: string | null;
    refundedAt: string | null;
    createdAt: string | null;
};

type Props = {
    plans: Plan[];
    currentPlanCode: string | null;
    currentSubscription: CurrentSubscription;
    subscriptionHistory: SubscriptionHistoryItem[];
    paymentHistory: PaymentHistoryItem[];
    canManageSubscription: boolean;
    downgradeWorkspaces: DowngradeWorkspace[];
    vandarCheckoutEnabled: boolean;
    directDebitEnabled: boolean;
    directDebitBanks: VandarBank[];
};

function formatStorageBytes(bytes: number): string {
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

function formatPlanPrice(amount: number | null, currency: string): string {
    if (amount === null) return 'قیمت به‌زودی اعلام می‌شود';
    if (currency.toUpperCase() === 'IRR') {
        return new Intl.NumberFormat('fa-IR').format(amount / 10) + ' تومان';
    }

    return new Intl.NumberFormat('fa-IR', {
        style: 'currency',
        currency: currency.toUpperCase(),
    }).format(amount / 100);
}

function formatHistoryDate(value: string | null): string {
    if (!value) return 'ثبت نشده';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return 'ثبت نشده';

    return new Intl.DateTimeFormat('fa-IR', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
}

function subscriptionStatusLabel(
    status: string | null,
    isEffective: boolean,
): string {
    if (!status) return 'بدون اشتراک';
    if (status === 'active' && isEffective) return 'فعال';
    return (
        {
            active: 'فعال‌سازی نشده',
            canceled: 'لغوشده',
            cancelled: 'لغوشده',
            expired: 'منقضی‌شده',
            past_due: 'نیازمند پیگیری پرداخت',
            suspended: 'متوقف‌شده',
        }[status] ?? 'وضعیت نامشخص'
    );
}

function businessWorkspaceText(plan: Plan): string {
    switch (plan.businessWorkspaceMode) {
        case 'none':
            return 'بدون فضای کسب‌وکار';
        case 'limited':
            return String(plan.businessWorkspaceLimit ?? 0) + ' فضای کسب‌وکار';
        case 'multi':
            return 'چند فضای کسب‌وکار';
    }
}

export default function PlansIndex({
    plans,
    currentPlanCode,
    currentSubscription,
    subscriptionHistory,
    paymentHistory,
    canManageSubscription,
    downgradeWorkspaces,
    vandarCheckoutEnabled,
    directDebitEnabled,
    directDebitBanks,
}: Props) {
    const [billingInterval, setBillingInterval] = useState<'month' | 'year'>(
        'month',
    );
    const [showCancellationConfirmation, setShowCancellationConfirmation] =
        useState(false);
    const cancelSubscription = useForm<{ subscription?: string }>({});
    const resumeSubscription = useForm<{ subscription?: string }>({});
    const checkout = useForm<{
        plan: string;
        billing_interval: 'month' | 'year';
    }>({
        plan: '',
        billing_interval: 'month',
    });
    const directDebit = useForm<{
        plan: string;
        bank_code: string;
        mobile: string;
        direct_debit_consent: boolean;
    }>({
        plan: '',
        bank_code: '',
        mobile: '',
        direct_debit_consent: false,
    });
    const stripeCheckout = useForm<{
        plan: string;
        billing_interval: 'month' | 'year';
    }>({
        plan: '',
        billing_interval: 'month',
    });
    const downgradeForm = useForm<{
        plan: string;
        retained_workspace_ids: number[];
    }>({
        plan: '',
        retained_workspace_ids: [],
    });

    const selectedDowngradePlan =
        plans.find((plan) => plan.code === downgradeForm.data.plan) ?? null;
    const retainedLimit = selectedDowngradePlan?.businessWorkspaceLimit ?? 0;
    const retainedCount = downgradeForm.data.retained_workspace_ids.length;
    const needsRetentionSelection = downgradeWorkspaces.length > retainedLimit;
    const retainedSelectionValid = retainedCount <= retainedLimit;
    const workspaceQuota = currentSubscription.businessWorkspaceQuota;
    const canManageCancellation =
        canManageSubscription &&
        currentSubscription.isEffective &&
        currentSubscription.endsAt !== null;
    const workspaceUsagePercent =
        workspaceQuota.limit !== null && workspaceQuota.limit > 0
            ? Math.min(
                  100,
                  Math.round(
                      (workspaceQuota.used / workspaceQuota.limit) * 100,
                  ),
              )
            : 0;
    const startMonthlyPrice =
        plans.find((plan) => plan.code === 'start')?.monthlyPriceAmount ?? null;

    const chooseDowngrade = (planCode: string) => {
        const plan = plans.find((item) => item.code === planCode);
        const limit = plan?.businessWorkspaceLimit ?? 0;
        downgradeForm.setData({
            plan: planCode,
            retained_workspace_ids:
                downgradeWorkspaces.length <= limit
                    ? downgradeWorkspaces.map((workspace) => workspace.id)
                    : [],
        });
        downgradeForm.clearErrors();
    };

    const toggleRetainedWorkspace = (workspaceId: number, checked: boolean) => {
        const next = new Set(downgradeForm.data.retained_workspace_ids);
        if (checked) next.add(workspaceId);
        else next.delete(workspaceId);
        downgradeForm.setData('retained_workspace_ids', Array.from(next));
    };

    const cancelDowngrade = () => {
        downgradeForm.setData({ plan: '', retained_workspace_ids: [] });
        downgradeForm.clearErrors();
    };

    const submitDowngrade = () => {
        if (
            !selectedDowngradePlan ||
            !retainedSelectionValid ||
            downgradeForm.processing
        )
            return;
        downgradeForm.post('/subscription/downgrade', {
            preserveScroll: true,
            onSuccess: () => cancelDowngrade(),
        });
    };

    const startCheckout = (planCode: string) => {
        checkout.transform(() => ({
            plan: planCode,
            billing_interval: billingInterval,
        }));
        checkout.post('/plans/checkout');
    };

    const startDirectDebit = (planCode: string) => {
        directDebit.transform((data) => ({ ...data, plan: planCode }));
        directDebit.post('/plans/checkout/direct-debit');
    };

    const startStripeCheckout = (planCode: string) => {
        stripeCheckout.transform(() => ({
            plan: planCode,
            billing_interval: billingInterval,
        }));
        stripeCheckout.post('/plans/checkout/stripe');
    };

    const scheduleCancellation = () => {
        if (!canManageCancellation || cancelSubscription.processing) return;

        cancelSubscription.post('/subscription/cancellation', {
            preserveScroll: true,
            onSuccess: () => setShowCancellationConfirmation(false),
        });
    };

    const resumeSubscriptionRenewal = () => {
        if (!canManageCancellation || resumeSubscription.processing) return;

        resumeSubscription.post('/subscription/cancellation/resume', {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="پلن‌های لنیا" />

            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--finance mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8"
            >
                <header className="relative isolate overflow-hidden rounded-3xl border border-slate-200/80 bg-gradient-to-br from-white via-white to-slate-50/90 p-5 shadow-sm sm:p-7 dark:border-slate-800 dark:from-slate-900 dark:via-slate-900 dark:to-slate-950">
                    <Button variant="ghost" asChild>
                        <Link href="/dashboard">
                            <ArrowRight className="ml-2 size-4" />
                            بازگشت به داشبورد
                        </Link>
                    </Button>

                    <div className="space-y-2">
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Layers3 className="size-4" />
                            پلن‌های لنیا
                        </div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl dark:text-white">
                            از فضای شخصی رایگان تا مدیریت چند کسب‌وکار؛ همه در
                            لنیا
                        </h1>
                        <p className="max-w-3xl text-sm leading-7 text-muted-foreground">
                            با نیاز امروزتان شروع کنید و همراه رشد کسب‌وکارتان
                            ظرفیت بیشتری بگیرید. در تمام پلن‌های تجاری، همه
                            نقش‌ها، گزارش‌های پیشرفته و پشتیبانی برخط در دسترس‌اند؛
                            برای تراکنش‌ها، اسناد و گردش مالی نیز سقف اشتراکی
                            ندارید.
                        </p>
                        <div className="mt-4 flex flex-wrap gap-2 text-xs font-medium">
                            <span className="rounded-full border border-emerald-500/30 bg-emerald-500/5 px-3 py-1.5 text-emerald-700 dark:text-emerald-300">
                                فضای شخصی همیشه رایگان
                            </span>
                            <span className="rounded-full border px-3 py-1.5">
                                ۱۳ ماژول پایه در پلن‌های تجاری
                            </span>
                            <span className="rounded-full border px-3 py-1.5">
                                پشتیبانی برخط در همه پلن‌ها
                            </span>
                        </div>
                    </div>
                </header>

                <section
                    className="grid gap-4 lg:grid-cols-2 xl:grid-cols-3"
                    aria-label="وضعیت اشتراک و مصرف ظرفیت"
                >
                    <Card className="h-full">
                        <CardHeader>
                            <CardTitle>وضعیت اشتراک</CardTitle>
                            <CardDescription>
                                وضعیت فعلی حساب و بازه اعتبار پلن
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        پلن ثبت‌شده
                                    </p>
                                    <p className="mt-1 text-lg font-bold">
                                        {currentSubscription.plan?.name ??
                                            'اشتراکی ثبت نشده است'}
                                    </p>
                                    {currentSubscription.plan?.tagline && (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {currentSubscription.plan.tagline}
                                        </p>
                                    )}
                                </div>
                                <span
                                    className={
                                        currentSubscription.isEffective
                                            ? 'rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1 text-xs font-medium text-emerald-700 dark:text-emerald-300'
                                            : 'rounded-full border px-3 py-1 text-xs text-muted-foreground'
                                    }
                                >
                                    {subscriptionStatusLabel(
                                        currentSubscription.status,
                                        currentSubscription.isEffective,
                                    )}
                                </span>
                            </div>
                            <div className="grid gap-3 border-t pt-4 sm:grid-cols-2">
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        شروع اعتبار
                                    </p>
                                    <p className="mt-1 text-sm font-medium">
                                        {formatHistoryDate(
                                            currentSubscription.startsAt,
                                        )}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        پایان اعتبار
                                    </p>
                                    <p className="mt-1 text-sm font-medium">
                                        {currentSubscription.endsAt
                                            ? formatHistoryDate(
                                                  currentSubscription.endsAt,
                                              )
                                            : 'بدون تاریخ پایان ثبت‌شده'}
                                    </p>
                                </div>
                            </div>
                            {currentSubscription.cancelAtPeriodEnd && (
                                <p
                                    className="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-xs leading-6 text-amber-800 dark:text-amber-200"
                                    role="status"
                                >
                                    لغو اشتراک برای پایان دوره فعلی زمان‌بندی شده
                                    است؛ تا آن زمان وضعیت و دسترسی مطابق اعتبار
                                    فعلی باقی می‌ماند.
                                </p>
                            )}
                            {canManageCancellation && (
                                <div className="space-y-3 border-t pt-4">
                                    {currentSubscription.cancelAtPeriodEnd ? (
                                        <>
                                            <p className="text-xs leading-6 text-muted-foreground">
                                                تمدید بعدی متوقف شده است. تا
                                                پایان اعتبار فعلی در{' '}
                                                {formatHistoryDate(
                                                    currentSubscription.endsAt,
                                                )}{' '}
                                                به امکانات اشتراک دسترسی دارید.
                                            </p>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={
                                                    resumeSubscription.processing
                                                }
                                                onClick={
                                                    resumeSubscriptionRenewal
                                                }
                                            >
                                                {resumeSubscription.processing
                                                    ? 'در حال ثبت…'
                                                    : 'ادامه اشتراک و تمدید بعدی'}
                                            </Button>
                                            {resumeSubscription.errors
                                                .subscription && (
                                                <p
                                                    className="text-xs text-destructive"
                                                    role="alert"
                                                >
                                                    {
                                                        resumeSubscription
                                                            .errors.subscription
                                                    }
                                                </p>
                                            )}
                                        </>
                                    ) : (
                                        <>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() => {
                                                    cancelSubscription.clearErrors();
                                                    setShowCancellationConfirmation(
                                                        true,
                                                    );
                                                }}
                                            >
                                                لغو اشتراک در پایان دوره
                                            </Button>
                                            {showCancellationConfirmation && (
                                                <div
                                                    className="space-y-3 rounded-xl border border-amber-500/30 bg-amber-500/5 p-4"
                                                    role="alertdialog"
                                                    aria-modal="true"
                                                    aria-labelledby="subscription-cancellation-title"
                                                    aria-describedby="subscription-cancellation-description"
                                                >
                                                    <h3
                                                        id="subscription-cancellation-title"
                                                        className="text-sm font-bold"
                                                    >
                                                        لغو اشتراک را تأیید
                                                        می‌کنید؟
                                                    </h3>
                                                    <p
                                                        id="subscription-cancellation-description"
                                                        className="text-xs leading-6 text-muted-foreground"
                                                    >
                                                        اشتراک اکنون قطع نمی‌شود.
                                                        دسترسی شما تا پایان دوره
                                                        فعلی (
                                                        {formatHistoryDate(
                                                            currentSubscription.endsAt,
                                                        )}
                                                        ) باقی می‌ماند و پس از آن
                                                        تمدید انجام نخواهد شد.
                                                    </p>
                                                    {cancelSubscription.errors
                                                        .subscription && (
                                                        <p
                                                            className="text-xs text-destructive"
                                                            role="alert"
                                                        >
                                                            {
                                                                cancelSubscription
                                                                    .errors
                                                                    .subscription
                                                            }
                                                        </p>
                                                    )}
                                                    <div className="flex flex-wrap gap-2">
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            disabled={
                                                                cancelSubscription.processing
                                                            }
                                                            onClick={() =>
                                                                setShowCancellationConfirmation(
                                                                    false,
                                                                )
                                                            }
                                                        >
                                                            بازگشت
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="destructive"
                                                            disabled={
                                                                cancelSubscription.processing
                                                            }
                                                            onClick={
                                                                scheduleCancellation
                                                            }
                                                        >
                                                            {cancelSubscription.processing
                                                                ? 'در حال ثبت…'
                                                                : 'تأیید لغو در پایان دوره'}
                                                        </Button>
                                                    </div>
                                                </div>
                                            )}
                                        </>
                                    )}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="h-full">
                        <CardHeader>
                            <CardTitle>مصرف فضاهای کسب‌وکاری</CardTitle>
                            <CardDescription>
                                فضای شخصی شما رایگان است و در این سهمیه محاسبه
                                نمی‌شود.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="flex items-end justify-between gap-3">
                                <p className="text-2xl font-bold tabular-nums">
                                    {workspaceQuota.used.toLocaleString(
                                        'fa-IR',
                                    )}
                                    <span className="mr-1 text-sm font-normal text-muted-foreground">
                                        {workspaceQuota.limit === null
                                            ? 'فضا'
                                            : 'از ' +
                                              workspaceQuota.limit.toLocaleString(
                                                  'fa-IR',
                                              )}
                                    </span>
                                </p>
                                <span className="text-xs text-muted-foreground">
                                    {workspaceQuota.mode === 'none'
                                        ? 'ظرفیت در این پلن فعال نیست'
                                        : workspaceQuota.limit === null
                                          ? 'ظرفیت چندفضایی'
                                          : workspaceQuota.remaining === 0
                                            ? 'ظرفیت تکمیل شده'
                                            : workspaceQuota.remaining === null
                                              ? 'ظرفیت تعریف نشده'
                                              : workspaceQuota.remaining.toLocaleString(
                                                    'fa-IR',
                                                ) + ' فضای باقی‌مانده'}
                                </span>
                            </div>
                            {workspaceQuota.limit !== null &&
                                workspaceQuota.limit > 0 && (
                                    <div
                                        className="h-2.5 overflow-hidden rounded-full bg-muted"
                                        role="progressbar"
                                        aria-label="درصد مصرف ظرفیت فضاهای کسب‌وکاری"
                                        aria-valuemin={0}
                                        aria-valuemax={workspaceQuota.limit}
                                        aria-valuenow={Math.min(
                                            workspaceQuota.used,
                                            workspaceQuota.limit,
                                        )}
                                    >
                                        <div
                                            className="h-full rounded-full bg-primary transition-[width]"
                                            style={{
                                                width:
                                                    workspaceUsagePercent + '%',
                                            }}
                                        />
                                    </div>
                                )}
                            {workspaceQuota.exceeded && (
                                <p
                                    className="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-xs leading-6 text-amber-800 dark:text-amber-200"
                                    role="status"
                                >
                                    تعداد فضاهای موجود از ظرفیت پلن بیشتر است.
                                    فضاهای انتخاب‌نشده فقط‌خواندنی هستند و هیچ
                                    داده‌ای حذف نشده است.
                                </p>
                            )}
                            {workspaceQuota.mode === 'none' && (
                                <p className="text-xs leading-6 text-muted-foreground">
                                    برای ایجاد یا فعال‌سازی فضای کسب‌وکاری، یکی از
                                    پلن‌های دارای ظرفیت را انتخاب کنید.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="h-full">
                        <CardHeader>
                            <CardTitle>فضای ذخیره‌سازی فایل‌ها</CardTitle>
                            <CardDescription>
                                ظرفیت میان فضای شخصی و تمام فضاهای کاری این حساب
                                مشترک است.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {currentSubscription.storage.configured &&
                            currentSubscription.storage.limitBytes !== null ? (
                                <>
                                    <div className="flex items-end justify-between gap-3">
                                        <p className="text-2xl font-bold tabular-nums">
                                            {formatStorageBytes(
                                                currentSubscription.storage
                                                    .usedBytes,
                                            )}
                                            <span className="mr-1 text-sm font-normal text-muted-foreground">
                                                از{' '}
                                                {formatStorageBytes(
                                                    currentSubscription.storage
                                                        .limitBytes,
                                                )}
                                            </span>
                                        </p>
                                        <span className="text-xs text-muted-foreground">
                                            {currentSubscription.storage
                                                .remainingBytes === 0
                                                ? 'ظرفیت تکمیل شده'
                                                : formatStorageBytes(
                                                      currentSubscription
                                                          .storage
                                                          .remainingBytes ?? 0,
                                                  ) + ' باقی‌مانده'}
                                        </span>
                                    </div>
                                    <div
                                        className="h-2.5 overflow-hidden rounded-full bg-muted"
                                        role="progressbar"
                                        aria-label="درصد مصرف فضای ذخیره‌سازی فایل‌های حساب"
                                        aria-valuemin={0}
                                        aria-valuemax={100}
                                        aria-valuenow={
                                            currentSubscription.storage
                                                .percentUsed ?? 0
                                        }
                                    >
                                        <div
                                            className="h-full rounded-full bg-primary transition-[width]"
                                            style={{
                                                width:
                                                    (currentSubscription.storage
                                                        .percentUsed ?? 0) +
                                                    '%',
                                            }}
                                        />
                                    </div>
                                    {currentSubscription.storage.usedBytes >
                                        currentSubscription.storage
                                            .limitBytes && (
                                        <p
                                            className="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-xs leading-6 text-amber-800 dark:text-amber-200"
                                            role="status"
                                        >
                                            مصرف فعلی از سهمیه پلن بیشتر است.
                                            فایل‌های قبلی حذف نمی‌شوند؛ بارگذاری
                                            جدید تا آزادشدن فضا یا ارتقای پلن
                                            متوقف خواهد بود.
                                        </p>
                                    )}
                                </>
                            ) : (
                                <p className="rounded-lg border border-dashed p-4 text-sm leading-7 text-muted-foreground">
                                    {currentSubscription.storage.planCode ===
                                    'enterprise'
                                        ? 'ظرفیت ذخیره‌سازی سازمانی پس از تنظیم قرارداد توسط مدیر لنیا فعال می‌شود.'
                                        : 'برای مشاهده ظرفیت ذخیره‌سازی، ابتدا یک اشتراک فعال و دارای سهمیه انتخاب کنید.'}
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </section>

                {canManageSubscription && (
                    <section
                        className="grid gap-4 xl:grid-cols-2"
                        aria-label="تاریخچه اشتراک و پرداخت"
                    >
                        <Card>
                            <CardHeader>
                                <CardTitle>تاریخچه اشتراک</CardTitle>
                                <CardDescription>
                                    تغییرات ثبت‌شده و غیرقابل‌حذف اشتراک حساب
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {subscriptionHistory.length === 0 ? (
                                    <p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
                                        هنوز رویدادی برای اشتراک ثبت نشده است.
                                    </p>
                                ) : (
                                    <ol className="space-y-3">
                                        {subscriptionHistory.map((event) => (
                                            <li
                                                key={event.id}
                                                className="rounded-xl border p-3"
                                            >
                                                <div className="flex flex-wrap items-start justify-between gap-2">
                                                    <p className="text-sm font-semibold">
                                                        {event.label}
                                                    </p>
                                                    <time className="text-xs text-muted-foreground">
                                                        {formatHistoryDate(
                                                            event.occurredAt,
                                                        )}
                                                    </time>
                                                </div>
                                                {(event.fromPlanName ||
                                                    event.toPlanName) && (
                                                    <p className="mt-2 text-xs text-muted-foreground">
                                                        {event.fromPlanName ??
                                                            'بدون پلن قبلی'}
                                                        {' ← '}
                                                        {event.toPlanName ??
                                                            'بدون پلن مقصد'}
                                                    </p>
                                                )}
                                            </li>
                                        ))}
                                    </ol>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>تاریخچه پرداخت‌ها</CardTitle>
                                <CardDescription>
                                    حداکثر ۲۰ سند اخیر این حساب؛ شناسه‌های داخلی
                                    و اطلاعات اتصال درگاه نمایش داده نمی‌شوند.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {paymentHistory.length === 0 ? (
                                    <p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
                                        هنوز سند پرداختی برای این حساب ثبت نشده
                                        است.
                                    </p>
                                ) : (
                                    <ol className="space-y-3">
                                        {paymentHistory.map((payment) => (
                                            <li
                                                key={payment.id}
                                                className="rounded-xl border p-3"
                                            >
                                                <div className="flex flex-wrap items-start justify-between gap-2">
                                                    <div>
                                                        <p className="text-sm font-semibold">
                                                            {payment.planName ??
                                                                'پلن اشتراک'}
                                                        </p>
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            {
                                                                payment.providerName
                                                            }
                                                            {' · '}
                                                            {
                                                                payment.billingInterval
                                                            }
                                                            {payment.invoiceNumber
                                                                ? ' · فاکتور ' +
                                                                  payment.invoiceNumber
                                                                : ''}
                                                        </p>
                                                    </div>
                                                    <span
                                                        className="rounded-full border px-2.5 py-1 text-xs"
                                                        data-payment-status={
                                                            payment.status
                                                        }
                                                    >
                                                        {payment.statusLabel}
                                                    </span>
                                                </div>
                                                <div className="mt-3 flex flex-wrap items-end justify-between gap-2">
                                                    <p className="font-bold tabular-nums">
                                                        {formatPlanPrice(
                                                            payment.amount,
                                                            payment.currency,
                                                        )}
                                                    </p>
                                                    <time className="text-xs text-muted-foreground">
                                                        {formatHistoryDate(
                                                            payment.paidAt ??
                                                                payment.createdAt,
                                                        )}
                                                    </time>
                                                </div>
                                                {payment.refundedAt && (
                                                    <p className="mt-2 text-xs text-muted-foreground">
                                                        بازپرداخت:{' '}
                                                        {formatHistoryDate(
                                                            payment.refundedAt,
                                                        )}
                                                    </p>
                                                )}
                                            </li>
                                        ))}
                                    </ol>
                                )}
                            </CardContent>
                        </Card>
                    </section>
                )}

                {plans.length > 0 ? (
                    <>
                        <div
                            className="flex flex-wrap items-center gap-2"
                            role="group"
                            aria-label="دوره پرداخت"
                        >
                            <Button
                                type="button"
                                variant={
                                    billingInterval === 'month'
                                        ? 'default'
                                        : 'outline'
                                }
                                onClick={() => setBillingInterval('month')}
                            >
                                پرداخت ماهانه
                            </Button>
                            <Button
                                type="button"
                                variant={
                                    billingInterval === 'year'
                                        ? 'default'
                                        : 'outline'
                                }
                                onClick={() => setBillingInterval('year')}
                            >
                                پرداخت سالانه
                            </Button>
                            <span className="text-xs leading-6 text-muted-foreground">
                                پرداخت سالانه با تخفیف واقعی محاسبه می‌شود؛ مبلغ
                                نهایی یک‌جا و معادل ماهانه شفاف نمایش داده خواهد
                                شد.
                            </span>
                        </div>
                        <section className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
                            {plans.map((plan) => {
                                const isCurrent = plan.code === currentPlanCode;
                                const isDowngrade = plan.isDowngrade;
                                const selectedPrice =
                                    billingInterval === 'year'
                                        ? plan.yearlyPriceAmount
                                        : plan.monthlyPriceAmount;
                                const annualSavings =
                                    plan.monthlyPriceAmount !== null &&
                                    plan.yearlyPriceAmount !== null
                                        ? plan.monthlyPriceAmount * 12 -
                                          plan.yearlyPriceAmount
                                        : null;
                                const annualDiscountPercent =
                                    annualSavings !== null &&
                                    plan.monthlyPriceAmount !== null &&
                                    plan.monthlyPriceAmount > 0
                                        ? Math.round(
                                              (annualSavings /
                                                  (plan.monthlyPriceAmount *
                                                      12)) *
                                                  100,
                                          )
                                        : null;
                                const isPersonal = plan.code === 'personal';
                                const isEnterprise = plan.code === 'enterprise';
                                const workspaceCount =
                                    plan.businessWorkspaceLimit ?? 0;
                                const workspaceUnitPrice =
                                    plan.monthlyPriceAmount !== null &&
                                    workspaceCount > 0
                                        ? Math.round(
                                              plan.monthlyPriceAmount /
                                                  workspaceCount,
                                          )
                                        : null;
                                const workspaceCostAdvantage =
                                    workspaceUnitPrice !== null &&
                                    startMonthlyPrice !== null &&
                                    startMonthlyPrice > 0 &&
                                    plan.code !== 'start'
                                        ? Math.round(
                                              (1 -
                                                  workspaceUnitPrice /
                                                      startMonthlyPrice) *
                                                  100,
                                          )
                                        : null;
                                const vandarPurchasable =
                                    !isDowngrade &&
                                    (billingInterval === 'year'
                                        ? plan.yearlyPurchasable
                                        : plan.purchasable);
                                const stripePurchasable =
                                    !isDowngrade &&
                                    (billingInterval === 'year'
                                        ? plan.stripeYearlyPurchasable
                                        : plan.stripeMonthlyPurchasable);
                                const directDebitPurchasable =
                                    directDebitEnabled &&
                                    plan.directDebitPurchasable &&
                                    !isCurrent &&
                                    !isDowngrade &&
                                    billingInterval === 'month';

                                return (
                                    <Card
                                        key={plan.code}
                                        className={
                                            isCurrent
                                                ? 'border-primary/60 ring-1 ring-primary/15'
                                                : plan.code === 'growth_3'
                                                  ? 'border-primary/40 shadow-md shadow-primary/5'
                                                  : ''
                                        }
                                    >
                                        <CardHeader>
                                            <div className="flex min-h-7 items-center justify-between gap-2">
                                                <span className="text-xs text-muted-foreground">
                                                    سطح {plan.level}
                                                </span>
                                                {isCurrent && (
                                                    <span className="rounded-full bg-primary/10 px-3 py-1 text-xs font-medium text-primary">
                                                        پلن فعلی شما
                                                    </span>
                                                )}
                                                {!isCurrent &&
                                                    plan.code ===
                                                        'growth_3' && (
                                                        <span className="rounded-full bg-primary/10 px-3 py-1 text-xs font-medium text-primary">
                                                            بیشترین تخفیف سالانه
                                                        </span>
                                                    )}
                                                {!isCurrent &&
                                                    plan.code ===
                                                        'professional' && (
                                                        <span className="rounded-full bg-muted px-3 py-1 text-xs font-medium">
                                                            کمترین هزینه هر فضا
                                                        </span>
                                                    )}
                                            </div>

                                            <CardTitle className="text-2xl">
                                                {plan.name}
                                            </CardTitle>
                                            <CardDescription className="min-h-10 leading-6">
                                                {plan.tagline}
                                            </CardDescription>
                                        </CardHeader>

                                        <CardContent className="space-y-4">
                                            {plan.description && (
                                                <p className="min-h-16 text-sm leading-6 text-muted-foreground">
                                                    {plan.description}
                                                </p>
                                            )}

                                            <div className="space-y-3 border-t pt-4 text-sm">
                                                <div className="rounded-lg bg-muted/50 p-3">
                                                    <p className="text-xl font-bold">
                                                        {isPersonal
                                                            ? 'رایگان'
                                                            : isEnterprise
                                                              ? 'قیمت توافقی'
                                                              : formatPlanPrice(
                                                                    selectedPrice,
                                                                    plan.priceCurrency,
                                                                )}
                                                    </p>
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        {isPersonal
                                                            ? 'دائمی؛ پس از ثبت‌نام به‌صورت پیش‌فرض فعال می‌شود.'
                                                            : isEnterprise
                                                              ? 'پیشنهاد اختصاصی بر اساس نیاز سازمان'
                                                              : billingInterval ===
                                                                  'year'
                                                                ? 'مبلغ کل یک سال؛ پرداخت به‌صورت یک‌جا'
                                                                : 'پرداخت ماهانه'}
                                                    </p>
                                                    {billingInterval ===
                                                        'year' &&
                                                        !isPersonal &&
                                                        !isEnterprise &&
                                                        plan.yearlyPriceAmount !==
                                                            null && (
                                                            <p className="mt-1 text-xs text-muted-foreground">
                                                                معادل ماهانه{' '}
                                                                {formatPlanPrice(
                                                                    Math.round(
                                                                        plan.yearlyPriceAmount /
                                                                            12,
                                                                    ),
                                                                    plan.priceCurrency,
                                                                )}{' '}
                                                                · مبلغ قابل
                                                                پرداخت سالانه{' '}
                                                                {formatPlanPrice(
                                                                    plan.yearlyPriceAmount,
                                                                    plan.priceCurrency,
                                                                )}
                                                            </p>
                                                        )}
                                                    {selectedPrice !== null && (
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            {plan.taxInclusive
                                                                ? 'قیمت ثبت‌شده شامل مالیات است.'
                                                                : 'مالیات، در صورت تعلق، جداگانه در صورتحساب مشخص می‌شود.'}
                                                        </p>
                                                    )}
                                                    {billingInterval ===
                                                        'year' &&
                                                        annualSavings !==
                                                            null &&
                                                        annualSavings > 0 &&
                                                        annualDiscountPercent !==
                                                            null && (
                                                            <div className="mt-2 rounded-lg border border-emerald-500/25 bg-emerald-500/5 p-2 text-xs text-emerald-800 dark:text-emerald-300">
                                                                <p className="font-bold">
                                                                    {annualDiscountPercent.toLocaleString(
                                                                        'fa-IR',
                                                                    )}
                                                                    ٪ تخفیف
                                                                    واقعی پرداخت
                                                                    سالانه
                                                                </p>
                                                                <p className="mt-1">
                                                                    {formatPlanPrice(
                                                                        annualSavings,
                                                                        plan.priceCurrency,
                                                                    )}{' '}
                                                                    صرفه‌جویی
                                                                    نسبت به ۱۲
                                                                    پرداخت
                                                                    ماهانه
                                                                </p>
                                                            </div>
                                                        )}
                                                    {workspaceUnitPrice !==
                                                        null && (
                                                        <p className="mt-2 text-xs leading-5 text-muted-foreground">
                                                            میانگین هزینه ماهانه
                                                            هر فضای کاری:{' '}
                                                            <span className="font-semibold text-foreground">
                                                                {formatPlanPrice(
                                                                    workspaceUnitPrice,
                                                                    plan.priceCurrency,
                                                                )}
                                                            </span>
                                                            {workspaceCostAdvantage !==
                                                                null &&
                                                                workspaceCostAdvantage >
                                                                    0 &&
                                                                ' · ' +
                                                                    workspaceCostAdvantage.toLocaleString(
                                                                        'fa-IR',
                                                                    ) +
                                                                    '٪ اقتصادی‌تر از شروع'}
                                                        </p>
                                                    )}
                                                </div>
                                                <div className="flex items-start gap-2">
                                                    {plan.personalFinanceEnabled ? (
                                                        <Check
                                                            aria-hidden="true"
                                                            className="mt-0.5 size-4 shrink-0 text-primary"
                                                        />
                                                    ) : (
                                                        <CircleX
                                                            aria-hidden="true"
                                                            className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                                        />
                                                    )}
                                                    <span>
                                                        {plan.personalFinanceEnabled
                                                            ? 'فضای شخصی و امور مالی آن، رایگان و دائمی'
                                                            : 'فضای شخصی رایگان و دائمی'}
                                                    </span>
                                                </div>
                                                <div className="flex items-start gap-2">
                                                    {plan.businessWorkspaceMode ===
                                                        'none' &&
                                                    !isEnterprise ? (
                                                        <CircleX
                                                            aria-hidden="true"
                                                            className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                                        />
                                                    ) : (
                                                        <Check
                                                            aria-hidden="true"
                                                            className="mt-0.5 size-4 shrink-0 text-primary"
                                                        />
                                                    )}
                                                    <span>
                                                        {isEnterprise
                                                            ? 'ظرفیت فضای کاری بر اساس قرارداد سازمانی'
                                                            : businessWorkspaceText(
                                                                  plan,
                                                              )}
                                                    </span>
                                                </div>
                                                {plan.storageLimitBytes !==
                                                    null && (
                                                    <div className="flex items-start gap-2">
                                                        <Check
                                                            aria-hidden="true"
                                                            className="mt-0.5 size-4 shrink-0 text-primary"
                                                        />
                                                        <span>
                                                            {formatStorageBytes(
                                                                plan.storageLimitBytes,
                                                            )}{' '}
                                                            فضای ذخیره‌سازی مشترک
                                                            فایل‌های حساب
                                                        </span>
                                                    </div>
                                                )}
                                                {!isPersonal &&
                                                    !isEnterprise &&
                                                    plan.memberLimit !==
                                                        null && (
                                                        <div className="flex items-start gap-2">
                                                            <Check
                                                                aria-hidden="true"
                                                                className="mt-0.5 size-4 shrink-0 text-primary"
                                                            />
                                                            <span>
                                                                حداکثر{' '}
                                                                {plan.memberLimit.toLocaleString(
                                                                    'fa-IR',
                                                                )}{' '}
                                                                عضو برای هر فضای
                                                                کاری
                                                            </span>
                                                        </div>
                                                    )}
                                                {!isPersonal &&
                                                    !isEnterprise &&
                                                    plan.branchLimit !==
                                                        null && (
                                                        <div className="flex items-start gap-2">
                                                            <Check
                                                                aria-hidden="true"
                                                                className="mt-0.5 size-4 shrink-0 text-primary"
                                                            />
                                                            <span>
                                                                سقف{' '}
                                                                {plan.branchLimit.toLocaleString(
                                                                    'fa-IR',
                                                                )}{' '}
                                                                شعبه برای هر
                                                                فضای کاری
                                                            </span>
                                                        </div>
                                                    )}
                                                {!isPersonal &&
                                                    !isEnterprise &&
                                                    (plan.memberLimit ===
                                                        null ||
                                                        plan.branchLimit ===
                                                            null) && (
                                                        <p className="rounded-lg border border-dashed p-3 text-xs leading-6 text-muted-foreground">
                                                            {[
                                                                plan.memberLimit ===
                                                                null
                                                                    ? 'سقف اعضا'
                                                                    : null,
                                                                plan.branchLimit ===
                                                                null
                                                                    ? 'سقف شعب'
                                                                    : null,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(
                                                                    ' و ',
                                                                )}{' '}
                                                            در تعریف تجاری این
                                                            پلن هنوز نهایی نشده
                                                            است؛ خالی بودن این
                                                            مقدار به‌معنای
                                                            نامحدود بودن نیست.
                                                        </p>
                                                    )}
                                                {isPersonal ? (
                                                    <div className="space-y-2 rounded-lg border border-emerald-500/20 p-3 text-sm">
                                                        <p className="font-semibold">
                                                            امکانات فضای شخصی
                                                        </p>
                                                        <p>
                                                            ۳۰ درخواست Flame
                                                            اولیه برای حساب،
                                                            بدون بازنشانی دوره‌ای
                                                        </p>
                                                        <p>
                                                            ثبت تراکنش و گردش
                                                            مالی شخصی بدون سقف
                                                            اشتراکی
                                                        </p>
                                                        <p>
                                                            پشتیبانی برخط برای
                                                            همه کاربران لنیا
                                                        </p>
                                                        <p>
                                                            فعال‌سازی خودکار پس
                                                            از ثبت‌نام؛ بدون نیاز
                                                            به خرید
                                                        </p>
                                                    </div>
                                                ) : isEnterprise ? (
                                                    <div className="space-y-2 rounded-lg border p-3 text-sm">
                                                        <p className="font-semibold">
                                                            پیکربندی اختصاصی
                                                            سازمان
                                                        </p>
                                                        <p className="text-muted-foreground">
                                                            تعداد فضاها، اعضا،
                                                            شعب، ظرفیت
                                                            ذخیره‌سازی، ماژول‌ها و
                                                            خدمات بر اساس نیاز و
                                                            قرارداد سازمان تعیین
                                                            می‌شود.
                                                        </p>
                                                    </div>
                                                ) : (
                                                    <details
                                                        className="rounded-lg border p-3"
                                                        open
                                                    >
                                                        <summary className="cursor-pointer text-sm font-semibold">
                                                            امکانات همراه پلن
                                                        </summary>
                                                        <ul className="mt-3 space-y-2 text-xs leading-6">
                                                            <li>
                                                                تمام نقش‌ها و
                                                                سطح‌های دسترسی
                                                                فعال
                                                            </li>
                                                            <li>
                                                                گزارش‌های پیشرفته
                                                                و ۱۳ ماژول پایه
                                                            </li>
                                                            <li>
                                                                بدون سقف اشتراکی
                                                                برای ثبت اسناد،
                                                                رسیدها، چک‌ها و
                                                                تراکنش‌ها
                                                            </li>
                                                            <li>
                                                                بدون سقف اشتراکی
                                                                برای عملیات
                                                                روزانه و گردش
                                                                مالی
                                                            </li>
                                                            <li>
                                                                استفاده از Flame
                                                                بدون سقف پلنی؛
                                                                مطابق سیاست فعلی
                                                                لنیا
                                                            </li>
                                                            <li>
                                                                پشتیبانی برخط در
                                                                تمام روزهای
                                                                استفاده از
                                                                اشتراک
                                                            </li>
                                                        </ul>
                                                        <div className="mt-3 flex flex-wrap gap-2 border-t pt-3">
                                                            {plan.workspaceModules.map(
                                                                (module) => (
                                                                    <span
                                                                        key={
                                                                            module.key
                                                                        }
                                                                        className="rounded-full bg-muted px-2.5 py-1 text-xs"
                                                                    >
                                                                        {
                                                                            module.label
                                                                        }
                                                                    </span>
                                                                ),
                                                            )}
                                                        </div>
                                                    </details>
                                                )}
                                            </div>
                                        </CardContent>

                                        <CardFooter className="flex-col items-stretch gap-2">
                                            {isEnterprise ? (
                                                <div className="rounded-lg border border-primary/20 bg-primary/5 p-3 text-center text-sm leading-6">
                                                    برای دریافت ظرفیت و قیمت
                                                    اختصاصی، با پشتیبانی لنیا
                                                    تماس بگیرید.
                                                </div>
                                            ) : isPersonal ? (
                                                <div className="rounded-lg border border-emerald-500/20 bg-emerald-500/5 p-3 text-center text-sm font-medium text-emerald-800 dark:text-emerald-300">
                                                    فضای شخصی رایگان شما به‌صورت
                                                    پیش‌فرض فعال است.
                                                </div>
                                            ) : isDowngrade &&
                                              canManageSubscription ? (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    onClick={() =>
                                                        chooseDowngrade(
                                                            plan.code,
                                                        )
                                                    }
                                                >
                                                    انتخاب فضاهای باقی‌مانده
                                                </Button>
                                            ) : (
                                                <Button
                                                    type="button"
                                                    variant={
                                                        isCurrent
                                                            ? 'outline'
                                                            : 'default'
                                                    }
                                                    disabled={
                                                        isCurrent ||
                                                        isDowngrade ||
                                                        !vandarPurchasable ||
                                                        selectedPrice ===
                                                            null ||
                                                        selectedPrice < 1000 ||
                                                        checkout.processing
                                                    }
                                                    onClick={() =>
                                                        startCheckout(plan.code)
                                                    }
                                                >
                                                    {isCurrent
                                                        ? 'پلن فعال'
                                                        : isDowngrade
                                                          ? 'تنزل از مسیر انتخاب فضاها'
                                                          : !vandarCheckoutEnabled
                                                            ? 'پرداخت پس از تأیید پذیرنده فعال می‌شود'
                                                            : !vandarPurchasable
                                                              ? 'پرداخت این دوره برای پلن تنظیم نشده است'
                                                              : checkout.processing
                                                                ? 'در حال انتقال...'
                                                                : 'پرداخت آنلاین'}
                                                </Button>
                                            )}
                                            {stripePurchasable &&
                                                !isCurrent && (
                                                    <div className="space-y-2">
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            disabled={
                                                                stripeCheckout.processing
                                                            }
                                                            onClick={() =>
                                                                startStripeCheckout(
                                                                    plan.code,
                                                                )
                                                            }
                                                        >
                                                            {stripeCheckout.processing
                                                                ? 'در حال انتقال به Stripe...'
                                                                : 'پرداخت با Stripe'}
                                                        </Button>
                                                        <p className="text-center text-xs leading-5 text-muted-foreground">
                                                            مبلغ Stripe از Price
                                                            تنظیم‌شده در حساب
                                                            پذیرنده خوانده می‌شود
                                                            و ممکن است با قیمت
                                                            ریالی نمایش‌داده‌شده
                                                            متفاوت باشد.
                                                        </p>
                                                    </div>
                                                )}
                                            {directDebitPurchasable && (
                                                <div className="space-y-2 rounded-lg border p-3">
                                                    <p className="text-sm font-medium">
                                                        تمدید خودکار از حساب
                                                        بانکی
                                                    </p>
                                                    <select
                                                        aria-label="بانک برای پرداخت خودکار"
                                                        value={
                                                            directDebit.data
                                                                .bank_code
                                                        }
                                                        onChange={(event) =>
                                                            directDebit.setData(
                                                                'bank_code',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                                    >
                                                        <option value="">
                                                            انتخاب بانک
                                                        </option>
                                                        {directDebitBanks.map(
                                                            (bank) => (
                                                                <option
                                                                    key={
                                                                        bank.code
                                                                    }
                                                                    value={
                                                                        bank.code
                                                                    }
                                                                >
                                                                    {bank.name}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                    <input
                                                        aria-label="شماره موبایل ثبت‌شده در بانک"
                                                        inputMode="numeric"
                                                        autoComplete="tel"
                                                        placeholder="شماره موبایل صاحب حساب"
                                                        value={
                                                            directDebit.data
                                                                .mobile
                                                        }
                                                        onChange={(event) =>
                                                            directDebit.setData(
                                                                'mobile',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        className="h-10 w-full rounded-md border bg-background px-3 text-sm"
                                                    />
                                                    <label className="flex items-start gap-2 text-xs leading-5">
                                                        <input
                                                            type="checkbox"
                                                            checked={
                                                                directDebit.data
                                                                    .direct_debit_consent
                                                            }
                                                            onChange={(event) =>
                                                                directDebit.setData(
                                                                    'direct_debit_consent',
                                                                    event.target
                                                                        .checked,
                                                                )
                                                            }
                                                            className="mt-1 size-4 shrink-0"
                                                        />
                                                        <span>
                                                            با فعال‌سازی این
                                                            گزینه، به وندار
                                                            اجازه می‌دهم مبلغ و
                                                            دوره اشتراک
                                                            نمایش‌داده‌شده را در
                                                            هر دوره از حساب
                                                            بانکی انتخاب‌شده
                                                            برداشت کند. این مجوز
                                                            تا زمان لغو معتبر
                                                            است و برداشت‌ها تابع
                                                            شرایط بانک و وندار
                                                            هستند. می‌توانم
                                                            تمدیدهای آینده را
                                                            لغو کنم؛ لغو، مبالغ
                                                            سررسیدشده را از بین
                                                            نمی‌برد.
                                                        </span>
                                                    </label>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        className="w-full"
                                                        disabled={
                                                            !/^09\d{9}$/.test(
                                                                directDebit.data
                                                                    .mobile,
                                                            ) ||
                                                            !directDebit.data
                                                                .bank_code ||
                                                            !directDebit.data
                                                                .direct_debit_consent ||
                                                            directDebit.processing
                                                        }
                                                        onClick={() =>
                                                            startDirectDebit(
                                                                plan.code,
                                                            )
                                                        }
                                                    >
                                                        {directDebit.processing
                                                            ? 'در حال انتقال...'
                                                            : 'فعال‌سازی تمدید خودکار'}
                                                    </Button>
                                                    <p className="text-xs leading-5 text-muted-foreground">
                                                        برداشت دوره‌ای فقط پس از
                                                        تأیید صریح شما در صفحه
                                                        بانک فعال می‌شود؛ اولین
                                                        برداشت نیز پس از تأیید
                                                        مجوز انجام خواهد شد.
                                                    </p>
                                                </div>
                                            )}
                                            {!isEnterprise &&
                                                !isPersonal &&
                                                !vandarPurchasable &&
                                                !stripePurchasable &&
                                                !directDebitPurchasable && (
                                                    <p className="text-center text-xs leading-5 text-muted-foreground">
                                                        قیمت‌گذاری و پرداخت هنوز
                                                        فعال نشده است.
                                                    </p>
                                                )}
                                        </CardFooter>
                                    </Card>
                                );
                            })}
                        </section>

                        {downgradeForm.data.plan && selectedDowngradePlan && (
                            <section
                                id="downgrade-workspace-selection"
                                className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                                aria-labelledby="downgrade-selection-title"
                            >
                                <div className="space-y-1">
                                    <h2
                                        id="downgrade-selection-title"
                                        className="text-lg font-bold"
                                    >
                                        انتخاب فضاهای قابل‌نوشتن در پلن{' '}
                                        {selectedDowngradePlan.name}
                                    </h2>
                                    <p className="text-sm leading-6 text-muted-foreground">
                                        {needsRetentionSelection
                                            ? `تا سقف ${retainedLimit.toLocaleString('fa-IR')} فضا را انتخاب کنید. فضاهای انتخاب‌نشده فقط‌خواندنی می‌شوند؛ هیچ اطلاعاتی حذف نمی‌شود و فضاهای آرشیوشده نیز در سهمیه محاسبه می‌شوند.`
                                            : 'تمام فضاهای فعلی در ظرفیت پلن مقصد جا می‌گیرند و پس از تنزل قابل‌نوشتن باقی می‌مانند.'}
                                    </p>
                                    <p
                                        className="text-xs text-muted-foreground"
                                        aria-live="polite"
                                    >
                                        {needsRetentionSelection
                                            ? `انتخاب‌شده: ${retainedCount.toLocaleString('fa-IR')} از ${retainedLimit.toLocaleString('fa-IR')}`
                                            : `همه ${downgradeWorkspaces.length.toLocaleString('fa-IR')} فضای موجود حفظ می‌شوند.`}
                                    </p>
                                </div>

                                {downgradeWorkspaces.length > 0 ? (
                                    <div className="grid gap-3 md:grid-cols-2">
                                        {downgradeWorkspaces.map(
                                            (workspace) => {
                                                const checked =
                                                    downgradeForm.data.retained_workspace_ids.includes(
                                                        workspace.id,
                                                    );
                                                const blocked =
                                                    !checked &&
                                                    retainedCount >=
                                                        retainedLimit;

                                                return (
                                                    <label
                                                        key={workspace.id}
                                                        className="flex items-start gap-3 rounded-xl border p-3 transition-colors hover:bg-muted/40"
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            checked={checked}
                                                            disabled={
                                                                !needsRetentionSelection ||
                                                                blocked ||
                                                                downgradeForm.processing
                                                            }
                                                            onChange={(event) =>
                                                                toggleRetainedWorkspace(
                                                                    workspace.id,
                                                                    event.target
                                                                        .checked,
                                                                )
                                                            }
                                                            className="mt-1 size-4 shrink-0"
                                                        />
                                                        <span className="min-w-0 flex-1">
                                                            <span className="flex flex-wrap items-center gap-2 font-medium">
                                                                <span className="break-words">
                                                                    {
                                                                        workspace.name
                                                                    }
                                                                </span>
                                                                {workspace.isArchived && (
                                                                    <span className="rounded-full border px-2 py-0.5 text-[11px] text-muted-foreground">
                                                                        آرشیوشده
                                                                    </span>
                                                                )}
                                                            </span>
                                                            <span className="mt-1 block text-xs text-muted-foreground">
                                                                {
                                                                    workspace.profileName
                                                                }
                                                                {workspace.organizationName
                                                                    ? ' · ' +
                                                                      workspace.organizationName
                                                                    : ''}
                                                            </span>
                                                        </span>
                                                    </label>
                                                );
                                            },
                                        )}
                                    </div>
                                ) : (
                                    <p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">
                                        هنوز فضای کسب‌وکاری ثبت نشده است؛
                                        می‌توانید تنزل پلن را بدون انتخاب فضا
                                        ادامه دهید.
                                    </p>
                                )}

                                <div className="flex flex-wrap items-center gap-3">
                                    <Button
                                        type="button"
                                        disabled={
                                            !retainedSelectionValid ||
                                            downgradeForm.processing
                                        }
                                        onClick={submitDowngrade}
                                    >
                                        {downgradeForm.processing
                                            ? 'در حال ثبت...'
                                            : 'تأیید تنزل و اعمال دسترسی‌ها'}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={cancelDowngrade}
                                        disabled={downgradeForm.processing}
                                    >
                                        انصراف
                                    </Button>
                                </div>
                                {Object.entries(downgradeForm.errors).map(
                                    ([field, message]) => (
                                        <p
                                            key={field}
                                            className="text-sm text-destructive"
                                            role="alert"
                                        >
                                            {message}
                                        </p>
                                    ),
                                )}
                            </section>
                        )}
                    </>
                ) : (
                    <section
                        className="rounded-xl border border-dashed p-8 text-center"
                        role="status"
                        aria-live="polite"
                    >
                        <h2 className="font-semibold">
                            فعلاً پلنی برای نمایش در دسترس نیست
                        </h2>
                        <p className="mt-2 text-sm text-muted-foreground">
                            فهرست پلن‌ها بارگذاری نشده است. کمی بعد دوباره این
                            صفحه را بررسی کنید.
                        </p>
                        <Button asChild variant="outline" className="mt-4">
                            <Link href="/dashboard">بازگشت به داشبورد</Link>
                        </Button>
                    </section>
                )}

                {plans.length > 0 && (
                    <section className="rounded-2xl border border-slate-200/80 bg-white/85 p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900/70">
                        <h2 className="font-semibold">
                            چطور پلن مناسب را انتخاب کنیم؟
                        </h2>
                        <p className="mt-2 text-sm leading-7 text-muted-foreground">
                            هر حساب کاربری یک فضای شخصی رایگان و دائمی دارد که
                            پس از ثبت‌نام به‌صورت پیش‌فرض فعال می‌شود و از سهمیه
                            فضاهای تجاری کم نمی‌کند. ظرفیت پلن‌های تجاری به‌ترتیب
                            یک، سه و پنج فضای کاری است؛ فضای تجاری، صنعتی و
                            پیمانکاری از همین سهمیه مشترک استفاده می‌کنند. سقف
                            اعضا و شعب برای هر فضای کاری جداگانه محاسبه می‌شود.
                        </p>
                        <p className="mt-2 text-sm leading-7 text-muted-foreground">
                            پرداخت سالانه با مبلغ نهایی یک‌جا انجام می‌شود و تخفیف
                            آن از مقایسه قیمت سالانه با ۱۲ ماه پرداخت ماهانه
                            محاسبه شده است. عدد تخفیف فقط در صورت وجود اختلاف
                            واقعی نمایش داده می‌شود. مالیات احتمالی نیز مطابق
                            تنظیم صورتحساب مشخص خواهد شد.
                        </p>
                    </section>
                )}
            </div>
        </>
    );
}
