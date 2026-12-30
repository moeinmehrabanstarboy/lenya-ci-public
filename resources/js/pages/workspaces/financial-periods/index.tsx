import { Head, Link, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { ArrowRight, LockKeyhole, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { PersianDateInput } from '@/components/ui/persian-date-picker';
import { formatCurrencyAmount } from '@/lib/finance';

type CurrencyTotal = {
    currency: string;
    entry_count: number;
    line_count: number;
    debit_total: string;
    credit_total: string;
};

type Closure = {
    id: number;
    periodStart: string;
    periodEnd: string;
    currencyTotals: CurrencyTotal[];
    integrityValid: boolean;
    entryCount: number;
    lineCount: number;
    snapshotHash: string;
    closedAt: string;
    closedByName: string | null;
};

type Props = {
    workspace: {
        id: number;
        name: string;
        currency: string;
        timezone: string;
    };
    canManage: boolean;
    closures: Closure[];
};

export default function WorkspaceFinancialPeriods({
    workspace,
    canManage,
    closures,
}: Props) {
    const form = useForm({
        period_start: '',
        period_end: '',
        idempotency_key: 'accounting-period-' + Date.now().toString(36),
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/workspaces/' + workspace.id + '/financial-periods', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('period_start', 'period_end');
                form.setData(
                    'idempotency_key',
                    'accounting-period-' + Date.now().toString(36),
                );
            },
        });
    }

    return (
        <>
            <Head title={'بستن دوره حسابداری ـ ' + workspace.name} />
            <main dir="rtl" className="mx-auto max-w-6xl space-y-6 p-4 md:p-8">
                <PageContextHeader
                                    title={<>بستن دوره حسابداری</>}
                                    description={<>{workspace.name} · ارز مبنا {workspace.currency}{' '}
                                                · منطقه زمانی {workspace.timezone}</>}
                                    backAction={<>
                <Link
                                        href={
                                            '/workspaces/' + workspace.id + '/financial-reports'
                                        }
                                        className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                                    >
                                        <ArrowRight className="size-4" />
                                        بازگشت به گزارش مالی
                                    </Link>
                </>}
                                >
                                    <div className="space-y-3">
                <div className="flex items-start gap-3">
                                        <div className="rounded-xl border bg-muted/40 p-3">
                                            <LockKeyhole className="size-5" />
                                        </div>
                                        
                                    </div>
                                    </div>
                                </PageContextHeader>

                <section className="rounded-xl border bg-card p-4 md:p-6">
                    <div className="mb-4 flex items-start gap-3">
                        <ShieldCheck className="mt-1 size-5 text-muted-foreground" />
                        <div>
                            <h2 className="font-semibold">
                                Snapshot تغییرناپذیر دفترکل
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                پیش از بستن، تمام ثبت‌های دوره از نظر تعداد خطوط
                                و توازن بدهکار/بستانکار در هر ارز بررسی می‌شوند.
                                پس از بستن، ثبت جدید یا برگشت با تاریخ داخل این
                                بازه پذیرفته نمی‌شود.
                            </p>
                        </div>
                    </div>

                    {canManage ? (
                        <form
                            onSubmit={submit}
                            className="grid gap-4 md:grid-cols-3"
                        >
                            <div className="space-y-2">
                                <Label htmlFor="period_start">شروع دوره</Label>
                                <PersianDateInput
                                    id="period_start"
                                    type="date"
                                    value={form.data.period_start}
                                    onChange={(event) =>
                                        form.setData(
                                            'period_start',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.period_start}
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="period_end">پایان دوره</Label>
                                <PersianDateInput
                                    id="period_end"
                                    type="date"
                                    value={form.data.period_end}
                                    onChange={(event) =>
                                        form.setData(
                                            'period_end',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={form.errors.period_end} />
                            </div>
                            <div className="flex items-end">
                                <Button
                                    type="submit"
                                    disabled={
                                        form.processing ||
                                        !form.data.period_start ||
                                        !form.data.period_end
                                    }
                                >
                                    بستن و ثبت Snapshot
                                </Button>
                            </div>
                            <InputError message={form.errors.idempotency_key} />
                            <InputError
                                message={
                                    (
                                        form.errors as unknown as Record<
                                            string,
                                            string | undefined
                                        >
                                    ).workspace
                                }
                            />
                        </form>
                    ) : (
                        <p className="rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground">
                            دسترسی مشاهده دارید؛ برای بستن دوره به مجوز مدیریت
                            مالی در سطح کل Workspace نیاز است.
                        </p>
                    )}
                </section>

                <section className="space-y-3">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">
                            سوابق دوره‌های بسته‌شده
                        </h2>
                        <span className="text-sm text-muted-foreground">
                            {closures.length} مورد اخیر
                        </span>
                    </div>

                    {closures.length === 0 ? (
                        <div className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                            هنوز دوره‌ای بسته نشده است.
                        </div>
                    ) : (
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full min-w-[760px] text-sm">
                                <thead className="bg-muted/40 text-right">
                                    <tr>
                                        <th className="p-3">بازه</th>
                                        <th className="p-3">ثبت‌ها</th>
                                        <th className="p-3">خطوط</th>
                                        <th className="p-3">توازن ارزی</th>
                                        <th className="p-3">ثبت‌کننده</th>
                                        <th className="p-3">زمان بستن</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {closures.map((closure) => (
                                        <tr
                                            key={closure.id}
                                            className="border-t align-top"
                                        >
                                            <td className="p-3 font-medium tabular-nums">
                                                {closure.periodStart} تا{' '}
                                                {closure.periodEnd}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {closure.entryCount}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {closure.lineCount}
                                            </td>
                                            <td className="space-y-2 p-3">
                                                {!closure.integrityValid ? (
                                                    <span className="text-xs font-medium text-destructive">
                                                        هش Snapshot با محتوای
                                                        ذخیره‌شده تطبیق ندارد؛
                                                        جمع‌ها پنهان شدند.
                                                    </span>
                                                ) : (
                                                    <>
                                                        {closure.currencyTotals.map(
                                                            (total) => (
                                                                <div
                                                                    key={
                                                                        total.currency
                                                                    }
                                                                    className="min-w-[220px]"
                                                                >
                                                                    <div className="font-medium">
                                                                        {
                                                                            total.currency
                                                                        }
                                                                    </div>
                                                                    <div className="text-xs text-muted-foreground">
                                                                        بدهکار{' '}
                                                                        {formatCurrencyAmount(
                                                                            total.debit_total,
                                                                            total.currency,
                                                                        )}
                                                                    </div>
                                                                    <div className="text-xs text-muted-foreground">
                                                                        بستانکار{' '}
                                                                        {formatCurrencyAmount(
                                                                            total.credit_total,
                                                                            total.currency,
                                                                        )}
                                                                    </div>
                                                                </div>
                                                            ),
                                                        )}
                                                        {closure.currencyTotals
                                                            .length === 0 ? (
                                                            <span className="text-xs text-muted-foreground">
                                                                بدون ثبت مالی
                                                            </span>
                                                        ) : null}
                                                    </>
                                                )}
                                            </td>
                                            <td className="p-3">
                                                {closure.closedByName ?? '—'}
                                            </td>
                                            <td className="p-3 tabular-nums">
                                                {closure.closedAt}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <p className="text-xs text-muted-foreground">
                    هر Snapshot دارای هش SHA-256 است؛ پیش از نمایش جمع‌ها، هش با
                    محتوای ذخیره‌شده تطبیق داده می‌شود و در صورت ناسازگاری، مقادیر
                    پنهان می‌مانند. در لایه دیتابیس نیز به‌روزرسانی و حذف Snapshot
                    مسدود است. برای اصلاح اطلاعات پس از بسته‌شدن، سند جدید در دوره
                    باز ثبت کنید.
                </p>
            </main>
        </>
    );
}
