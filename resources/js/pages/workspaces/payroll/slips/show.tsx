import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Printer } from 'lucide-react';
import type { ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { formatCurrencyAmount } from '@/lib/finance';

type Line = {
    code: string;
    type: string;
    description: string;
    quantity: string;
    unitRate: string;
    amount: string;
    employerCost: boolean;
};
type TimeSummary = {
    attendanceMinutes: number;
    attendanceDays: number;
    paidLeaveMinutes: number;
    unpaidLeaveMinutes: number;
    overtimeMinutes: number;
    approvedEntryCount: number;
    periodStartsOn: string;
    periodEndsOn: string;
    snapshotHash: string;
};

type Props = {
    workspace: { id: number; name: string };
    slip: {
        id: number;
        employeeCode: string | null;
        employeeName: string | null;
        contractNumber: string | null;
        jobTitle: string | null;
        branch: string | null;
        costCenter: string | null;
        periodCode: string | null;
        revision: number;
        status: string;
        currency: string;
        gross: string;
        deductions: string;
        tax: string;
        employeeInsurance: string;
        employerInsurance: string;
        net: string;
        issuedAt: string | null;
        timeSummary: TimeSummary | null;
        lines: Line[];
    };
};

function minutesLabel(minutes: number): string {
    return Math.floor(minutes / 60) + ' ساعت و ' + (minutes % 60) + ' دقیقه';
}

export default function PayrollSlipShow({ workspace, slip }: Props) {
    const amount = (value: string): ReactNode =>
        formatCurrencyAmount(value, slip.currency);
    return (
        <>
            <Head title={'فیش حقوقی ' + (slip.employeeCode ?? '')} />
            <main dir="rtl" className="mx-auto max-w-4xl space-y-6 p-4 md:p-8">
                <header className="flex flex-wrap items-center justify-between gap-3 print:hidden">
                    <Link
                        href={'/workspaces/' + workspace.id + '/payroll'}
                        className="inline-flex items-center gap-2 text-sm text-muted-foreground"
                    >
                        <ArrowRight className="size-4" />
                        بازگشت به حقوق
                    </Link>
                    <Button type="button" onClick={() => window.print()}>
                        <Printer className="ms-2 size-4" />
                        چاپ فیش
                    </Button>
                </header>
                <article className="space-y-6 rounded-xl border bg-background p-5 md:p-8 print:border-0 print:p-0">
                    <div className="flex flex-wrap justify-between gap-4 border-b pb-5">
                        <div>
                            <h1 className="text-2xl font-bold">فیش حقوقی</h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {workspace.name}
                            </p>
                        </div>
                        <div className="text-left text-sm">
                            <p>شماره فیش: {slip.id}</p>
                            <p>
                                دوره: {slip.periodCode ?? '—'} · نسخه{' '}
                                {slip.revision}
                            </p>
                            <p>
                                وضعیت:{' '}
                                {slip.status === 'issued'
                                    ? 'صادرشده'
                                    : 'پیش‌نویس'}
                            </p>
                        </div>
                    </div>
                    <section className="grid gap-3 rounded-lg bg-muted/40 p-4 sm:grid-cols-2">
                        <p>
                            نام پرسنل:{' '}
                            <strong>{slip.employeeName ?? '—'}</strong>
                        </p>
                        <p>
                            کد: <strong>{slip.employeeCode ?? '—'}</strong>
                        </p>
                        <p>قرارداد: {slip.contractNumber ?? '—'}</p>
                        <p>عنوان شغلی: {slip.jobTitle ?? '—'}</p>
                        <p>شعبه: {slip.branch ?? '—'}</p>
                        <p>مرکز هزینه: {slip.costCenter ?? '—'}</p>
                    </section>
                    {slip.timeSummary ? (
                        <section className="space-y-3 rounded-xl border p-4">
                            <div>
                                <h2 className="font-semibold">خلاصه کارکرد تأییدشده</h2>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    بازه {slip.timeSummary.periodStartsOn} تا {slip.timeSummary.periodEndsOn}
                                    {' · '}{slip.timeSummary.approvedEntryCount} ورودی تأییدشده
                                </p>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">حضور ثبت‌شده</p>
                                    <p className="mt-1 font-semibold tabular-nums">{minutesLabel(slip.timeSummary.attendanceMinutes)}</p>
                                    <p className="mt-1 text-xs text-muted-foreground">{slip.timeSummary.attendanceDays} روز حضور</p>
                                </div>
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">مرخصی با حقوق</p>
                                    <p className="mt-1 font-semibold tabular-nums">{minutesLabel(slip.timeSummary.paidLeaveMinutes)}</p>
                                </div>
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">مرخصی بدون حقوق</p>
                                    <p className="mt-1 font-semibold tabular-nums">{minutesLabel(slip.timeSummary.unpaidLeaveMinutes)}</p>
                                </div>
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">اضافه‌کاری تأییدشده</p>
                                    <p className="mt-1 font-semibold tabular-nums">{minutesLabel(slip.timeSummary.overtimeMinutes)}</p>
                                </div>
                            </div>
                            <p className="text-xs leading-6 text-muted-foreground">
                                این خلاصه، Snapshot تغییرناپذیر ورودی‌های تأییدشده در زمان محاسبه است.
                                تا زمان تعریف و تأیید قواعد قانونی و قراردادی، این ساعات به‌صورت خودکار ضریب اضافه‌کاری،
                                کسر غیبت یا تسهیم حقوق ایجاد نمی‌کنند.
                            </p>
                        </section>
                    ) : null}
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[500px] text-sm">
                            <thead className="border-b text-right">
                                <tr>
                                    <th className="p-3">شرح</th>
                                    <th className="p-3">نوع</th>
                                    <th className="p-3">تعداد / ساعت / روز</th>
                                    <th className="p-3">نرخ واحد</th>
                                    <th className="p-3">مبلغ</th>
                                </tr>
                            </thead>
                            <tbody>
                                {slip.lines.map((line, index) => (
                                    <tr
                                        key={line.code + '-' + index}
                                        className="border-b last:border-0"
                                    >
                                        <td className="p-3">
                                            {line.description}
                                        </td>
                                        <td className="p-3">
                                            {line.employerCost
                                                ? 'هزینه کارفرما'
                                                : line.type === 'deduction'
                                                  ? 'کسور'
                                                  : line.type === 'earning'
                                                    ? 'مزایا'
                                                    : line.type}
                                        </td>
                                        <td className="p-3 tabular-nums">{line.quantity}</td>
                                        <td className="p-3 tabular-nums">
                                            {amount(line.unitRate)}
                                        </td>
                                        <td className="p-3 tabular-nums">
                                            {amount(line.amount)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <section className="grid gap-3 sm:grid-cols-2">
                        <div className="rounded-lg border p-4">
                            <p className="text-sm text-muted-foreground">
                                حقوق ناخالص
                            </p>
                            <p className="mt-1 text-lg font-semibold">
                                {amount(slip.gross)}
                            </p>
                        </div>
                        <div className="rounded-lg border p-4">
                            <p className="text-sm text-muted-foreground">
                                کسورات ثبت‌شده
                            </p>
                            <p className="mt-1 text-lg font-semibold">
                                {amount(slip.deductions)}
                            </p>
                        </div>
                        <div className="rounded-lg border p-4">
                            <p className="text-sm text-muted-foreground">
                                مالیات حقوق
                            </p>
                            <p className="mt-1 text-lg font-semibold">
                                {amount(slip.tax)}
                            </p>
                        </div>
                        <div className="rounded-lg border p-4">
                            <p className="text-sm text-muted-foreground">
                                بیمه سهم کارمند
                            </p>
                            <p className="mt-1 text-lg font-semibold">
                                {amount(slip.employeeInsurance)}
                            </p>
                        </div>
                    </section>
                    <div className="rounded-xl border-2 p-5">
                        <p className="text-sm text-muted-foreground">
                            خالص پرداختی
                        </p>
                        <p className="mt-2 text-2xl font-bold">
                            {amount(slip.net)}
                        </p>
                        <p className="mt-3 text-xs text-muted-foreground">
                            هزینه بیمه سهم کارفرما:{' '}
                            {amount(slip.employerInsurance)}
                        </p>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        تاریخ صدور: {slip.issuedAt ?? 'هنوز صادر نشده'}
                    </p>
                </article>
            </main>
        </>
    );
}
