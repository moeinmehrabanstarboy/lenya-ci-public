import { useMemo, useRef, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Archive,
    CalendarClock,
    CheckCircle2,
    Flag,
    Plus,
    Target,
    TrendingUp,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { FinanceSelect } from '@/components/verticals/personal-finance/finance-select';
import { MoneyInput } from '@/components/ui/money-input';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import {
    FinanceShell,
    MetricCard,
    ProgressLine,
    SectionCard,
} from '@/components/verticals/personal-finance/finance-kit';
import { formatPersianDate } from '@/lib/persian-calendar';
import { normalizeLocale, translate } from '@/lib/locale';

type Account = { id: number; name: string; currency: string };
type Goal = {
    id: number;
    name: string;
    accountId: number;
    accountName: string;
    currency: string;
    targetAmount: string;
    savedAmount: string;
    targetDate: string | null;
    isActive: boolean;
};
type Props = {
    workspace: { id: number; name: string };
    goals: Goal[];
    accounts: Account[];
};

const digitMap = '۰۱۲۳۴۵۶۷۸۹';

function units(value: string): bigint {
    const normalized = value.startsWith('-') ? value.slice(1) : value;
    const [whole = '0', fraction = ''] = normalized.split('.');
    const result =
        BigInt(whole || '0') * 10000n + BigInt((fraction + '0000').slice(0, 4));
    return value.startsWith('-') ? -result : result;
}

function decimalFromUnits(value: bigint): string {
    const negative = value < 0n;
    const absolute = negative ? -value : value;
    return (
        (negative ? '-' : '') +
        (absolute / 10000n).toString() +
        '.' +
        (absolute % 10000n).toString().padStart(4, '0')
    );
}

function money(value: string, currency: string): string {
    const amount = units(value);
    const negative = amount < 0n;
    const absolute = negative ? -amount : amount;
    const whole = absolute / 10000n;
    const fraction = (absolute % 10000n)
        .toString()
        .padStart(4, '0')
        .replace(/0+$/, '');
    const formattedWhole = new Intl.NumberFormat('fa-IR').format(whole);
    const formattedFraction = fraction.replace(
        /\d/g,
        (digit) => digitMap[Number(digit)],
    );
    return (
        (negative ? '−' : '') +
        formattedWhole +
        (formattedFraction ? '٫' + formattedFraction : '') +
        ' ' +
        currency
    );
}

function dateLabel(value: string): string {
    return formatPersianDate(value);
}

function percent(saved: string, target: string): number {
    const targetUnits = units(target);
    if (targetUnits <= 0n) return 0;
    return Number((units(saved) * 10000n) / targetUnits) / 100;
}

export default function PersonalFinanceGoals({
    workspace,
    goals,
    accounts,
}: Props) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const [formOpen, setFormOpen] = useState(false);
    const [updatingId, setUpdatingId] = useState<number | null>(null);
    const statusMutationRef = useRef(false);
    const [statusFeedback, setStatusFeedback] = useState<{
        type: 'status' | 'alert';
        message: string;
    } | null>(null);
    const active = useMemo(
        () => goals.filter((goal) => goal.isActive),
        [goals],
    );
    const completed = useMemo(
        () =>
            active.filter(
                (goal) => units(goal.savedAmount) >= units(goal.targetAmount),
            ),
        [active],
    );
    const form = useForm({
        name: '',
        financial_account_id: '',
        target_amount: '',
        target_date: '',
    });

    const openForm = () => {
        form.reset();
        form.clearErrors();
        setFormOpen(true);
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            financial_account_id: Number(data.financial_account_id),
        }));
        form.post('/personal-finance/goals', {
            onSuccess: () => {
                form.reset();
                setFormOpen(false);
            },
        });
    };

    const toggleStatus = (goal: Goal) => {
        if (statusMutationRef.current) return;

        const message = goal.isActive
            ? 'هدف «' +
              goal.name +
              '» بایگانی شود؟ مانده حساب و تراکنش‌های آن تغییر نمی‌کنند.'
            : 'هدف «' + goal.name + '» دوباره فعال شود؟';

        if (!window.confirm(message)) return;

        statusMutationRef.current = true;
        setUpdatingId(goal.id);
        setStatusFeedback({
            type: 'status',
            message: 'در حال تغییر وضعیت هدف…',
        });
        router.patch(
            '/personal-finance/goals/' + goal.id + '/status',
            {
                is_active: !goal.isActive,
            },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setStatusFeedback({
                        type: 'status',
                        message: goal.isActive
                            ? 'هدف بایگانی شد.'
                            : 'هدف دوباره فعال شد.',
                    }),
                onError: () =>
                    setStatusFeedback({
                        type: 'alert',
                        message:
                            'تغییر وضعیت هدف انجام نشد. وضعیت و دسترسی را بررسی کنید.',
                    }),
                onFinish: () => {
                    statusMutationRef.current = false;
                    setUpdatingId(null);
                },
            },
        );
    };

    return (
        <FinanceShell
            title="اهداف پس‌انداز"
            subtitle={
                'پیشرفت هدف‌ها از مانده واقعی حساب‌های انتخاب‌شده در دفترکل «' +
                workspace.name +
                '» محاسبه می‌شود.'
            }
            active="/personal-finance/goals"
            live
            actions={
                <Button onClick={openForm}>
                    <Plus className="size-4" /> هدف جدید
                </Button>
            }
        >
            <section className="grid gap-3 sm:grid-cols-3">
                <MetricCard
                    label="هدف‌های فعال"
                    value={String(active.length)}
                    hint="حساب‌های اختصاص‌یافته"
                    icon={<Target className="size-5" />}
                />
                <MetricCard
                    label="هدف‌های تکمیل‌شده"
                    value={String(completed.length)}
                    hint="بر اساس مانده حساب"
                    tone="positive"
                    icon={<CheckCircle2 className="size-5" />}
                />
                <MetricCard
                    label="حساب‌های قابل اتصال"
                    value={String(accounts.length)}
                    hint="حساب فعال بدون هدف"
                    icon={<TrendingUp className="size-5" />}
                />
            </section>

            {statusFeedback && (
                <p
                    role={statusFeedback.type}
                    aria-live={
                        statusFeedback.type === 'alert' ? 'assertive' : 'polite'
                    }
                    aria-atomic="true"
                    className="rounded-lg border bg-muted/40 px-4 py-3 text-sm"
                >
                    {statusFeedback.message}
                </p>
            )}

            {formOpen && (
                <SectionCard
                    title="تعریف هدف پس‌انداز"
                    description="هر هدف به یک حساب اختصاصی متصل می‌شود. واریزها و برداشت‌های ثبت‌شده در همان حساب، پیشرفت هدف را به‌روز می‌کنند."
                >
                    {accounts.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-5 text-sm text-muted-foreground">
                            حساب فعالِ بدون هدف در دسترس نیست. ابتدا در{' '}
                            <Link
                                className="font-medium text-primary underline"
                                href="/personal-finance/accounts"
                            >
                                صفحه حساب‌ها
                            </Link>{' '}
                            یک حساب پس‌انداز بسازید یا حسابی را آزاد کنید.
                        </div>
                    ) : (
                        <form
                            onSubmit={submit}
                            className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
                        >
                            <label className="space-y-1 text-sm">
                                نام هدف
                                <Input
                                    value={form.data.name}
                                    onChange={(event) =>
                                        form.setData('name', event.target.value)
                                    }
                                    maxLength={120}
                                    required
                                    placeholder="مثلاً صندوق اضطراری"
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                حساب پس‌انداز
                                <FinanceSelect
                                    value={form.data.financial_account_id}
                                    onValueChange={(value) =>
                                        form.setData(
                                            'financial_account_id',
                                            value,
                                        )
                                    }
                                    ariaLabel="حساب پس‌انداز"
                                    placeholder="انتخاب حساب پس‌انداز"
                                    menuLabel="حساب مقصد پس‌انداز را انتخاب کنید"
                                    required
                                    density="compact"
                                    options={accounts.map((account) => ({
                                        value: String(account.id),
                                        label: account.name,
                                        description:
                                            'حساب پس‌انداز · واحد پول ' +
                                            account.currency,
                                        metadata: account.currency,
                                        tone: 'emerald',
                                    }))}
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                مبلغ هدف
                                <MoneyInput
                                    value={form.data.target_amount}
                                    onValueChange={(value) =>
                                        form.setData('target_amount', value)
                                    }
                                    currency={
                                        accounts.find(
                                            (account) =>
                                                String(account.id) ===
                                                form.data.financial_account_id,
                                        )?.currency ?? ''
                                    }
                                    min="0.0001"
                                    required
                                />
                            </label>
                            <label className="space-y-1 text-sm">
                                تاریخ هدف (اختیاری)
                                <PersianDateInput
                                    type="date"
                                    value={form.data.target_date}
                                    onChange={(event) =>
                                        form.setData(
                                            'target_date',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            {Object.values(form.errors).length > 0 && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive sm:col-span-2 lg:col-span-4"
                                >
                                    {Object.values(form.errors).join(' · ')}
                                </p>
                            )}
                            <div className="flex items-end gap-2 sm:col-span-2 lg:col-span-4">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    {form.processing
                                        ? 'در حال ذخیره…'
                                        : 'ذخیره هدف'}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setFormOpen(false)}
                                >
                                    انصراف
                                </Button>
                            </div>
                        </form>
                    )}
                </SectionCard>
            )}

            <SectionCard
                title="هدف‌های پس‌انداز"
                description={
                    goals.length +
                    ' هدف ثبت‌شده · مانده‌ها مستقیماً از دفترکل خوانده می‌شوند'
                }
            >
                {goals.length > 0 ? (
                    <div className="grid gap-4 lg:grid-cols-2">
                        {goals.map((goal) => {
                            const progress = percent(
                                goal.savedAmount,
                                goal.targetAmount,
                            );
                            const remaining =
                                units(goal.targetAmount) -
                                units(goal.savedAmount);
                            const reached = remaining <= 0n;
                            const remainingText = money(
                                decimalFromUnits(reached ? 0n : remaining),
                                goal.currency,
                            );
                            return (
                                <article
                                    key={goal.id}
                                    className="space-y-3 rounded-xl border p-4"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <h3 className="font-semibold">
                                                    {goal.name}
                                                </h3>
                                                <span className="rounded-full bg-muted px-2.5 py-1 text-xs">
                                                    {goal.isActive
                                                        ? reached
                                                            ? 'تکمیل‌شده'
                                                            : 'فعال'
                                                        : 'بایگانی‌شده'}
                                                </span>
                                            </div>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {goal.accountName} ·{' '}
                                                {goal.currency}
                                            </p>
                                            {goal.targetDate && (
                                                <p className="mt-1 flex items-center gap-1 text-xs text-muted-foreground">
                                                    <CalendarClock className="size-3.5" />{' '}
                                                    موعد{' '}
                                                    {dateLabel(goal.targetDate)}
                                                </p>
                                            )}
                                        </div>
                                        <div className="rounded-xl bg-primary/10 p-3 text-primary">
                                            <Flag className="size-5" />
                                        </div>
                                    </div>
                                    <div className="flex items-end justify-between gap-2">
                                        <div>
                                            <p className="text-xs text-muted-foreground">
                                                مانده حساب
                                            </p>
                                            <p className="mt-1 text-xl font-bold tabular-nums">
                                                {money(
                                                    goal.savedAmount,
                                                    goal.currency,
                                                )}
                                            </p>
                                        </div>
                                        <div className="text-left">
                                            <p className="text-xs text-muted-foreground">
                                                مبلغ هدف
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {money(
                                                    goal.targetAmount,
                                                    goal.currency,
                                                )}
                                            </p>
                                        </div>
                                    </div>
                                    <ProgressLine
                                        value={Math.max(
                                            0,
                                            Math.min(100, progress),
                                        )}
                                        label={translate(
                                            locale,
                                            'personalFinance.goals.progress',
                                            { name: goal.name },
                                        )}
                                        color={
                                            reached
                                                ? 'bg-emerald-500'
                                                : progress >= 80
                                                  ? 'bg-amber-500'
                                                  : 'bg-primary'
                                        }
                                    />
                                    <div className="flex justify-between gap-2 text-xs text-muted-foreground">
                                        <span>
                                            {new Intl.NumberFormat('fa-IR', {
                                                maximumFractionDigits: 1,
                                            }).format(Math.max(0, progress))}
                                            ٪ تکمیل
                                        </span>
                                        <span>
                                            {reached
                                                ? 'به هدف رسیده‌اید'
                                                : 'باقی‌مانده: ' + remainingText}
                                        </span>
                                    </div>
                                    <div className="flex justify-end border-t pt-3">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={updatingId !== null}
                                            onClick={() => toggleStatus(goal)}
                                        >
                                            <Archive className="size-4" />{' '}
                                            {updatingId === goal.id
                                                ? 'در حال ذخیره…'
                                                : goal.isActive
                                                  ? 'بایگانی هدف'
                                                  : 'فعال‌سازی مجدد'}
                                        </Button>
                                    </div>
                                </article>
                            );
                        })}
                    </div>
                ) : (
                    <div className="rounded-xl border border-dashed p-8 text-center">
                        <Target className="mx-auto size-7 text-muted-foreground" />
                        <p className="mt-3 font-medium">
                            هنوز هدف پس‌اندازی ثبت نشده است.
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            یک حساب را به هدف اختصاص دهید؛ مانده فعلی و
                            تراکنش‌های بعدی آن، پیشرفت را مشخص می‌کنند.
                        </p>
                        <Button className="mt-4" onClick={openForm}>
                            <Plus className="size-4" /> ساخت اولین هدف
                        </Button>
                    </div>
                )}
            </SectionCard>
        </FinanceShell>
    );
}
