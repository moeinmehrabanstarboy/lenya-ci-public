import { useMemo, useState, type FormEvent } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowUpRight,
    ChartNoAxesCombined,
    Download,
    Wallet,
} from 'lucide-react';
import {
    decimalFromUnits,
    decimalUnits,
    formatCurrencyAmount,
    percentOfAmount,
    percentOfMaximum,
} from '@/lib/finance';

import { Button } from '@/components/ui/button';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { toPersianDigits } from '@/lib/persian-calendar';
import { normalizeLocale, translate } from '@/lib/locale';
import {
    FinanceShell,
    MetricCard,
    ProgressLine,
    SectionCard,
} from '@/components/verticals/personal-finance/finance-kit';

type Summary = {
    currency: string;
    incomeTotal: string;
    expenseTotal: string;
    netTotal: string;
};
type Category = {
    id: number;
    name: string;
    type: 'income' | 'expense';
    currency: string;
    total: string;
};
type Monthly = {
    period: string;
    currency: string;
    incomeTotal: string;
    expenseTotal: string;
    netTotal: string;
};

function amount(value: string, currency: string): string {
    return formatCurrencyAmount(value, currency);
}

export default function PersonalFinanceReports({
    summary,
    categories,
    monthly,
    filters,
}: {
    summary: Summary[];
    categories: Category[];
    monthly: Monthly[];
    filters: { from: string; to: string };
}) {
    const locale = normalizeLocale(usePage<{ locale?: string }>().props.locale);
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [errors, setErrors] = useState<string | null>(null);

    const expenseCategories = useMemo(
        () => categories.filter((item) => item.type === 'expense'),
        [categories],
    );
    const shares = useMemo(() => {
        const totals = new Map<string, bigint>();

        for (const item of expenseCategories) {
            totals.set(
                item.currency,
                (totals.get(item.currency) ?? 0n) + decimalUnits(item.total),
            );
        }

        return expenseCategories.map((item) => ({
            ...item,
            share: Math.max(
                0,
                Math.min(
                    100,
                    percentOfAmount(
                        item.total,
                        decimalFromUnits(totals.get(item.currency) ?? 0n),
                    ),
                ),
            ),
        }));
    }, [expenseCategories]);

    const monthlyByCurrency = useMemo(
        () =>
            summary.map((item) => {
                const rows = monthly.filter(
                    (row) => row.currency === item.currency,
                );
                const maxUnits = rows.reduce((maximum, row) => {
                    const income = decimalUnits(row.incomeTotal);
                    const expense = decimalUnits(row.expenseTotal);
                    return [maximum, income, expense].reduce(
                        (largest, value) => (value > largest ? value : largest),
                        0n,
                    );
                }, 0n);

                return {
                    currency: item.currency,
                    rows,
                    max: decimalFromUnits(maxUnits),
                };
            }),
        [monthly, summary],
    );

    function monthLabel(period: string): string {
        const [year, month] = period.split('-').map(Number);
        const months = [
            'فروردین',
            'اردیبهشت',
            'خرداد',
            'تیر',
            'مرداد',
            'شهریور',
            'مهر',
            'آبان',
            'آذر',
            'دی',
            'بهمن',
            'اسفند',
        ];

        return (months[month - 1] ?? '') + ' ' + toPersianDigits(year);
    }

    const query = new URLSearchParams({ from, to }).toString();

    function applyFilters(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!from || !to || from > to) {
            setErrors(
                'بازه زمانی معتبر نیست؛ تاریخ شروع و پایان را بررسی کنید.',
            );
            return;
        }
        setErrors(null);
        router.get(
            '/personal-finance/reports',
            { from, to },
            {
                preserveScroll: true,
                replace: true,
                onError: () =>
                    setErrors(
                        'امکان دریافت گزارش وجود نداشت. دوباره تلاش کنید.',
                    ),
            },
        );
    }

    return (
        <FinanceShell
            title="گزارش‌ها و تحلیل"
            subtitle="درآمد، هزینه و ترکیب مخارج را از روی دفترکل واقعی بررسی کنید."
            active="/personal-finance/reports"
            live
            actions={
                <Button asChild variant="outline">
                    <a
                        href={'/personal-finance/reports/export?' + query}
                        download
                    >
                        <Download className="ms-2 size-4" /> خروجی CSV
                    </a>
                </Button>
            }
        >
            <form
                onSubmit={applyFilters}
                className="flex flex-wrap items-end gap-3 rounded-xl border p-4"
            >
                <label className="grid gap-1.5 text-sm">
                    <span>از تاریخ</span>
                    <PersianDateInput
                        type="date"
                        value={from}
                        max={to || undefined}
                        onChange={(event) => setFrom(event.target.value)}
                        required
                    />
                </label>
                <label className="grid gap-1.5 text-sm">
                    <span>تا تاریخ</span>
                    <PersianDateInput
                        type="date"
                        value={to}
                        min={from || undefined}
                        onChange={(event) => setTo(event.target.value)}
                        required
                    />
                </label>
                <Button type="submit">اعمال بازه</Button>
                {errors && (
                    <p role="alert" className="w-full text-sm text-destructive">
                        {errors}
                    </p>
                )}
            </form>

            {summary.length ? (
                <div className="space-y-4">
                    {summary.map((item) => (
                        <section key={item.currency} className="space-y-3">
                            <div className="flex items-center gap-2 text-sm font-semibold">
                                <Wallet className="size-4" /> گزارش به ارز{' '}
                                {item.currency}
                            </div>
                            <div className="grid gap-3 sm:grid-cols-3">
                                <MetricCard
                                    label="درآمد کل"
                                    value={amount(
                                        item.incomeTotal,
                                        item.currency,
                                    )}
                                    hint="پس از محاسبه اصلاح و برگشت‌ها"
                                    tone="positive"
                                    icon={<ArrowDownLeft className="size-5" />}
                                />
                                <MetricCard
                                    label="هزینه کل"
                                    value={amount(
                                        item.expenseTotal,
                                        item.currency,
                                    )}
                                    hint="پس از محاسبه اصلاح و برگشت‌ها"
                                    tone="warning"
                                    icon={<ArrowUpRight className="size-5" />}
                                />
                                <MetricCard
                                    label="خالص جریان مالی"
                                    value={amount(item.netTotal, item.currency)}
                                    hint="درآمد منهای هزینه"
                                    icon={
                                        <ChartNoAxesCombined className="size-5" />
                                    }
                                />
                            </div>
                        </section>
                    ))}
                </div>
            ) : (
                <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                    در این بازه تراکنش درآمد یا هزینه‌ای ثبت نشده است.
                </div>
            )}

            <SectionCard
                title="روند ماهانه"
                description="مقایسه جریان ورودی و خروجی هر ماه، جداگانه برای هر ارز."
            >
                {monthlyByCurrency.length &&
                monthlyByCurrency.some((group) => group.rows.length) ? (
                    <div className="space-y-6">
                        <div className="flex flex-wrap gap-4 text-xs text-muted-foreground">
                            <span className="flex items-center gap-2">
                                <i className="size-2 rounded-full bg-primary" />{' '}
                                درآمد
                            </span>
                            <span className="flex items-center gap-2">
                                <i className="size-2 rounded-full bg-amber-500" />{' '}
                                هزینه
                            </span>
                        </div>
                        {monthlyByCurrency.map((group) =>
                            group.rows.length ? (
                                <div key={group.currency} className="space-y-3">
                                    <p className="text-sm font-medium">
                                        {group.currency}
                                    </p>
                                    <div className="overflow-x-auto">
                                        <div
                                            className="flex h-40 min-w-full items-end gap-3 border-b px-2"
                                            style={{
                                                minWidth: Math.max(
                                                    320,
                                                    group.rows.length * 64,
                                                ),
                                            }}
                                        >
                                            {group.rows.map((row) => (
                                                <div
                                                    key={row.period}
                                                    className="flex h-full min-w-12 flex-1 flex-col items-center justify-end gap-2"
                                                >
                                                    <div className="flex h-28 w-full items-end justify-center gap-1">
                                                        <div
                                                            role="img"
                                                            aria-label={
                                                                'درآمد ' +
                                                                monthLabel(
                                                                    row.period,
                                                                ) +
                                                                ': ' +
                                                                amount(
                                                                    row.incomeTotal,
                                                                    group.currency,
                                                                )
                                                            }
                                                            title={
                                                                'درآمد: ' +
                                                                amount(
                                                                    row.incomeTotal,
                                                                    group.currency,
                                                                )
                                                            }
                                                            className="w-3 rounded-t bg-primary"
                                                            style={{
                                                                height:
                                                                    (decimalUnits(
                                                                        row.incomeTotal,
                                                                    ) > 0n
                                                                        ? Math.max(
                                                                              2,
                                                                              percentOfMaximum(
                                                                                  row.incomeTotal,
                                                                                  group.max,
                                                                              ),
                                                                          )
                                                                        : 0) +
                                                                    '%',
                                                            }}
                                                        />
                                                        <div
                                                            role="img"
                                                            aria-label={
                                                                'هزینه ' +
                                                                monthLabel(
                                                                    row.period,
                                                                ) +
                                                                ': ' +
                                                                amount(
                                                                    row.expenseTotal,
                                                                    group.currency,
                                                                )
                                                            }
                                                            title={
                                                                'هزینه: ' +
                                                                amount(
                                                                    row.expenseTotal,
                                                                    group.currency,
                                                                )
                                                            }
                                                            className="w-3 rounded-t bg-amber-500"
                                                            style={{
                                                                height:
                                                                    (decimalUnits(
                                                                        row.expenseTotal,
                                                                    ) > 0n
                                                                        ? Math.max(
                                                                              2,
                                                                              percentOfMaximum(
                                                                                  row.expenseTotal,
                                                                                  group.max,
                                                                              ),
                                                                          )
                                                                        : 0) +
                                                                    '%',
                                                            }}
                                                        />
                                                    </div>
                                                    <span className="pb-2 text-xs text-muted-foreground">
                                                        {monthLabel(row.period)}
                                                    </span>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                </div>
                            ) : null,
                        )}
                    </div>
                ) : (
                    <p className="py-6 text-center text-sm text-muted-foreground">
                        برای این بازه داده ماهانه‌ای وجود ندارد.
                    </p>
                )}
            </SectionCard>

            <SectionCard
                title="ترکیب هزینه‌ها"
                description="سهم هر دسته فقط در میان هزینه‌های همان ارز محاسبه می‌شود."
            >
                {shares.length ? (
                    <div className="space-y-5">
                        {shares.map((item) => (
                            <div
                                key={item.id + '-' + item.currency}
                                className="space-y-2"
                            >
                                <div className="flex flex-wrap justify-between gap-2 text-sm">
                                    <span>
                                        {item.name} · {item.currency}
                                    </span>
                                    <span className="font-medium tabular-nums">
                                        {amount(item.total, item.currency)}
                                    </span>
                                </div>
                                <ProgressLine
                                    value={item.share}
                                    label={translate(
                                        locale,
                                        'personalFinance.reports.expenseShare',
                                        {
                                            name: item.name,
                                            currency: item.currency,
                                        },
                                    )}
                                />
                                <p className="text-xs text-muted-foreground">
                                    {new Intl.NumberFormat('fa-IR', {
                                        maximumFractionDigits: 1,
                                    }).format(item.share)}
                                    ٪ از هزینه‌های همین ارز
                                </p>
                            </div>
                        ))}
                    </div>
                ) : (
                    <p className="py-6 text-center text-sm text-muted-foreground">
                        دسته هزینه‌ای در این بازه وجود ندارد.
                    </p>
                )}
            </SectionCard>
        </FinanceShell>
    );
}
