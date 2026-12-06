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
    name: string;
    tagline: string;
    description: string | null;
    level: number;
    monthlyPriceAmount: number | null;
    yearlyPriceAmount: number | null;
    priceCurrency: string;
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
};

type VandarBank = {
    code: string;
    name: string;
    logo: string;
};

type Props = {
    plans: Plan[];
    currentPlanCode: string | null;
    vandarCheckoutEnabled: boolean;
    directDebitEnabled: boolean;
    directDebitBanks: VandarBank[];
};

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
    vandarCheckoutEnabled,
    directDebitEnabled,
    directDebitBanks,
}: Props) {
    const [billingInterval, setBillingInterval] = useState<'month' | 'year'>(
        'month',
    );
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

    return (
        <>
            <Head title="پلن‌های لنیا" />

            <main dir="rtl" className="mx-auto max-w-6xl space-y-8 p-4 md:p-8">
                <header className="space-y-4">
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
                        <h1 className="text-3xl font-bold tracking-tight">
                            پلنی متناسب با مرحله فعلی کارتان انتخاب کنید
                        </h1>
                        <p className="max-w-3xl text-sm leading-7 text-muted-foreground">
                            می‌توانید با نیاز فعلی خود شروع کنید و هر زمان که
                            امکانات بیشتری لازم داشتید، سطح مناسب‌تری را در نظر
                            بگیرید؛ بدون اینکه از ابتدا درگیر امکانات غیرضروری
                            شوید.
                        </p>
                    </div>
                </header>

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
                            <span className="text-xs text-muted-foreground">
                                مبلغ سالانه معادل ۱۲ ماه است و تخفیف جداگانه
                                ندارد.
                            </span>
                        </div>
                        <section className="grid gap-5 md:grid-cols-3">
                            {plans.map((plan) => {
                                const isCurrent = plan.code === currentPlanCode;
                                const selectedPrice =
                                    billingInterval === 'year'
                                        ? plan.yearlyPriceAmount
                                        : plan.monthlyPriceAmount;
                                const vandarPurchasable =
                                    billingInterval === 'year'
                                        ? plan.yearlyPurchasable
                                        : plan.purchasable;
                                const stripePurchasable =
                                    billingInterval === 'year'
                                        ? plan.stripeYearlyPurchasable
                                        : plan.stripeMonthlyPurchasable;
                                const directDebitPurchasable =
                                    directDebitEnabled &&
                                    plan.directDebitPurchasable &&
                                    !isCurrent &&
                                    billingInterval === 'month';

                                return (
                                    <Card
                                        key={plan.code}
                                        className={
                                            isCurrent ? 'border-primary/60' : ''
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
                                                        {formatPlanPrice(
                                                            selectedPrice,
                                                            plan.priceCurrency,
                                                        )}
                                                    </p>
                                                    {selectedPrice !== null && (
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            به‌ازای هر{' '}
                                                            {billingInterval ===
                                                            'year'
                                                                ? 'سال'
                                                                : 'ماه'}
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
                                                            ? 'مدیریت امور مالی شخصی'
                                                            : 'امور مالی شخصی در این پلن فعال نیست'}
                                                    </span>
                                                </div>
                                                <div className="flex items-start gap-2">
                                                    {plan.businessWorkspaceMode ===
                                                    'none' ? (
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
                                                        {businessWorkspaceText(
                                                            plan,
                                                        )}
                                                    </span>
                                                </div>
                                                {plan.memberLimit !== null && (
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
                                                {plan.branchLimit !== null && (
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
                                                            شعبه برای هر فضای
                                                            کاری
                                                        </span>
                                                    </div>
                                                )}
                                            </div>
                                        </CardContent>

                                        <CardFooter className="flex-col items-stretch gap-2">
                                            <Button
                                                type="button"
                                                variant={
                                                    isCurrent
                                                        ? 'outline'
                                                        : 'default'
                                                }
                                                disabled={
                                                    isCurrent ||
                                                    !vandarPurchasable ||
                                                    selectedPrice === null ||
                                                    selectedPrice < 1000 ||
                                                    checkout.processing
                                                }
                                                onClick={() =>
                                                    startCheckout(plan.code)
                                                }
                                            >
                                                {isCurrent
                                                    ? 'پلن فعال'
                                                    : !vandarCheckoutEnabled
                                                      ? 'پرداخت پس از تأیید پذیرنده فعال می‌شود'
                                                      : !vandarPurchasable
                                                        ? 'پرداخت این دوره برای پلن تنظیم نشده است'
                                                        : checkout.processing
                                                        ? 'در حال انتقال...'
                                                        : 'پرداخت آنلاین'}
                                            </Button>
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
                                                                        {
                                                                            bank.name
                                                                        }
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
                                                                    directDebit
                                                                        .data
                                                                        .direct_debit_consent
                                                                }
                                                                onChange={(
                                                                    event,
                                                                ) =>
                                                                    directDebit.setData(
                                                                        'direct_debit_consent',
                                                                        event
                                                                            .target
                                                                            .checked,
                                                                    )
                                                                }
                                                                className="mt-1 size-4 shrink-0"
                                                            />
                                                            <span>
                                                                با فعال‌سازی این
                                                                گزینه، به وندار
                                                                اجازه می‌دهم مبلغ
                                                                و دوره اشتراک
                                                                نمایش‌داده‌شده را
                                                                در هر دوره از
                                                                حساب بانکی
                                                                انتخاب‌شده برداشت
                                                                کند. این مجوز تا
                                                                زمان لغو معتبر
                                                                است و برداشت‌ها
                                                                تابع شرایط بانک
                                                                و وندار هستند.
                                                                می‌توانم تمدیدهای
                                                                آینده را لغو
                                                                کنم؛ لغو، مبالغ
                                                                سررسیدشده را از
                                                                بین نمی‌برد.
                                                            </span>
                                                        </label>
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            className="w-full"
                                                            disabled={
                                                                !/^09\d{9}$/.test(
                                                                    directDebit
                                                                        .data
                                                                        .mobile,
                                                                ) ||
                                                                !directDebit
                                                                    .data
                                                                    .bank_code ||
                                                                !directDebit
                                                                    .data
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
                                                            برداشت دوره‌ای فقط پس
                                                            از تأیید صریح شما در
                                                            صفحه بانک فعال
                                                            می‌شود؛ اولین برداشت
                                                            نیز پس از تأیید مجوز
                                                            انجام خواهد شد.
                                                        </p>
                                                    </div>
                                                )}
                                            {!vandarPurchasable &&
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
                    <section className="rounded-xl border p-5">
                        <h2 className="font-semibold">
                            چطور پلن مناسب را انتخاب کنیم؟
                        </h2>
                        <p className="mt-2 text-sm leading-7 text-muted-foreground">
                            اگر فقط دخل‌وخرج شخصی را مدیریت می‌کنید، پلن شخصی برای
                            شروع کافی است. اگر یک کسب‌وکار دارید، پلن کسب‌وکار
                            فضای جداگانه آن را در اختیارتان می‌گذارد. اگر چند
                            کسب‌وکار را اداره می‌کنید، پلن توسعه برای این مرحله
                            طراحی شده است.
                        </p>
                        <p className="mt-2 text-sm leading-7 text-muted-foreground">
                            قیمت‌ها و دوره پرداخت از تنظیمات رسمی هر پلن خوانده
                            می‌شوند و پیش از تأیید پرداخت در صفحه امن درگاه نمایش
                            داده خواهند شد.
                        </p>
                    </section>
                )}
            </main>
        </>
    );
}
