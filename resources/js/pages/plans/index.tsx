import { Head, Link, useForm } from '@inertiajs/react';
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
    priceAmount: number | null;
    priceCurrency: string;
    billingInterval: 'month' | 'year';
    purchasable: boolean;
    personalFinanceEnabled: boolean;
    businessWorkspaceMode: 'none' | 'limited' | 'multi';
    businessWorkspaceLimit: number | null;
    memberLimit: number | null;
    branchLimit: number | null;
};

type Props = {
    plans: Plan[];
    currentPlanCode: string | null;
};

function formatPlanPrice(plan: Plan): string {
    if (plan.priceAmount === null) return 'قیمت به‌زودی اعلام می‌شود';
    const digits = new Intl.NumberFormat('en', { style: 'currency', currency: plan.priceCurrency }).resolvedOptions().maximumFractionDigits;
    return new Intl.NumberFormat('fa-IR', { style: 'currency', currency: plan.priceCurrency }).format(plan.priceAmount / (10 ** digits));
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

export default function PlansIndex({ plans, currentPlanCode }: Props) {
    const checkout = useForm<{ plan: string }>({ plan: '' });

    const startCheckout = (planCode: string) => {
        checkout.transform(() => ({ plan: planCode })).post('/plans/checkout');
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
                            بگیرید؛ بدون اینکه از ابتدا درگیر امکانات غیرضروری شوید.
                        </p>
                    </div>
                </header>

                {plans.length > 0 ? (
                <section className="grid gap-5 md:grid-cols-3">
                    {plans.map((plan) => {
                        const isCurrent = plan.code === currentPlanCode;

                        return (
                            <Card
                                key={plan.code}
                                className={isCurrent ? 'border-primary/60' : ''}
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
                                                {formatPlanPrice(plan)}
                                            </p>
                                            {plan.priceAmount !== null && <p className="mt-1 text-xs text-muted-foreground">به‌ازای هر {plan.billingInterval === 'year' ? 'سال' : 'ماه'}</p>}
                                        </div>
                                        <div className="flex items-start gap-2">
                                            {plan.personalFinanceEnabled ? (
                                                <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-primary" />
                                            ) : (
                                                <CircleX aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                            )}
                                            <span>
                                                {plan.personalFinanceEnabled
                                                    ? 'مدیریت امور مالی شخصی'
                                                    : 'امور مالی شخصی در این پلن فعال نیست'}
                                            </span>
                                        </div>
                                        <div className="flex items-start gap-2">
                                            {plan.businessWorkspaceMode === 'none' ? (
                                                <CircleX aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                                            ) : (
                                                <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-primary" />
                                            )}
                                            <span>{businessWorkspaceText(plan)}</span>
                                        </div>
                                        {plan.memberLimit !== null && (
                                            <div className="flex items-start gap-2">
                                                <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-primary" />
                                                <span>حداکثر {plan.memberLimit.toLocaleString('fa-IR')} عضو برای هر فضای کاری</span>
                                            </div>
                                        )}
                                        {plan.branchLimit !== null && (
                                            <div className="flex items-start gap-2">
                                                <Check aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-primary" />
                                                <span>سقف {plan.branchLimit.toLocaleString('fa-IR')} شعبه برای هر فضای کاری</span>
                                            </div>
                                        )}
                                    </div>
                                </CardContent>

                                <CardFooter className="flex-col items-stretch gap-2">
                                    <Button
                                        type="button"
                                        variant={isCurrent ? 'outline' : 'default'}
                                        disabled={isCurrent || !plan.purchasable || checkout.processing}
                                        onClick={() => startCheckout(plan.code)}
                                    >
                                        {isCurrent ? 'پلن فعال' : checkout.processing ? 'در حال انتقال...' : 'خرید / ارتقای پلن'}
                                    </Button>
                                    {!plan.purchasable && (
                                        <p className="text-center text-xs leading-5 text-muted-foreground">
                                            خرید این پلن پس از ثبت قیمت و شناسه محصول درگاه فعال می‌شود.
                                        </p>
                                    )}
                                </CardFooter>
                            </Card>
                        );
                    })}
                </section>
                ) : (
                    <section className="rounded-xl border border-dashed p-8 text-center" role="status" aria-live="polite">
                        <h2 className="font-semibold">فعلاً پلنی برای نمایش در دسترس نیست</h2>
                        <p className="mt-2 text-sm text-muted-foreground">
                            فهرست پلن‌ها بارگذاری نشده است. کمی بعد دوباره این صفحه را بررسی کنید.
                        </p>
                        <Button asChild variant="outline" className="mt-4">
                            <Link href="/dashboard">بازگشت به داشبورد</Link>
                        </Button>
                    </section>
                )}

                {plans.length > 0 && (
                <section className="rounded-xl border p-5">
                    <h2 className="font-semibold">چطور پلن مناسب را انتخاب کنیم؟</h2>
                    <p className="mt-2 text-sm leading-7 text-muted-foreground">
                        اگر فقط دخل‌وخرج شخصی را مدیریت می‌کنید، پلن شخصی برای
                        شروع کافی است. اگر یک کسب‌وکار دارید، پلن کسب‌وکار فضای
                        جداگانه آن را در اختیارتان می‌گذارد. اگر چند کسب‌وکار را
                        اداره می‌کنید، پلن توسعه برای این مرحله طراحی شده است.
                    </p>
                    <p className="mt-2 text-sm leading-7 text-muted-foreground">
                        قیمت‌ها و دوره پرداخت از تنظیمات رسمی هر پلن خوانده می‌شوند و پیش از تأیید پرداخت در صفحه امن درگاه نمایش داده خواهند شد.
                    </p>
                </section>
                )}
            </main>
        </>
    );
}
