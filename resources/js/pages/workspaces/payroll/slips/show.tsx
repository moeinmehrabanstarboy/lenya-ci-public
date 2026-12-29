import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Download, Printer } from 'lucide-react';
import type { ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { formatCurrencyAmount } from '@/lib/finance';
import { formatPersianDateTime } from '@/lib/persian-calendar';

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

type EffectiveTotals = {
    gross: string;
    deductions: string;
    tax: string;
    employeeInsurance: string;
    employerInsurance: string;
    net: string;
};

type CorrectionLine = {
    id: number;
    correctionId: number;
    type:
        | 'earning'
        | 'deduction'
        | 'tax'
        | 'insurance'
        | 'employer_insurance'
        | 'other';
    componentCode: string;
    description: string;
    amountDelta: string;
    reason: string;
    postedAt: string;
};

type Props = {
    workspace: { id: number; name: string; timezone: string };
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
        calculationSnapshot: {
            version: string;
            hash: string;
            capturedAt: string;
        } | null;
        timeSummary: TimeSummary | null;
        effectiveTotals: EffectiveTotals | null;
        correctionLines: CorrectionLine[];
        lines: Line[];
    };
};

function formatWorkspaceDateTime(
    value: string | null,
    timezone: string,
): string {
    if (!value) {
        return '—';
    }

    return formatPersianDateTime(value, timezone);
}

function minutesLabel(minutes: number): string {
    return Math.floor(minutes / 60) + ' ساعت و ' + (minutes % 60) + ' دقیقه';
}

