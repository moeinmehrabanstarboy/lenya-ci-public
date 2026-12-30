import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import {
    ArrowLeft,
    Check,
    ChevronDown,
    Headset,
    ShieldCheck,
    Sparkles,
    Workflow,
} from 'lucide-react';

type Plan = {
    code: string;
    name: string;
    tagline: string;
    description: string | null;
    level: number;
    monthlyPriceAmount: number | null;
    yearlyPriceAmount: number | null;
    priceCurrency: string;
    taxInclusive: boolean;
    workspaceModules: { key: string; label: string }[];
    personalFinanceEnabled: boolean;
    businessWorkspaceMode: 'none' | 'limited' | 'multi';
    businessWorkspaceLimit: number | null;
    memberLimit: number | null;
    branchLimit: number | null;
    storageLimitBytes: number | null;
};

type Props = {
    plans: Plan[];
    canRegister: boolean;
    isAuthenticated: boolean;
};

type BillingInterval = 'month' | 'year';

function formatStorageQuota(bytes: number | null, code: string): string {
    if (code === 'enterprise') return 'توافقی';
    if (bytes === null) return 'پیکربندی‌نشده';
    if (bytes >= 1024 * 1024 * 1024) {
        return (
            new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 1 }).format(
                bytes / (1024 * 1024 * 1024),
            ) + ' گیگابایت'
        );
    }

    return (
        new Intl.NumberFormat('fa-IR').format(
            Math.round(bytes / (1024 * 1024)),
        ) + ' مگابایت'
    );
}

function formatPrice(amount: number | null, currency: string): string {
    if (amount === null) return 'قیمت توافقی';

    if (currency.toUpperCase() === 'IRR') {
        return new Intl.NumberFormat('fa-IR').format(amount / 10) + ' تومان';
    }

    return new Intl.NumberFormat('fa-IR', {
        style: 'currency',
        currency: currency.toUpperCase(),
    }).format(amount / 100);
}

function getAnnualDiscount(
    monthly: number | null,
    yearly: number | null,
): number | null {
    if (monthly === null || yearly === null || monthly <= 0) return null;

    const saving = monthly * 12 - yearly;
    return saving > 0 ? Math.round((saving / (monthly * 12)) * 100) : null;
}

function getMonthlyEquivalent(
    plan: Plan,
    interval: BillingInterval,
): number | null {
    const amount =
        interval === 'year' ? plan.yearlyPriceAmount : plan.monthlyPriceAmount;

    if (amount === null) return null;

    return interval === 'year' ? Math.round(amount / 12) : amount;
}

function PlanAction({
    code,
    isAuthenticated,
    canRegister,
}: {
    code: string;
    isAuthenticated: boolean;
    canRegister: boolean;
}) {
    if (code === 'personal' && isAuthenticated) {
        return (
            <div className="rounded-xl border border-emerald-500/25 bg-emerald-500/5 px-4 py-3 text-center text-sm font-semibold text-emerald-800 dark:text-emerald-300">
                فضای شخصی رایگان شما فعال است
            </div>
        );
    }

    const href = isAuthenticated
        ? '/plans'
        : canRegister
          ? '/register'
          : '/login';
    const label =
        code === 'personal'
            ? 'ایجاد حساب رایگان'
            : code === 'enterprise'
              ? 'ایجاد حساب برای درخواست پیشنهاد سازمانی'
              : isAuthenticated
                ? 'ادامه و مدیریت اشتراک'
                : 'شروع با این پلن';

    return (
        <Link
            href={href}
            className={
                code === 'growth_3'
                    ? 'inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-primary px-4 py-3 text-sm font-bold text-primary-foreground shadow-sm transition hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none'
                    : 'inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl border bg-background px-4 py-3 text-sm font-semibold transition hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none'
            }
        >
            {label}
            <ArrowLeft aria-hidden="true" className="size-4" />
        </Link>
    );
}