export default function PayrollSlipShow({ workspace, slip }: Props) {
    const amount = (value: string): ReactNode =>
        formatCurrencyAmount(value, slip.currency);
    return (
        <>
            <Head title={'فیش حقوقی ' + (slip.employeeCode ?? '')} />
            <div
                dir="rtl"
                className="lenya-print-preview lenya-payroll-slip-preview mx-auto max-w-4xl space-y-6 p-4 md:p-8"
            >
                <header className="flex flex-wrap items-center justify-between gap-3 print:hidden">
                    <Link
                        href={'/workspaces/' + workspace.id + '/payroll'}
                        className="inline-flex items-center gap-2 text-sm text-muted-foreground"
                    >
                        <ArrowRight className="size-4" />
                        بازگشت به حقوق
                    </Link>
                    <div className="flex flex-wrap items-center gap-2">
                        {slip.calculationSnapshot ? (
                            <a
                                href={
                                    '/workspaces/' +
                                    workspace.id +
                                    '/payroll/slips/' +
                                    slip.id +
                                    '/calculation-snapshot'
                                }
                                download
                                className="inline-flex min-h-9 items-center gap-2 rounded-md border px-3 text-sm font-medium hover:bg-muted"
                            >
                                <Download className="size-4" />
                                دریافت Snapshot حسابرسی
                            </a>
                        ) : null}
                        <Button type="button" onClick={() => window.print()}>
                            <Printer className="ms-2 size-4" />
                            چاپ فیش
                        </Button>
                    </div>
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
                    {slip.calculationSnapshot ? (
                        <section className="space-y-2 rounded-xl border p-4">
                            <h2 className="font-semibold">
                                ردپای محاسبه و حسابرسی
                            </h2>
                            <p className="text-xs leading-6 text-muted-foreground">
                                نسخه {slip.calculationSnapshot.version} · ثبت‌شده
                                در{' '}
                                {formatWorkspaceDateTime(
                                    slip.calculationSnapshot.capturedAt,
                                    workspace.timezone,
                                )}
                            </p>
                            <p className="font-mono text-xs break-all text-muted-foreground">
                                SHA-256: {slip.calculationSnapshot.hash}
                            </p>
                        </section>
                    ) : null}
                    {slip.timeSummary ? (
                        <section className="space-y-3 rounded-xl border p-4">
                            <div>
                                <h2 className="font-semibold">
                                    خلاصه کارکرد تأییدشده
                                </h2>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    بازه {slip.timeSummary.periodStartsOn} تا{' '}
                                    {slip.timeSummary.periodEndsOn}
                                    {' · '}
                                    {slip.timeSummary.approvedEntryCount} ورودی
                                    تأییدشده
                                </p>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        حضور ثبت‌شده
                                    </p>
                                    <p className="mt-1 font-semibold tabular-nums">
                                        {minutesLabel(
                                            slip.timeSummary.attendanceMinutes,
                                        )}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {slip.timeSummary.attendanceDays} روز
                                        حضور
                                    </p>
                                </div>
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        مرخصی با حقوق
                                    </p>
                                    <p className="mt-1 font-semibold tabular-nums">
                                        {minutesLabel(
                                            slip.timeSummary.paidLeaveMinutes,
                                        )}
                                    </p>
                                </div>
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        مرخصی بدون حقوق
                                    </p>
                                    <p className="mt-1 font-semibold tabular-nums">
                                        {minutesLabel(
                                            slip.timeSummary.unpaidLeaveMinutes,
                                        )}
                                    </p>
                                </div>
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        اضافه‌کاری تأییدشده
                                    </p>
                                    <p className="mt-1 font-semibold tabular-nums">
                                        {minutesLabel(
                                            slip.timeSummary.overtimeMinutes,
                                        )}
                                    </p>
                                </div>
                            </div>
                            <p className="text-xs leading-6 text-muted-foreground">
                                این خلاصه، Snapshot تغییرناپذیر ورودی‌های تأییدشده
                                در زمان محاسبه است. تا زمان تعریف و تأیید قواعد
                                قانونی و قراردادی، این ساعات به‌صورت خودکار ضریب
                                اضافه‌کاری، کسر غیبت یا تسهیم حقوق ایجاد نمی‌کنند.
                            </p>
                        </section>
                    ) : null}
                    {slip.effectiveTotals && slip.correctionLines.length > 0 ? (
                        <section className="space-y-3 rounded-xl border-2 p-4">
                            <div>
                                <h2 className="font-semibold">
                                    مبالغ مؤثر پس از اصلاحیه‌های ثبت‌شده
                                </h2>
                                <p className="mt-1 text-xs leading-6 text-muted-foreground">
                                    مقادیر اصلی فیش تغییر نکرده‌اند. ارقام زیر بر
                                    اساس اصلاحیه‌هایی محاسبه شده‌اند که پس از بررسی
                                    مستقل در دفترکل ثبت شده‌اند. این جمع، مرجع
                                    اصلاح‌شده است و نسخه اولیه فیش برای حفظ سابقه
                                    همچنان باقی است.
                                </p>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        ناخالص مؤثر
                                    </p>
                                    <p className="mt-1 font-semibold tabular-nums">
                                        {amount(slip.effectiveTotals.gross)}
                                    </p>
                                </div>
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        کسورات مؤثر
                                    </p>
                                    <p className="mt-1 font-semibold tabular-nums">
                                        {amount(
                                            slip.effectiveTotals.deductions,
                                        )}
                                    </p>
                                </div>
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        مالیات مؤثر
                                    </p>
                                    <p className="mt-1 font-semibold tabular-nums">
                                        {amount(slip.effectiveTotals.tax)}
                                    </p>
                                </div>
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        بیمه سهم کارمند مؤثر
                                    </p>
                                    <p className="mt-1 font-semibold tabular-nums">
                                        {amount(
                                            slip.effectiveTotals
                                                .employeeInsurance,
                                        )}
                                    </p>
                                </div>
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">
                                        بیمه سهم کارفرما مؤثر
                                    </p>
                                    <p className="mt-1 font-semibold tabular-nums">
                                        {amount(
                                            slip.effectiveTotals
                                                .employerInsurance,
                                        )}
                                    </p>
                                </div>
                                <div className="rounded-lg border p-3">
                                    <p className="text-xs text-muted-foreground">
                                        خالص پرداختی مؤثر
                                    </p>
                                    <p className="mt-1 text-lg font-bold tabular-nums">
                                        {amount(slip.effectiveTotals.net)}
                                    </p>
                                </div>
                            </div>
                            <div className="space-y-2">
                                <h3 className="text-sm font-semibold">
                                    سوابق اصلاح مؤثر
                                </h3>
                                <div
                                    role="region"
                                    aria-label="جدول سوابق اصلاح فیش؛ پیمایش افقی"
                                    tabIndex={0}
                                    className="overflow-x-auto"
                                >
                                    <table className="w-full min-w-[40rem] text-xs">
                                        <thead className="border-b text-right">
                                            <tr>
                                                <th className="p-2">اصلاحیه</th>
                                                <th className="p-2">نوع</th>
                                                <th className="p-2">مولفه</th>
                                                <th className="p-2">شرح</th>
                                                <th className="p-2">تغییر</th>
                                                <th className="p-2">ثبت</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {slip.correctionLines.map(
                                                (line) => (
                                                    <tr
                                                        key={line.id}
                                                        className="border-b align-top last:border-0"
                                                    >
                                                        <td className="p-2">
                                                            #{line.correctionId}
                                                        </td>
                                                        <td className="p-2">
                                                            {
                                                                {
                                                                    earning:
                                                                        'حقوق و مزایا',
                                                                    deduction:
                                                                        'کسور',
                                                                    tax: 'مالیات',
                                                                    insurance:
                                                                        'بیمه سهم کارمند',
                                                                    employer_insurance:
                                                                        'بیمه سهم کارفرما',
                                                                    other: 'موازنه حسابداری',
                                                                }[line.type]
                                                            }
                                                        </td>
                                                        <td className="p-2 font-mono">
                                                            {line.componentCode}
                                                        </td>
                                                        <td className="max-w-xs p-2 whitespace-normal">
                                                            {line.description}
                                                            <p className="mt-1 text-muted-foreground">
                                                                دلیل:{' '}
                                                                {line.reason}
                                                            </p>
                                                        </td>
                                                        <td className="p-2 tabular-nums">
                                                            {amount(
                                                                line.amountDelta,
                                                            )}
                                                        </td>
                                                        <td className="p-2">
                                                            {formatWorkspaceDateTime(
                                                                line.postedAt,
                                                                workspace.timezone,
                                                            )}
                                                        </td>
                                                    </tr>
                                                ),
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </section>
                    ) : null}
                    <div
                        role="region"
                        aria-label="جدول جزئیات فیش حقوقی؛ پیمایش افقی"
                        tabIndex={0}
                        className="overflow-x-auto"
                    >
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
                                        <td className="p-3 tabular-nums">
                                            {line.quantity}
                                        </td>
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
                        تاریخ صدور:{' '}
                        {slip.issuedAt
                            ? formatWorkspaceDateTime(
                                  slip.issuedAt,
                                  workspace.timezone,
                              )
                            : 'هنوز صادر نشده'}
                    </p>
                </article>
            </div>
        </>
    );
}