export default function PublicPlans({
    plans,
    canRegister,
    isAuthenticated,
}: Props) {
    const [billingInterval, setBillingInterval] =
        useState<BillingInterval>('month');
    const startPlan = plans.find((plan) => plan.code === 'start');
    const startMonthly = startPlan
        ? getMonthlyEquivalent(startPlan, billingInterval)
        : null;
    const maxAnnualDiscount = plans.reduce(
        (maximum, plan) =>
            Math.max(
                maximum,
                getAnnualDiscount(
                    plan.monthlyPriceAmount,
                    plan.yearlyPriceAmount,
                ) ?? 0,
            ),
        0,
    );
    const comparisonRows: {
        label: string;
        value: (plan: Plan) => string;
    }[] = [
        {
            label: 'فضای کاری کسب‌وکاری',
            value: (plan) =>
                plan.code === 'personal'
                    ? 'ندارد'
                    : plan.code === 'enterprise'
                      ? 'توافقی'
                      : (plan.businessWorkspaceLimit ?? 0).toLocaleString(
                            'fa-IR',
                        ) + ' فضا',
        },
        {
            label: 'اعضای هر فضای کاری',
            value: (plan) =>
                plan.code === 'personal'
                    ? '—'
                    : plan.code === 'enterprise'
                      ? 'توافقی'
                      : (plan.memberLimit ?? 0).toLocaleString('fa-IR') +
                        ' نفر',
        },
        {
            label: 'شعب هر فضای کاری',
            value: (plan) =>
                plan.code === 'personal'
                    ? '—'
                    : plan.code === 'enterprise'
                      ? 'توافقی'
                      : (plan.branchLimit ?? 0).toLocaleString('fa-IR') +
                        ' شعبه',
        },
        {
            label: 'فضای ذخیره‌سازی مشترک حساب',
            value: (plan) =>
                formatStorageQuota(plan.storageLimitBytes, plan.code),
        },
        {
            label: 'تمام نقش‌ها و سطوح دسترسی',
            value: (plan) =>
                plan.code === 'personal'
                    ? '—'
                    : plan.code === 'enterprise'
                      ? 'قابل تنظیم'
                      : 'فعال',
        },
        {
            label: 'گزارش‌های پیشرفته',
            value: (plan) =>
                plan.code === 'personal'
                    ? '—'
                    : plan.code === 'enterprise'
                      ? 'قابل تنظیم'
                      : 'فعال',
        },
        {
            label: 'ماژول‌های پایه کسب‌وکار',
            value: (plan) =>
                plan.code === 'personal'
                    ? 'امور مالی شخصی'
                    : plan.code === 'enterprise'
                      ? 'انتخابی و سفارشی'
                      : plan.workspaceModules.length.toLocaleString('fa-IR') +
                        ' ماژول',
        },
        {
            label: 'سقف پلنی اسناد، رسیدها و چک‌ها',
            value: (plan) =>
                plan.code === 'personal'
                    ? '—'
                    : plan.code === 'enterprise'
                      ? 'توافقی'
                      : 'بدون سقف پلنی',
        },
        {
            label: 'سقف پلنی تراکنش و گردش مالی',
            value: (plan) =>
                plan.code === 'personal'
                    ? 'بدون سقف در امور شخصی'
                    : plan.code === 'enterprise'
                      ? 'توافقی'
                      : 'بدون سقف پلنی',
        },
        {
            label: 'استفاده از Flame',
            value: (plan) =>
                plan.code === 'personal'
                    ? '۳۰ درخواست اولیه'
                    : plan.code === 'enterprise'
                      ? 'طبق توافق'
                      : 'بدون سقف پلنی در سیاست فعلی',
        },
        {
            label: 'پشتیبانی برخط',
            value: () => 'فعال',
        },
    ];

    return (
        <>
            <Head title="تعرفه و پلن‌های لنیا">
                <meta
                    name="description"
                    content="پلن‌های اشتراک لنیا را مقایسه کنید؛ فضای شخصی رایگان، ظرفیت چند فضای کاری، گزارش‌های پیشرفته و پشتیبانی برخط."
                />
            </Head>

            <main
                dir="rtl"
                className="lenya-public-plans min-h-screen bg-background text-foreground"
            >
                <div className="mx-auto max-w-7xl px-4 pt-8 pb-20 sm:px-6 lg:px-8">
                    <header className="lenya-public-plans__header flex flex-wrap items-center justify-between gap-4">
                        <Link
                            href="/"
                            className="text-xl font-black tracking-tight"
                        >
                            لنیا
                        </Link>
                        <div className="flex items-center gap-2">
                            <Link
                                href="/"
                                className="rounded-lg px-3 py-2 text-sm text-muted-foreground transition hover:bg-muted hover:text-foreground"
                            >
                                صفحه اصلی
                            </Link>
                            {isAuthenticated ? (
                                <Link
                                    href="/plans"
                                    className="rounded-lg bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground"
                                >
                                    مدیریت اشتراک
                                </Link>
                            ) : (
                                <Link
                                    href="/login"
                                    className="rounded-lg border px-4 py-2.5 text-sm font-semibold transition hover:bg-muted"
                                >
                                    ورود
                                </Link>
                            )}
                        </div>
                    </header>

                    <section className="lenya-public-plans__hero relative mt-10 overflow-hidden rounded-[2rem] border bg-gradient-to-br from-primary/10 via-background to-emerald-500/5 px-5 py-10 sm:px-10 sm:py-14">
                        <div className="relative z-10 max-w-3xl">
                            <div className="inline-flex items-center gap-2 rounded-full border bg-background/80 px-3 py-1.5 text-xs font-semibold text-muted-foreground">
                                <Sparkles
                                    aria-hidden="true"
                                    className="size-3.5 text-primary"
                                />
                                پلن‌هایی برای هر مرحله از رشد
                            </div>
                            <h1 className="mt-5 text-3xl leading-tight font-black tracking-tight sm:text-5xl">
                                مدیریت کسب‌وکار بدون سقف پلنی؛
                                <span className="block text-primary">
                                    هزینه متناسب با تعداد فضاهای کاری
                                </span>
                            </h1>
                            <p className="mt-5 max-w-2xl text-sm leading-8 text-muted-foreground sm:text-base">
                                از فضای شخصی رایگان شروع کنید. در پلن‌های تجاری،
                                تمام ۱۳ ماژول پایه، نقش‌ها، گزارش‌های پیشرفته، ثبت
                                اسناد و تراکنش بدون سقف پلنی و پشتیبانی برخط در
                                اختیارتان است؛ فقط ظرفیت متناسب با رشد مجموعه
                                خود را انتخاب کنید.
                            </p>
                            <div className="mt-7 flex flex-wrap gap-2 text-xs font-semibold">
                                <span className="rounded-full border bg-background/80 px-3 py-2">
                                    فضای شخصی رایگان و دائمی
                                </span>
                                <span className="rounded-full border bg-background/80 px-3 py-2">
                                    ۱۳ ماژول پایه در پلن‌های تجاری
                                </span>
                                <span className="rounded-full border bg-background/80 px-3 py-2">
                                    بدون سقف پلنی برای تراکنش و اسناد
                                </span>
                                <span className="rounded-full border bg-background/80 px-3 py-2">
                                    پشتیبانی برخط در همه پلن‌ها
                                </span>
                            </div>
                        </div>
                        <div className="pointer-events-none absolute -top-20 -left-20 size-72 rounded-full bg-primary/10 blur-3xl" />
                        <div className="pointer-events-none absolute right-1/3 -bottom-28 size-64 rounded-full bg-emerald-500/10 blur-3xl" />
                    </section>

                    <section
                        className="mt-12"
                        aria-labelledby="plan-catalog-title"
                    >
                        <div className="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                            <div>
                                <p className="text-sm font-bold text-primary">
                                    تعرفه‌های شفاف
                                </p>
                                <h2
                                    id="plan-catalog-title"
                                    className="mt-2 text-2xl font-black sm:text-3xl"
                                >
                                    پلن مناسب کسب‌وکارتان را انتخاب کنید
                                </h2>
                                <p className="mt-3 max-w-2xl text-sm leading-7 text-muted-foreground">
                                    قیمت سالانه یک‌جا پرداخت می‌شود. معادل ماهانه
                                    فقط برای مقایسه است و به معنای پرداخت قسطی
                                    نیست.
                                </p>
                            </div>
                            <div
                                className="inline-flex w-fit rounded-xl border bg-muted/50 p-1"
                                role="group"
                                aria-label="انتخاب دوره پرداخت"
                            >
                                <button
                                    type="button"
                                    onClick={() => setBillingInterval('month')}
                                    aria-pressed={billingInterval === 'month'}
                                    className={
                                        billingInterval === 'month'
                                            ? 'rounded-lg bg-background px-4 py-2.5 text-sm font-semibold text-foreground shadow-sm'
                                            : 'rounded-lg px-4 py-2.5 text-sm font-semibold text-muted-foreground transition hover:text-foreground'
                                    }
                                >
                                    ماهانه
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setBillingInterval('year')}
                                    aria-pressed={billingInterval === 'year'}
                                    className={
                                        billingInterval === 'year'
                                            ? 'rounded-lg bg-background px-4 py-2.5 text-sm font-semibold text-foreground shadow-sm'
                                            : 'rounded-lg px-4 py-2.5 text-sm font-semibold text-muted-foreground transition hover:text-foreground'
                                    }
                                >
                                    سالانه
                                    {maxAnnualDiscount > 0 && (
                                        <span className="mr-1 text-[10px] font-bold text-emerald-700 dark:text-emerald-300">
                                            تا{' '}
                                            {maxAnnualDiscount.toLocaleString(
                                                'fa-IR',
                                            )}
                                            ٪ صرفه‌جویی
                                        </span>
                                    )}
                                </button>
                            </div>
                        </div>

                        <div className="lenya-public-plans__grid mt-7 grid gap-5 md:grid-cols-2 xl:grid-cols-3">
                            {plans.map((plan) => {
                                const isPersonal = plan.code === 'personal';
                                const isEnterprise = plan.code === 'enterprise';
                                const isGrowth = plan.code === 'growth_3';
                                const selectedPrice = isPersonal
                                    ? 0
                                    : billingInterval === 'year'
                                      ? plan.yearlyPriceAmount
                                      : plan.monthlyPriceAmount;
                                const savingsPercent = getAnnualDiscount(
                                    plan.monthlyPriceAmount,
                                    plan.yearlyPriceAmount,
                                );
                                const monthlySavings =
                                    plan.monthlyPriceAmount !== null &&
                                    plan.yearlyPriceAmount !== null
                                        ? plan.monthlyPriceAmount * 12 -
                                          plan.yearlyPriceAmount
                                        : null;
                                const workspaceCount =
                                    plan.businessWorkspaceLimit ?? 0;
                                const selectedMonthlyPrice =
                                    getMonthlyEquivalent(plan, billingInterval);
                                const perWorkspaceMonthly =
                                    !isPersonal &&
                                    !isEnterprise &&
                                    selectedMonthlyPrice !== null &&
                                    workspaceCount > 0
                                        ? Math.round(
                                              selectedMonthlyPrice /
                                                  workspaceCount,
                                          )
                                        : null;
                                const workspaceAdvantage =
                                    perWorkspaceMonthly !== null &&
                                    startMonthly !== null &&
                                    startMonthly > 0 &&
                                    plan.code !== 'start'
                                        ? Math.round(
                                              (1 -
                                                  perWorkspaceMonthly /
                                                      startMonthly) *
                                                  100,
                                          )
                                        : null;
                                const previousPlans = plans
                                    .filter(
                                        (candidate) =>
                                            [
                                                'start',
                                                'growth_3',
                                                'professional',
                                            ].includes(candidate.code) &&
                                            candidate.level < plan.level,
                                    )
                                    .sort(
                                        (left, right) =>
                                            left.level - right.level,
                                    );
                                const previousPlan =
                                    previousPlans.length > 0
                                        ? previousPlans[
                                              previousPlans.length - 1
                                          ]
                                        : null;
                                const currentMonthlyEquivalent =
                                    getMonthlyEquivalent(plan, billingInterval);
                                const previousMonthlyEquivalent = previousPlan
                                    ? getMonthlyEquivalent(
                                          previousPlan,
                                          billingInterval,
                                      )
                                    : null;
                                const incrementalMonthlyPrice =
                                    currentMonthlyEquivalent !== null &&
                                    previousMonthlyEquivalent !== null
                                        ? currentMonthlyEquivalent -
                                          previousMonthlyEquivalent
                                        : null;
                                const additionalWorkspaceCount =
                                    previousPlan !== null &&
                                    previousPlan.businessWorkspaceLimit !==
                                        null &&
                                    plan.businessWorkspaceLimit !== null
                                        ? plan.businessWorkspaceLimit -
                                          previousPlan.businessWorkspaceLimit
                                        : null;
                                const previousTierMonthlyEquivalent =
                                    previousPlan !== null
                                        ? getMonthlyEquivalent(
                                              previousPlan,
                                              billingInterval,
                                          )
                                        : null;
                                const previousWorkspaceMonthly =
                                    previousPlan !== null &&
                                    previousTierMonthlyEquivalent !== null &&
                                    previousPlan.businessWorkspaceLimit !==
                                        null &&
                                    previousPlan.businessWorkspaceLimit > 0
                                        ? previousTierMonthlyEquivalent /
                                          previousPlan.businessWorkspaceLimit
                                        : null;
                                const workspaceAdvantageFromPrevious =
                                    perWorkspaceMonthly !== null &&
                                    previousWorkspaceMonthly !== null &&
                                    previousWorkspaceMonthly > 0
                                        ? Math.round(
                                              (1 -
                                                  perWorkspaceMonthly /
                                                      previousWorkspaceMonthly) *
                                                  100,
                                          )
                                        : null;

                                return (
                                    <article
                                        key={plan.code}
                                        className={
                                            isGrowth
                                                ? 'lenya-public-plans__card lenya-public-plans__card--featured relative flex h-full flex-col overflow-hidden rounded-2xl border border-primary/50 bg-card shadow-md shadow-primary/5 transition duration-200 hover:-translate-y-0.5 hover:shadow-lg'
                                                : 'lenya-public-plans__card relative flex h-full flex-col overflow-hidden rounded-2xl border bg-card shadow-sm transition duration-200 hover:-translate-y-0.5 hover:shadow-lg'
                                        }
                                    >
                                        {isGrowth && (
                                            <div className="bg-primary px-5 py-2 text-center text-xs font-bold text-primary-foreground">
                                                انتخاب متعادل برای چند فضای کاری
                                            </div>
                                        )}
                                        <div className="flex flex-1 flex-col p-5 sm:p-6">
                                            <div className="flex items-start justify-between gap-3">
                                                <div>
                                                    <p className="text-xs font-semibold text-muted-foreground">
                                                        {isPersonal
                                                            ? 'برای استفاده فردی'
                                                            : isEnterprise
                                                              ? 'برای سازمان‌ها و گروه‌های حسابداری'
                                                              : 'پلن تجاری سطح ' +
                                                                plan.level.toLocaleString(
                                                                    'fa-IR',
                                                                )}
                                                    </p>
                                                    <h3 className="mt-2 text-2xl font-black">
                                                        {plan.name}
                                                    </h3>
                                                </div>
                                                {isPersonal ? (
                                                    <span className="rounded-full bg-emerald-500/10 px-3 py-1.5 text-xs font-bold text-emerald-700 dark:text-emerald-300">
                                                        رایگان
                                                    </span>
                                                ) : isEnterprise ? (
                                                    <span className="rounded-full border px-3 py-1.5 text-xs font-semibold">
                                                        اختصاصی
                                                    </span>
                                                ) : (
                                                    <span className="rounded-full bg-muted px-3 py-1.5 text-xs font-semibold">
                                                        {plan.businessWorkspaceLimit?.toLocaleString(
                                                            'fa-IR',
                                                        )}{' '}
                                                        فضا
                                                    </span>
                                                )}
                                            </div>

                                            <p className="mt-3 min-h-14 text-sm leading-7 text-muted-foreground">
                                                {plan.tagline}
                                            </p>

                                            <div className="mt-5 rounded-xl bg-muted/50 p-4">
                                                <p className="text-2xl font-black tabular-nums">
                                                    {isPersonal
                                                        ? 'رایگان'
                                                        : isEnterprise
                                                          ? 'قیمت توافقی'
                                                          : formatPrice(
                                                                selectedPrice,
                                                                plan.priceCurrency,
                                                            )}
                                                </p>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {isPersonal
                                                        ? 'دائمی؛ به‌صورت پیش‌فرض پس از ثبت‌نام فعال می‌شود'
                                                        : isEnterprise
                                                          ? 'بر اساس ظرفیت و خدمات موردنیاز سازمان'
                                                          : billingInterval ===
                                                              'year'
                                                            ? 'مبلغ کل قابل پرداخت برای یک سال'
                                                            : 'به‌ازای هر ماه'}
                                                </p>
                                                {billingInterval === 'year' &&
                                                    !isPersonal &&
                                                    !isEnterprise &&
                                                    plan.yearlyPriceAmount !==
                                                        null && (
                                                        <p className="mt-2 text-xs text-muted-foreground">
                                                            معادل ماهانه{' '}
                                                            {formatPrice(
                                                                Math.round(
                                                                    plan.yearlyPriceAmount /
                                                                        12,
                                                                ),
                                                                plan.priceCurrency,
                                                            )}
                                                        </p>
                                                    )}
                                                {savingsPercent !== null &&
                                                    monthlySavings !== null && (
                                                        <div className="mt-3 rounded-lg border border-emerald-500/25 bg-emerald-500/5 p-3 text-xs text-emerald-800 dark:text-emerald-300">
                                                            <p className="font-bold">
                                                                {savingsPercent.toLocaleString(
                                                                    'fa-IR',
                                                                )}
                                                                ٪ صرفه‌جویی با
                                                                پرداخت سالانه
                                                            </p>
                                                            <p className="mt-1">
                                                                صرفه‌جویی{' '}
                                                                {formatPrice(
                                                                    monthlySavings,
                                                                    plan.priceCurrency,
                                                                )}{' '}
                                                                نسبت به ۱۲
                                                                پرداخت ماهانه
                                                            </p>
                                                        </div>
                                                    )}
                                                {perWorkspaceMonthly !==
                                                    null && (
                                                    <div className="mt-3 border-t pt-3 text-xs leading-6 text-muted-foreground">
                                                        هزینه میانگین ماهانه هر
                                                        فضای کاری:
                                                        <p className="font-bold text-foreground">
                                                            {formatPrice(
                                                                perWorkspaceMonthly,
                                                                plan.priceCurrency,
                                                            )}
                                                        </p>
                                                        {workspaceAdvantage !==
                                                            null &&
                                                            workspaceAdvantage >
                                                                0 && (
                                                                <p className="font-semibold text-emerald-700 dark:text-emerald-300">
                                                                    {workspaceAdvantage.toLocaleString(
                                                                        'fa-IR',
                                                                    )}
                                                                    ٪ اقتصادی‌تر
                                                                    از شروع،
                                                                    به‌ازای هر
                                                                    فضا
                                                                </p>
                                                            )}
                                                        {previousPlan?.code !==
                                                            'start' &&
                                                            workspaceAdvantageFromPrevious !==
                                                                null &&
                                                            workspaceAdvantageFromPrevious >
                                                                0 && (
                                                                <p className="mt-1 font-semibold text-emerald-700 dark:text-emerald-300">
                                                                    {workspaceAdvantageFromPrevious.toLocaleString(
                                                                        'fa-IR',
                                                                    )}
                                                                    ٪ هزینه کمتر
                                                                    برای هر فضا
                                                                    نسبت به پلن
                                                                    قبلی
                                                                </p>
                                                            )}
                                                    </div>
                                                )}
                                                {previousPlan !== null &&
                                                    incrementalMonthlyPrice !==
                                                        null &&
                                                    incrementalMonthlyPrice >
                                                        0 &&
                                                    additionalWorkspaceCount !==
                                                        null &&
                                                    additionalWorkspaceCount >
                                                        0 && (
                                                        <p className="mt-3 rounded-lg border border-primary/20 bg-primary/5 p-3 text-xs leading-6 text-foreground">
                                                            با{' '}
                                                            {formatPrice(
                                                                incrementalMonthlyPrice,
                                                                plan.priceCurrency,
                                                            )}{' '}
                                                            {billingInterval ===
                                                            'year'
                                                                ? 'معادل ماهانه در پرداخت سالانه'
                                                                : 'بیشتر در ماه'}
                                                            ،{' '}
                                                            {additionalWorkspaceCount.toLocaleString(
                                                                'fa-IR',
                                                            )}{' '}
                                                            فضای کاری بیشتر از
                                                            پلن{' '}
                                                            {previousPlan.name}{' '}
                                                            دریافت می‌کنید.
                                                        </p>
                                                    )}
                                                {!isPersonal &&
                                                    !isEnterprise && (
                                                        <p className="mt-3 text-xs text-muted-foreground">
                                                            {plan.taxInclusive
                                                                ? 'قیمت شامل مالیات است.'
                                                                : 'مالیات احتمالی مطابق مقررات در صورتحساب مشخص می‌شود.'}
                                                        </p>
                                                    )}
                                            </div>

                                            <div className="mt-5 space-y-3">
                                                <p className="text-sm font-bold">
                                                    ظرفیت‌های پلن
                                                </p>
                                                {isPersonal ? (
                                                    <ul className="space-y-2 text-sm leading-6">
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-emerald-600" />
                                                            یک فضای شخصی مستقل،
                                                            بدون فضای کاری تجاری
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-emerald-600" />
                                                            ۲۰۰ مگابایت فضای
                                                            ذخیره‌سازی فایل
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-emerald-600" />
                                                            ۳۰ درخواست اولیه
                                                            Flame برای حساب
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-emerald-600" />
                                                            ثبت تراکنش و گردش
                                                            مالی شخصی بدون سقف
                                                            پلنی
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-emerald-600" />
                                                            پشتیبانی برخط
                                                        </li>
                                                    </ul>
                                                ) : isEnterprise ? (
                                                    <ul className="space-y-2 text-sm leading-6">
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-primary" />
                                                            تعداد فضای کاری،
                                                            اعضا و شعب سفارشی
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-primary" />
                                                            انتخاب و پیکربندی
                                                            ماژول‌ها بر اساس نیاز
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-primary" />
                                                            {formatStorageQuota(
                                                                plan.storageLimitBytes,
                                                                plan.code,
                                                            )}{' '}
                                                            فضای ذخیره‌سازی و
                                                            خدمات توافقی
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-primary" />
                                                            مناسب سازمان‌ها و
                                                            گروه‌های حسابداری
                                                        </li>
                                                    </ul>
                                                ) : (
                                                    <ul className="space-y-2 text-sm leading-6">
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-primary" />
                                                            {plan.businessWorkspaceLimit?.toLocaleString(
                                                                'fa-IR',
                                                            )}{' '}
                                                            فضای کاری مستقل
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-primary" />
                                                            تا{' '}
                                                            {plan.memberLimit?.toLocaleString(
                                                                'fa-IR',
                                                            )}{' '}
                                                            عضو در هر فضای کاری
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-primary" />
                                                            تا{' '}
                                                            {plan.branchLimit?.toLocaleString(
                                                                'fa-IR',
                                                            )}{' '}
                                                            شعبه در هر فضای کاری
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-primary" />
                                                            {formatStorageQuota(
                                                                plan.storageLimitBytes,
                                                                plan.code,
                                                            )}{' '}
                                                            فضای ذخیره‌سازی فایل
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-primary" />
                                                            تمام نقش‌ها و سطح‌های
                                                            دسترسی فعال
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-primary" />
                                                            گزارش‌های پیشرفته و
                                                            ۱۳ ماژول پایه
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-primary" />
                                                            بدون سقف پلنی برای
                                                            اسناد، رسیدها، چک‌ها
                                                            و تراکنش‌ها
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-primary" />
                                                            بدون سقف پلنی برای
                                                            گردش مالی و عملیات
                                                            روزانه
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-primary" />
                                                            Flame بدون سقف
                                                            اشتراکی در سیاست
                                                            فعلی
                                                        </li>
                                                        <li className="flex gap-2">
                                                            <Check className="mt-1 size-4 shrink-0 text-primary" />
                                                            پشتیبانی برخط
                                                        </li>
                                                    </ul>
                                                )}
                                            </div>

                                            {!isPersonal && !isEnterprise && (
                                                <details className="mt-5 rounded-xl border p-3">
                                                    <summary className="flex cursor-pointer list-none items-center justify-between gap-2 text-sm font-semibold">
                                                        مشاهده ۱۳ ماژول پایه
                                                        <ChevronDown
                                                            aria-hidden="true"
                                                            className="size-4 text-muted-foreground"
                                                        />
                                                    </summary>
                                                    <div className="mt-3 flex flex-wrap gap-2">
                                                        {plan.workspaceModules.map(
                                                            (module) => (
                                                                <span
                                                                    key={
                                                                        module.key
                                                                    }
                                                                    className="rounded-full bg-muted px-2.5 py-1.5 text-xs"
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

                                            <div className="mt-auto pt-6">
                                                <PlanAction
                                                    code={plan.code}
                                                    isAuthenticated={
                                                        isAuthenticated
                                                    }
                                                    canRegister={canRegister}
                                                />
                                            </div>
                                        </div>
                                    </article>
                                );
                            })}
                        </div>
                    </section>

                    <section
                        id="plan-comparison"
                        className="mt-14"
                        aria-labelledby="plan-comparison-title"
                    >
                        <div className="mb-5">
                            <p className="text-sm font-bold text-primary">
                                مقایسه شفاف
                            </p>
                            <h2
                                id="plan-comparison-title"
                                className="mt-2 text-2xl font-black"
                            >
                                قبل از انتخاب، همه تفاوت‌ها را یک‌جا ببینید
                            </h2>
                            <p className="mt-2 text-sm leading-7 text-muted-foreground">
                                امکانات پایه در سه پلن تجاری یکسان است؛ تفاوت
                                اصلی در تعداد فضاهای کاری، اعضا و شعب قابل
                                مدیریت است.
                            </p>
                        </div>
                        <div className="lenya-public-plans__comparison overflow-x-auto rounded-2xl border">
                            <table className="w-full min-w-[880px] border-collapse text-right text-sm">
                                <thead className="bg-muted/70">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="sticky right-0 bg-muted/90 px-4 py-4 font-bold"
                                        >
                                            امکانات و ظرفیت
                                        </th>
                                        {plans.map((plan) => (
                                            <th
                                                key={plan.code}
                                                scope="col"
                                                className="px-4 py-4 text-center font-bold"
                                            >
                                                {plan.name}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {comparisonRows.map((row) => (
                                        <tr
                                            key={row.label}
                                            className="border-t odd:bg-background even:bg-muted/20"
                                        >
                                            <th
                                                scope="row"
                                                className="sticky right-0 bg-card px-4 py-3 font-semibold"
                                            >
                                                {row.label}
                                            </th>
                                            {plans.map((plan) => (
                                                <td
                                                    key={plan.code}
                                                    className="px-4 py-3 text-center leading-6 text-muted-foreground"
                                                >
                                                    {row.value(plan)}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <p className="mt-3 text-xs leading-6 text-muted-foreground">
                            سقف اعضا و شعب برای هر فضای کاری جداگانه محاسبه
                            می‌شود؛ تعداد اعضا شامل مالک همان فضای کاری است.
                            «بدون سقف پلنی» نیز به معنی حذف کنترل‌های امنیتی و
                            محدودیت‌های فنی محافظ سرویس نیست.
                        </p>
                    </section>

                    <section className="mt-14" aria-labelledby="plan-faq-title">
                        <div className="mb-5">
                            <p className="text-sm font-bold text-primary">
                                راهنمای انتخاب
                            </p>
                            <h2
                                id="plan-faq-title"
                                className="mt-2 text-2xl font-black"
                            >
                                سؤالات پرتکرار پیش از خرید
                            </h2>
                        </div>
                        <div className="grid gap-3 md:grid-cols-2">
                            <details className="lenya-public-plans__faq-item rounded-xl border p-4">
                                <summary className="cursor-pointer font-semibold">
                                    آیا در پلن گران‌تر، ماژول‌های بیشتری دریافت
                                    می‌کنم؟
                                </summary>
                                <p className="mt-3 text-sm leading-7 text-muted-foreground">
                                    هر سه پلن تجاری تمام ماژول‌های پایه، همه
                                    نقش‌ها، گزارش‌های پیشرفته و پشتیبانی برخط را
                                    دارند. هزینه بیشتر برای ظرفیت بالاتر فضای
                                    کاری، اعضا و شعب است.
                                </p>
                            </details>
                            <details className="lenya-public-plans__faq-item rounded-xl border p-4">
                                <summary className="cursor-pointer font-semibold">
                                    تخفیف پرداخت سالانه چگونه محاسبه می‌شود؟
                                </summary>
                                <p className="mt-3 text-sm leading-7 text-muted-foreground">
                                    مبلغ سالانه را یک‌جا پرداخت می‌کنید. درصد
                                    صرفه‌جویی هر پلن از مقایسه مبلغ سالانه با
                                    دوازده پرداخت ماهانه همان پلن محاسبه می‌شود؛
                                    رقم ماهانه در حالت سالانه فقط برای مقایسه
                                    است.
                                </p>
                            </details>
                            <details className="lenya-public-plans__faq-item rounded-xl border p-4">
                                <summary className="cursor-pointer font-semibold">
                                    مزیت مالی ارتقا به پلن بالاتر چیست؟
                                </summary>
                                <p className="mt-3 text-sm leading-7 text-muted-foreground">
                                    با افزایش ظرفیت، میانگین هزینه هر فضای کاری
                                    کمتر می‌شود. این مقایسه بر اساس استفاده از
                                    تمام ظرفیت فضاهای همان پلن است و با تخفیف
                                    پرداخت سالانه تفاوت دارد.
                                </p>
                            </details>
                            <details className="lenya-public-plans__faq-item rounded-xl border p-4">
                                <summary className="cursor-pointer font-semibold">
                                    منظور از ثبت و استفاده بدون سقف پلنی چیست؟
                                </summary>
                                <p className="mt-3 text-sm leading-7 text-muted-foreground">
                                    برای پلن‌های تجاری محدودیت اشتراکی برای تعداد
                                    تراکنش‌ها، اسناد، رسیدها، چک‌ها و عملیات
                                    روزانه تعیین نشده است. کنترل‌های امنیتی، نرخ
                                    درخواست و محدودیت‌های فنی برای حفاظت از سرویس
                                    همچنان برقرارند.
                                </p>
                            </details>
                            <details className="lenya-public-plans__faq-item rounded-xl border p-4">
                                <summary className="cursor-pointer font-semibold">
                                    سهمیه ۳۰ درخواست Flame در پلن شخصی چگونه
                                    است؟
                                </summary>
                                <p className="mt-3 text-sm leading-7 text-muted-foreground">
                                    حساب شخصی پس از ثبت‌نام ۳۰ درخواست اولیه
                                    Flame دریافت می‌کند. این سهمیه اولیه است و
                                    به‌صورت دوره‌ای بازنشانی نمی‌شود؛ در پلن‌های
                                    تجاری فعلاً سقف پلنی برای Flame وجود ندارد.
                                </p>
                            </details>
                            <details className="lenya-public-plans__faq-item rounded-xl border p-4">
                                <summary className="cursor-pointer font-semibold">
                                    برای پیشنهاد سازمانی یا گروه حسابداری چه
                                    کنم؟
                                </summary>
                                <p className="mt-3 text-sm leading-7 text-muted-foreground">
                                    پلن سازمانی بر اساس تعداد فضاها، اعضا، شعب،
                                    ماژول‌ها و خدمات موردنیاز تنظیم می‌شود. برای
                                    شروع گفت‌وگو، حساب بسازید و از پشتیبانی برخط
                                    لنیا درخواست نیازسنجی سازمانی کنید.
                                </p>
                            </details>
                        </div>
                    </section>

                    <section className="mt-12 grid gap-4 md:grid-cols-3">
                        <div className="rounded-2xl border p-5">
                            <ShieldCheck
                                className="size-6 text-primary"
                                aria-hidden="true"
                            />
                            <h2 className="mt-3 font-bold">
                                دسترسی امن و مشخص
                            </h2>
                            <p className="mt-2 text-sm leading-7 text-muted-foreground">
                                دسترسی اعضا و نقش‌ها در هر فضای کاری مدیریت می‌شود
                                و اطلاعات فضاها از یکدیگر جدا می‌مانند.
                            </p>
                        </div>
                        <div className="rounded-2xl border p-5">
                            <Workflow
                                className="size-6 text-primary"
                                aria-hidden="true"
                            />
                            <h2 className="mt-3 font-bold">رشد بدون پیچیدگی</h2>
                            <p className="mt-2 text-sm leading-7 text-muted-foreground">
                                با تغییر نیاز کسب‌وکار، ظرفیت فضاهای کاری را
                                متناسب با پلن خود افزایش دهید.
                            </p>
                        </div>
                        <div className="rounded-2xl border p-5">
                            <Headset
                                className="size-6 text-primary"
                                aria-hidden="true"
                            />
                            <h2 className="mt-3 font-bold">پشتیبانی برخط</h2>
                            <p className="mt-2 text-sm leading-7 text-muted-foreground">
                                پشتیبانی در تمام سطوح اشتراک همراه شماست؛ شرایط
                                پاسخ‌گویی اختصاصی سازمانی در قرارداد مشخص می‌شود.
                            </p>
                        </div>
                    </section>

                    <section className="mt-12 rounded-2xl border bg-muted/30 p-5 sm:p-7">
                        <h2 className="text-lg font-black">
                            چند نکته درباره تعرفه‌ها
                        </h2>
                        <ul className="mt-4 space-y-2 text-sm leading-7 text-muted-foreground">
                            <li>
                                • فضای شخصی رایگان مستقل از ظرفیت فضاهای کاری
                                تجاری شماست.
                            </li>
                            <li>
                                • سقف اعضا و شعب برای هر فضای کاری جداگانه
                                محاسبه می‌شود.
                            </li>
                            <li>
                                • «بدون سقف پلنی» به معنی حذف کنترل‌های امنیتی،
                                نرخ درخواست یا محدودیت‌های فنی سامانه نیست.
                            </li>
                            <li>
                                • مبلغ سالانه به‌صورت یک‌جا دریافت می‌شود؛ رقم
                                ماهانه در حالت سالانه فقط برای مقایسه است.
                            </li>
                            <li>
                                • ۳۰ درخواست Flame پلن شخصی، سهمیه اولیه حساب
                                است و به‌صورت دوره‌ای بازنشانی نمی‌شود.
                            </li>
                        </ul>
                    </section>

                    <footer className="mt-10 flex flex-wrap items-center justify-between gap-4 border-t pt-6 text-xs text-muted-foreground">
                        <span>لنیا؛ مدیریت یکپارچه امور مالی و کسب‌وکار</span>
                        <Link
                            href="/"
                            className="font-semibold text-foreground hover:text-primary"
                        >
                            بازگشت به صفحه اصلی
                        </Link>
                    </footer>
                </div>
            </main>
        </>
    );
}
