import { Head, Link, router, useForm } from '@inertiajs/react';

import { PageContextHeader } from '@/components/page-context-header';import { useState } from 'react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import BusinessTaskSection from '@/components/workspaces/core/BusinessTaskSection';
import TaskDisclosure from '@/components/workspaces/core/TaskDisclosure';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    formatPersianDate,
    formatPersianDateTime,
} from '@/lib/persian-calendar';

type Run = {
    id: number;
    periodId: number;
    periodCode: string;
    periodTitle: string;
    periodEndsOn: string;
    branchId: number | null;
    branchName: string | null;
    revision: number;
    status: string;
    currency: string;
    employeeCount: number;
    grossTotal: string;
    netTotal: string;
    journalEntryId: number;
};

type Slip = {
    id: number;
    employeeId: number;
    employeeCode: string;
    employeeName: string;
    branchId: number | null;
    currency: string;
    grossAmount: string;
    netAmount: string;
};

type ChartAccount = {
    id: number;
    code: string;
    name: string;
    side: 'debit' | 'credit';
    accountType: string;
};

type SlipSnapshot = {
    slip_id: number;
    employee_id: number;
    branch_id: number | null;
    currency: string;
    gross: string;
    deductions: string;
    tax: string;
    employee_insurance: string;
    employer_insurance: string;
    net: string;
};

type Correction = {
    id: number;
    runId: number;
    periodCode: string;
    revision: number;
    branchName: string | null;
    currency: string;
    status:
        | 'draft'
        | 'pending_review'
        | 'approved'
        | 'rejected'
        | 'posted'
        | 'cancelled';
    reason: string;
    createdBy: number;
    submittedBy: number | null;
    reviewedBy: number | null;
    creatorName: string | null;
    reviewerName: string | null;
    replacementJournalEntryId: number | null;
    reversalJournalEntryId: number | null;
    createdAt: string;
    submittedAt: string | null;
    reviewedAt: string | null;
    postedAt: string | null;
    cancelledBy: number | null;
    cancellerName: string | null;
    cancelReason: string | null;
    cancelledAt: string | null;
    slipTotals: {
        before: SlipSnapshot[];
        preview: SlipSnapshot[];
        posted: SlipSnapshot[];
    };
};

type CorrectionLine = {
    id: number;
    correctionId: number;
    originalSlipId: number;
    type: string;
    componentCode: string;
    description: string;
    amountDelta: string;
    employeeCode: string;
    employeeName: string;
};

type CorrectionEvent = {
    id: number;
    correctionId: number;
    eventKey: string;
    fromStatus: string | null;
    toStatus: string;
    summary: string;
    metadata: Record<string, unknown> | null;
    actorName: string | null;
    occurredAt: string;
};

type DraftLine = {
    original_slip_id: string;
    correction_type: string;
    component_code: string;
    description: string;
    amount_delta: string;
    chart_account_id: string;
};

type Props = {
    workspace: {
        id: number;
        name: string;
        currency: string | null;
        currencyPrecision: number;
        timezone: string;
    };
    currentUserId: number;
    canManage: boolean;
    canPostLedger: boolean;
    runs: Run[];
    selectedRunId: number | null;
    selectedRun: Run | null;
    effectiveJournalId: number | null;
    slips: Slip[];
    accounts: ChartAccount[];
    corrections: Correction[];
    correctionLines: CorrectionLine[];
    events: CorrectionEvent[];
};

const statusLabels: Record<Correction['status'], string> = {
    draft: 'پیش‌نویس',
    pending_review: 'در انتظار بررسی مستقل',
    approved: 'تأییدشده برای ثبت',
    rejected: 'ردشده',
    posted: 'ثبت‌شده در دفترکل',
    cancelled: 'لغوشده توسط سازنده',
};

const typeLabels: Record<string, string> = {
    earning: 'حقوق و مزایا',
    deduction: 'کسور',
    tax: 'مالیات',
    insurance: 'بیمه سهم کارمند',
    employer_insurance: 'بیمه سهم کارفرما',
    other: 'ردیف موازنه حسابداری',
};

const eventLabels: Record<string, string> = {
    created: 'ایجاد پیش‌نویس',
    submitted: 'ارسال برای بررسی',
    approved: 'تأیید مستقل',
    rejected: 'رد اصلاحیه',
    cancelled: 'لغو پیش‌نویس توسط سازنده',
    posted: 'برگشت و ثبت سند جایگزین',
};

function parseUnits(value: string, precision: number): bigint | null {
    const match = /^(-?)(0|[1-9][0-9]*)(?:\.([0-9]+))?$/.exec(value.trim());
    if (!match) {
        return null;
    }

    const fraction = match[3] ?? '';
    if (fraction.length > precision) {
        return null;
    }

    const scale = 10n ** BigInt(precision);
    const units =
        BigInt(match[2]) * scale +
        BigInt((fraction + '0'.repeat(precision)).slice(0, precision) || '0');

    return match[1] === '-' ? -units : units;
}

function formatUnits(value: bigint, precision: number): string {
    const negative = value < 0n;
    const absolute = negative ? -value : value;
    const scale = 10n ** BigInt(precision);
    const whole = absolute / scale;

    if (precision === 0) {
        return (negative ? '-' : '') + whole.toString();
    }

    const fraction = (absolute % scale).toString().padStart(precision, '0');

    return (negative ? '-' : '') + whole.toString() + '.' + fraction;
}

export default function PayrollCorrectionsIndex(props: Props) {
    const [message, setMessage] = useState('');
    const [rejectingId, setRejectingId] = useState<number | null>(null);
    const [cancellingId, setCancellingId] = useState<number | null>(null);
    const rejectForm = useForm({ reason: '' });
    const cancelForm = useForm({ reason: '' });

    const emptyLine: DraftLine = {
        original_slip_id: '',
        correction_type: 'earning',
        component_code: 'BASE_SALARY',
        description: '',
        amount_delta: '',
        chart_account_id: '',
    };

    const form = useForm({
        run_id: props.selectedRunId?.toString() ?? '',
        reason: '',
        lines: [
            { ...emptyLine },
            {
                ...emptyLine,
                correction_type: 'other',
                component_code: 'NET_PAYABLE',
                description: 'مقابل خالص پرداختی',
            },
        ],
    });
    const formErrors = form.errors as unknown as Record<
        string,
        string | undefined
    >;

    const scale = props.workspace.currencyPrecision;
    const accountById = new Map(
        props.accounts.map((account) => [account.id.toString(), account]),
    );
    const deltas = form.data.lines.map((line) => ({
        account: accountById.get(line.chart_account_id),
        amount: parseUnits(line.amount_delta, scale),
    }));

    let debitDelta = 0n;
    let creditDelta = 0n;
    for (const delta of deltas) {
        if (!delta.account || delta.amount === null) {
            continue;
        }

        if (delta.account.side === 'debit') {
            debitDelta += delta.amount;
        } else {
            creditDelta += delta.amount;
        }
    }

    const balancedDelta =
        form.data.lines.length >= 2 &&
        deltas.every(
            (delta) =>
                delta.account !== undefined &&
                delta.amount !== null &&
                delta.amount !== 0n,
        ) &&
        debitDelta === creditDelta;

    function updateLine(index: number, field: keyof DraftLine, value: string) {
        form.setData(
            'lines',
            form.data.lines.map((line, lineIndex) => {
                if (lineIndex !== index) {
                    return line;
                }

                if (field === 'correction_type' && value === 'other') {
                    return {
                        ...line,
                        correction_type: value,
                        component_code: 'NET_PAYABLE',
                        description: 'مقابل خالص پرداختی',
                        chart_account_id: '',
                    };
                }

                return { ...line, [field]: value };
            }),
        );
    }

    function availableAccountsFor(type: string): ChartAccount[] {
        return props.accounts.filter((account) => {
            if (type === 'earning' || type === 'employer_insurance') {
                return (
                    account.side === 'debit' &&
                    account.accountType === 'expense'
                );
            }

            if (type === 'deduction') {
                return (
                    account.side === 'credit' &&
                    ['asset', 'liability'].includes(account.accountType)
                );
            }

            if (type === 'tax' || type === 'insurance' || type === 'other') {
                return (
                    account.side === 'credit' &&
                    account.accountType === 'liability'
                );
            }

            return false;
        });
    }

    function chooseRun(value: string) {
        router.get(
            '/workspaces/' + props.workspace.id + '/payroll/corrections',
            value ? { run_id: Number(value) } : {},
            { preserveScroll: true, preserveState: false, replace: true },
        );
    }

    function submitCorrection(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setMessage('');
        form.post(
            '/workspaces/' + props.workspace.id + '/payroll/corrections',
            {
                preserveScroll: true,
                onSuccess: () => {
                    form.reset('reason', 'lines');
                    setMessage(
                        'پیش‌نویس اصلاحیه ثبت شد. اجرای اصلی و فیش‌های صادرشده تغییر نکردند.',
                    );
                },
                onError: () =>
                    setMessage(
                        'ثبت اصلاحیه انجام نشد؛ تعادل مبالغ، حساب‌ها و فیش‌های انتخابی را بررسی کنید.',
                    ),
            },
        );
    }

    function postAction(
        correctionId: number,
        action: 'submit' | 'approve' | 'post-ledger',
    ) {
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/payroll/corrections/' +
                correctionId +
                '/' +
                action,
            {},
            {
                preserveScroll: true,
                onSuccess: () =>
                    setMessage('عملیات اصلاحیه با موفقیت انجام شد.'),
                onError: () =>
                    setMessage(
                        'عملیات انجام نشد؛ وضعیت اصلاحیه و سطح دسترسی را بررسی کنید.',
                    ),
            },
        );
    }

    const formatDate = (value: string | null) =>
        formatPersianDateTime(value, props.workspace.timezone);

    return (
        <>
            <Head title={'اصلاحات معوق حقوق ـ ' + props.workspace.name} />
            <div
                dir="rtl"
                className="workspace-command-page workspace-command-page--payroll mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <PageContextHeader
                                    title={<>اصلاح حقوق دوره‌های نهایی‌شده</>}
                                    description={<>اصلاحیه مستقل با دلیل، Snapshot رمزنگاری‌شده،
                                            تأییدکننده جداگانه و سند معکوس/جایگزین؛ اجرای اصلی و
                                            فیش‌های صادرشده بازنویسی نمی‌شوند.</>}
                                    backAction={<>
                <Link
                                            href={
                                                '/workspaces/' + props.workspace.id + '/payroll'
                                            }
                                            className="text-sm text-muted-foreground hover:underline"
                                        >
                                            بازگشت به حقوق و دستمزد
                                        </Link>
                </>}
                                >
                                    <div className="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                <div className="rounded-lg border px-4 py-2 text-sm">
                                        ارز سازمان:{' '}
                                        <strong>{props.workspace.currency ?? '—'}</strong>
                                    </div>
                                    </div>
                                </PageContextHeader>

                {message ? (
                    <p role="status" className="rounded-lg border p-3 text-sm">
                        {message}
                    </p>
                ) : null}

                <BusinessTaskSection
                    className="payroll-correction-draft-card"
                    title="ساخت پیش‌نویس اصلاحیه"
                    description="برای اصلاح دوره نهایی‌شده، دلیل مستند و ردیف‌های اصلاحی را ثبت کنید."
                >
                    <div className="space-y-1">
                        <p className="text-xs leading-6 text-muted-foreground">
                            فقط اجرای ثبت‌شده در دفترکل قابل انتخاب است. مقدار
                            تغییر هر حساب به‌صورت علامت‌دار ثبت می‌شود: مقدار مثبت
                            مانده همان سمت حساب را افزایش می‌دهد و مقدار منفی آن
                            را کاهش می‌دهد. ردیف‌های حقوق، کسور، مالیات و بیمه اثر
                            فیش را تغییر می‌دهند؛ ردیف «موازنه حسابداری» فقط طرف
                            مقابل ثبت دفترکل است و در جمع فیش وارد نمی‌شود. هر
                            فیش باید جداگانه متوازن باشد و جمع تغییرات بدهکار و
                            بستانکار نیز دقیقاً برابر بماند.
                        </p>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="correction-run">اجرای حقوق اصلی</Label>
                        <select
                            id="correction-run"
                            value={props.selectedRunId?.toString() ?? ''}
                            onChange={(event) => chooseRun(event.target.value)}
                            className="h-11 w-full rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="">انتخاب اجرای ثبت‌شده</option>
                            {props.runs.map((run) => (
                                <option key={run.id} value={run.id}>
                                    {run.periodCode} · نسخه {run.revision} ·{' '}
                                    {run.branchName ?? 'کل فضای کاری'} ·{' '}
                                    {run.employeeCount} پرسنل · {run.currency}
                                </option>
                            ))}
                        </select>
                        {props.runs.length === 0 ? (
                            <p className="text-xs text-muted-foreground">
                                اجرای ثبت‌شده واجد شرایطی برای اصلاح وجود ندارد.
                            </p>
                        ) : null}
                    </div>

                    {props.selectedRun ? (
                        <div className="grid gap-3 rounded-lg bg-muted/40 p-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                            <p>
                                دوره:{' '}
                                <strong>{props.selectedRun.periodTitle}</strong>
                            </p>
                            <p>
                                تاریخ پایان:{' '}
                                <strong>
                                    {formatPersianDate(
                                        props.selectedRun.periodEndsOn,
                                    )}
                                </strong>
                            </p>
                            <p>
                                سند مؤثر دفترکل:{' '}
                                <strong>#{props.effectiveJournalId}</strong>
                            </p>
                            <p>
                                تعداد پرسنل:{' '}
                                <strong>
                                    {props.selectedRun.employeeCount}
                                </strong>
                            </p>
                        </div>
                    ) : null}

                    {props.selectedRun && props.canManage ? (
                        <form onSubmit={submitCorrection} className="space-y-4">
                            <div className="space-y-2">
                                <Label htmlFor="correction-reason">
                                    دلیل اصلاح
                                </Label>
                                <textarea
                                    id="correction-reason"
                                    required
                                    minLength={5}
                                    maxLength={500}
                                    rows={2}
                                    value={form.data.reason}
                                    onChange={(event) =>
                                        form.setData(
                                            'reason',
                                            event.target.value,
                                        )
                                    }
                                    className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                    placeholder="علت و مستند اصلاح مبلغ حقوق دوره را توضیح دهید."
                                />
                                <InputError message={form.errors.reason} />
                            </div>

                            <div className="space-y-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h3 className="font-semibold">
                                        ردیف‌های اصلاحی حسابداری
                                    </h3>
                                    <span className="text-xs text-muted-foreground">
                                        هر ردیف باید به فیش همان دوره و حساب
                                        موجود در سند اصلی متصل باشد.
                                    </span>
                                </div>

                                {form.data.lines.map((line, index) => (
                                    <div
                                        key={index}
                                        className="space-y-3 rounded-lg border p-3"
                                    >
                                        <div className="flex items-center justify-between">
                                            <p className="text-sm font-semibold">
                                                ردیف {index + 1}
                                            </p>
                                            {form.data.lines.length > 2 ? (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        form.setData(
                                                            'lines',
                                                            form.data.lines.filter(
                                                                (_, rowIndex) =>
                                                                    rowIndex !==
                                                                    index,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    حذف ردیف
                                                </Button>
                                            ) : null}
                                        </div>

                                        <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                                            <div className="space-y-1">
                                                <Label htmlFor="payroll-correction-original-slip">
                                                    فیش پرسنل
                                                </Label>
                                                <select
                                                    id="payroll-correction-original-slip"
                                                    required
                                                    value={
                                                        line.original_slip_id
                                                    }
                                                    onChange={(event) =>
                                                        updateLine(
                                                            index,
                                                            'original_slip_id',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-11 w-full rounded-md border bg-background px-2 text-sm"
                                                >
                                                    <option value="">
                                                        انتخاب فیش
                                                    </option>
                                                    {props.slips.map((slip) => (
                                                        <option
                                                            key={slip.id}
                                                            value={slip.id}
                                                        >
                                                            {slip.employeeCode}{' '}
                                                            ·{' '}
                                                            {slip.employeeName}
                                                        </option>
                                                    ))}
                                                </select>
                                                <InputError
                                                    message={
                                                        formErrors[
                                                            'lines.' +
                                                                index +
                                                                '.original_slip_id'
                                                        ]
                                                    }
                                                />
                                            </div>

                                            <div className="space-y-1">
                                                <Label htmlFor="payroll-correction-type">
                                                    نوع اصلاح
                                                </Label>
                                                <select
                                                    id="payroll-correction-type"
                                                    value={line.correction_type}
                                                    onChange={(event) =>
                                                        updateLine(
                                                            index,
                                                            'correction_type',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-11 w-full rounded-md border bg-background px-2 text-sm"
                                                >
                                                    <option value="earning">
                                                        حقوق و مزایا
                                                    </option>
                                                    <option value="deduction">
                                                        کسور
                                                    </option>
                                                    <option value="tax">
                                                        مالیات
                                                    </option>
                                                    <option value="insurance">
                                                        بیمه سهم کارمند
                                                    </option>
                                                    <option value="employer_insurance">
                                                        بیمه سهم کارفرما
                                                    </option>
                                                    <option value="other">
                                                        ردیف موازنه حسابداری
                                                    </option>
                                                </select>
                                            </div>

                                            <div className="space-y-1">
                                                <Label htmlFor="payroll-correction-component-code">
                                                    کد مولفه
                                                </Label>
                                                <Input
                                                    id="payroll-correction-component-code"
                                                    required
                                                    maxLength={48}
                                                    value={
                                                        line.correction_type ===
                                                        'other'
                                                            ? 'NET_PAYABLE'
                                                            : line.component_code
                                                    }
                                                    disabled={
                                                        line.correction_type ===
                                                        'other'
                                                    }
                                                    onChange={(event) =>
                                                        updateLine(
                                                            index,
                                                            'component_code',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                            </div>

                                            <div className="space-y-1">
                                                <Label htmlFor="payroll-correction-chart-account">
                                                    حساب معین و سمت آن
                                                </Label>
                                                <select
                                                    id="payroll-correction-chart-account"
                                                    required
                                                    value={
                                                        line.chart_account_id
                                                    }
                                                    onChange={(event) =>
                                                        updateLine(
                                                            index,
                                                            'chart_account_id',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-11 w-full rounded-md border bg-background px-2 text-sm"
                                                >
                                                    <option value="">
                                                        انتخاب حساب معین
                                                    </option>
                                                    {availableAccountsFor(
                                                        line.correction_type,
                                                    ).map((account) => (
                                                        <option
                                                            key={account.id}
                                                            value={account.id}
                                                        >
                                                            {account.code} ·{' '}
                                                            {account.name} ·{' '}
                                                            {account.side ===
                                                            'debit'
                                                                ? 'بدهکار'
                                                                : 'بستانکار'}
                                                        </option>
                                                    ))}
                                                </select>
                                                {line.correction_type ===
                                                'other' ? (
                                                    <p className="text-xs leading-5 text-muted-foreground">
                                                        ردیف موازنه فقط از حساب
                                                        بدهیِ بستانکار و کد ثابت
                                                        NET_PAYABLE استفاده
                                                        می‌کند.
                                                    </p>
                                                ) : null}
                                            </div>

                                            <div className="space-y-1">
                                                <Label htmlFor="payroll-correction-amount">
                                                    مبلغ تغییر (
                                                    {props.selectedRun
                                                        ?.currency ??
                                                        props.workspace
                                                            .currency ??
                                                        '—'}
                                                    )
                                                </Label>
                                                <Input
                                                    id="payroll-correction-amount"
                                                    required
                                                    type="number"
                                                    step={
                                                        scale === 0
                                                            ? '1'
                                                            : '0.' +
                                                              '0'.repeat(
                                                                  Math.max(
                                                                      0,
                                                                      scale - 1,
                                                                  ),
                                                              ) +
                                                              '1'
                                                    }
                                                    value={line.amount_delta}
                                                    onChange={(event) =>
                                                        updateLine(
                                                            index,
                                                            'amount_delta',
                                                            event.target.value,
                                                        )
                                                    }
                                                    placeholder="مثبت یا منفی"
                                                />
                                                <InputError
                                                    message={
                                                        formErrors[
                                                            'lines.' +
                                                                index +
                                                                '.amount_delta'
                                                        ]
                                                    }
                                                />
                                            </div>

                                            <div className="space-y-1">
                                                <Label htmlFor="payroll-correction-description">
                                                    شرح اصلاح
                                                </Label>
                                                <Input
                                                    id="payroll-correction-description"
                                                    required
                                                    minLength={2}
                                                    maxLength={180}
                                                    value={line.description}
                                                    onChange={(event) =>
                                                        updateLine(
                                                            index,
                                                            'description',
                                                            event.target.value,
                                                        )
                                                    }
                                                    placeholder="توضیح ردیف اصلاحی"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                ))}

                                <div className="flex flex-wrap items-center gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={
                                            form.data.lines.length >= 80 ||
                                            props.accounts.length === 0
                                        }
                                        onClick={() =>
                                            form.setData('lines', [
                                                ...form.data.lines,
                                                { ...emptyLine },
                                            ])
                                        }
                                    >
                                        افزودن ردیف
                                    </Button>
                                </div>

                                <div className="grid gap-2 rounded-lg bg-muted/40 p-3 text-sm sm:grid-cols-3">
                                    <p>
                                        تغییر بدهکار:{' '}
                                        <strong className="tabular-nums">
                                            {formatUnits(debitDelta, scale)}
                                        </strong>
                                    </p>
                                    <p>
                                        تغییر بستانکار:{' '}
                                        <strong className="tabular-nums">
                                            {formatUnits(creditDelta, scale)}
                                        </strong>
                                    </p>
                                    <p
                                        className={
                                            balancedDelta
                                                ? 'text-foreground'
                                                : 'text-destructive'
                                        }
                                    >
                                        {balancedDelta
                                            ? 'تغییرات متوازن است.'
                                            : 'تغییرات باید غیرصفر و دقیقاً متوازن شوند.'}
                                    </p>
                                </div>
                            </div>

                            <InputError message={form.errors.lines} />
                            <Button
                                type="submit"
                                disabled={
                                    form.processing ||
                                    !balancedDelta ||
                                    !props.accounts.length
                                }
                            >
                                {form.processing
                                    ? 'در حال ذخیره…'
                                    : 'ذخیره پیش‌نویس اصلاحیه'}
                            </Button>
                        </form>
                    ) : props.selectedRun ? (
                        <p className="rounded-lg border p-3 text-sm text-muted-foreground">
                            مجوز مدیریت و اصلاح حقوق برای ثبت پیش‌نویس لازم است.
                        </p>
                    ) : null}
                </BusinessTaskSection>

                <section className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-lg font-semibold">
                            تاریخچه اصلاحیه‌ها
                        </h2>
                        <span className="text-xs text-muted-foreground">
                            ۵۰ مورد اخیر در محدوده مجاز شما
                        </span>
                    </div>

                    {props.corrections.length === 0 ? (
                        <p className="rounded-xl border p-6 text-sm text-muted-foreground">
                            هنوز اصلاحیه‌ای ثبت نشده است.
                        </p>
                    ) : (
                        <div className="space-y-3">
                            {props.corrections.map((correction) => {
                                const lines = props.correctionLines.filter(
                                    (line) =>
                                        line.correctionId === correction.id,
                                );
                                const events = props.events.filter(
                                    (event) =>
                                        event.correctionId === correction.id,
                                );
                                const beforeTotals = new Map(
                                    correction.slipTotals.before.map((slip) => [
                                        slip.slip_id,
                                        slip,
                                    ]),
                                );
                                const effectiveSlipTotals =
                                    correction.status === 'posted'
                                        ? correction.slipTotals.posted
                                        : correction.slipTotals.preview;
                                const lineBySlipId = new Map(
                                    lines.map((line) => [
                                        line.originalSlipId,
                                        line,
                                    ]),
                                );
                                const mayReview =
                                    props.canManage &&
                                    correction.status === 'pending_review' &&
                                    correction.createdBy !==
                                        props.currentUserId &&
                                    correction.submittedBy !==
                                        props.currentUserId;

                                return (
                                    <article
                                        key={correction.id}
                                        className="space-y-3 rounded-xl border p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div className="space-y-1">
                                                <p className="font-semibold">
                                                    اصلاحیه #{correction.id} ·
                                                    دوره {correction.periodCode}{' '}
                                                    · نسخه {correction.revision}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    اجرا #{correction.runId} ·{' '}
                                                    {correction.branchName ??
                                                        'کل فضای کاری'}{' '}
                                                    · {correction.currency}
                                                </p>
                                                <p className="text-sm leading-6">
                                                    {correction.reason}
                                                </p>
                                            </div>
                                            <span className="rounded-full border px-3 py-1 text-xs">
                                                {
                                                    statusLabels[
                                                        correction.status
                                                    ]
                                                }
                                            </span>
                                        </div>

                                        <div className="grid gap-2 text-xs text-muted-foreground sm:grid-cols-2">
                                            <p>
                                                ایجادکننده:{' '}
                                                {correction.creatorName ??
                                                    'کاربر حذف‌شده'}
                                            </p>
                                            <p>
                                                بررسی‌کننده:{' '}
                                                {correction.reviewerName ?? '—'}
                                            </p>
                                            <p>
                                                ایجاد:{' '}
                                                {formatDate(
                                                    correction.createdAt,
                                                )}
                                            </p>
                                            <p>
                                                ثبت:{' '}
                                                {formatDate(
                                                    correction.postedAt,
                                                )}
                                            </p>
                                            {correction.cancelledAt ? (
                                                <p className="sm:col-span-2">
                                                    لغو توسط:{' '}
                                                    {correction.cancellerName ??
                                                        'کاربر حذف‌شده'}{' '}
                                                    ·{' '}
                                                    {formatDate(
                                                        correction.cancelledAt,
                                                    )}
                                                </p>
                                            ) : null}
                                        </div>
                                        {correction.cancelReason ? (
                                            <p className="rounded-lg bg-muted/40 p-3 text-xs leading-5">
                                                دلیل لغو:{' '}
                                                {correction.cancelReason}
                                            </p>
                                        ) : null}

                                        {lines.length > 0 ? (
                                            <div
                                                role="region"
                                                aria-label="جدول خطوط و مقایسه اصلاحیه حقوق؛ پیمایش افقی"
                                                tabIndex={0}
                                                className="overflow-x-auto rounded-lg border"
                                            >
                                                <table className="w-full min-w-[42rem] text-xs">
                                                    <thead className="bg-muted/40 text-right">
                                                        <tr>
                                                            <th className="p-2">
                                                                پرسنل
                                                            </th>
                                                            <th className="p-2">
                                                                نوع
                                                            </th>
                                                            <th className="p-2">
                                                                مولفه
                                                            </th>
                                                            <th className="p-2">
                                                                شرح
                                                            </th>
                                                            <th className="p-2">
                                                                تغییر مبلغ
                                                            </th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {lines.map((line) => (
                                                            <tr
                                                                key={line.id}
                                                                className="border-t"
                                                            >
                                                                <td className="p-2">
                                                                    {
                                                                        line.employeeName
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {
                                                                        line.employeeCode
                                                                    }
                                                                </td>
                                                                <td className="p-2">
                                                                    {typeLabels[
                                                                        line
                                                                            .type
                                                                    ] ??
                                                                        line.type}
                                                                </td>
                                                                <td className="p-2 font-mono">
                                                                    {
                                                                        line.componentCode
                                                                    }
                                                                </td>
                                                                <td className="p-2">
                                                                    {
                                                                        line.description
                                                                    }
                                                                </td>
                                                                <td className="p-2 tabular-nums">
                                                                    {
                                                                        line.amountDelta
                                                                    }{' '}
                                                                    {
                                                                        correction.currency
                                                                    }
                                                                </td>
                                                            </tr>
                                                        ))}
                                                    </tbody>
                                                </table>
                                            </div>
                                        ) : null}

                                        {effectiveSlipTotals.length > 0 ? (
                                            <div className="space-y-2">
                                                <h3 className="text-sm font-semibold">
                                                    مقایسه فیش‌های متأثر از
                                                    اصلاحیه
                                                </h3>
                                                <div
                                                    role="region"
                                                    aria-label="جدول خطوط و مقایسه اصلاحیه حقوق 2؛ پیمایش افقی"
                                                    tabIndex={0}
                                                    className="overflow-x-auto rounded-lg border"
                                                >
                                                    <table className="w-full min-w-[42rem] text-xs">
                                                        <thead className="bg-muted/40 text-right">
                                                            <tr>
                                                                <th className="p-2">
                                                                    پرسنل
                                                                </th>
                                                                <th className="p-2">
                                                                    ناخالص قبل
                                                                </th>
                                                                <th className="p-2">
                                                                    ناخالص بعد
                                                                </th>
                                                                <th className="p-2">
                                                                    خالص قبل
                                                                </th>
                                                                <th className="p-2">
                                                                    خالص بعد
                                                                </th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            {effectiveSlipTotals.map(
                                                                (after) => {
                                                                    const before =
                                                                        beforeTotals.get(
                                                                            after.slip_id,
                                                                        );
                                                                    const employee =
                                                                        lineBySlipId.get(
                                                                            after.slip_id,
                                                                        );

                                                                    return (
                                                                        <tr
                                                                            key={
                                                                                after.slip_id
                                                                            }
                                                                            className="border-t"
                                                                        >
                                                                            <td className="p-2">
                                                                                {employee?.employeeName ??
                                                                                    'پرسنل'}{' '}
                                                                                ·{' '}
                                                                                {employee?.employeeCode ??
                                                                                    after.employee_id}
                                                                            </td>
                                                                            <td className="p-2 tabular-nums">
                                                                                {before
                                                                                    ? before.gross +
                                                                                      ' ' +
                                                                                      correction.currency
                                                                                    : '—'}
                                                                            </td>
                                                                            <td className="p-2 tabular-nums">
                                                                                {after.gross +
                                                                                    ' ' +
                                                                                    correction.currency}
                                                                            </td>
                                                                            <td className="p-2 tabular-nums">
                                                                                {before
                                                                                    ? before.net +
                                                                                      ' ' +
                                                                                      correction.currency
                                                                                    : '—'}
                                                                            </td>
                                                                            <td className="p-2 font-semibold tabular-nums">
                                                                                {after.net +
                                                                                    ' ' +
                                                                                    correction.currency}
                                                                            </td>
                                                                        </tr>
                                                                    );
                                                                },
                                                            )}
                                                        </tbody>
                                                    </table>
                                                </div>
                                                <p className="text-xs leading-5 text-muted-foreground">
                                                    {correction.status ===
                                                    'posted'
                                                        ? 'این ارقام از Snapshot نهایی پس از ثبت دفترکل خوانده شده‌اند.'
                                                        : 'این ارقام پیش‌نمایش رمزنگاری‌شده قبل از ثبت هستند؛ مبلغ نهایی در زمان تأیید مجدد محاسبه می‌شود.'}
                                                </p>
                                            </div>
                                        ) : null}

                                        {correction.reversalJournalEntryId ||
                                        correction.replacementJournalEntryId ? (
                                            <p className="text-xs text-muted-foreground">
                                                سند معکوس: #
                                                {correction.reversalJournalEntryId ??
                                                    '—'}{' '}
                                                · سند جایگزین: #
                                                {correction.replacementJournalEntryId ??
                                                    '—'}
                                            </p>
                                        ) : null}

                                        <div className="flex flex-wrap gap-2">
                                            {props.canManage &&
                                            correction.status === 'draft' &&
                                            correction.createdBy ===
                                                props.currentUserId ? (
                                                <>
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            postAction(
                                                                correction.id,
                                                                'submit',
                                                            )
                                                        }
                                                    >
                                                        ارسال برای بررسی مستقل
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() => {
                                                            setCancellingId(
                                                                cancellingId ===
                                                                    correction.id
                                                                    ? null
                                                                    : correction.id,
                                                            );
                                                            cancelForm.reset();
                                                            cancelForm.clearErrors();
                                                        }}
                                                    >
                                                        لغو پیش‌نویس
                                                    </Button>
                                                </>
                                            ) : null}

                                            {mayReview ? (
                                                <>
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            postAction(
                                                                correction.id,
                                                                'approve',
                                                            )
                                                        }
                                                    >
                                                        تأیید مستقل
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="destructive"
                                                        onClick={() => {
                                                            setRejectingId(
                                                                rejectingId ===
                                                                    correction.id
                                                                    ? null
                                                                    : correction.id,
                                                            );
                                                            rejectForm.reset();
                                                            rejectForm.clearErrors();
                                                        }}
                                                    >
                                                        رد اصلاحیه
                                                    </Button>
                                                </>
                                            ) : null}

                                            {props.canManage &&
                                            props.canPostLedger &&
                                            correction.status === 'approved' ? (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        postAction(
                                                            correction.id,
                                                            'post-ledger',
                                                        )
                                                    }
                                                >
                                                    برگشت و ثبت سند جایگزین
                                                </Button>
                                            ) : null}
                                        </div>

                                        {cancellingId === correction.id &&
                                        props.canManage &&
                                        correction.status === 'draft' &&
                                        correction.createdBy ===
                                            props.currentUserId ? (
                                            <TaskDisclosure
                                                title="لغو پیش‌نویس اصلاحیه"
                                                description="دلیل لغو این پیش‌نویس را برای ثبت در سابقه وارد کنید."
                                                defaultOpen
                                            >
                                                <form
                                                    onSubmit={(event) => {
                                                        event.preventDefault();
                                                        cancelForm.post(
                                                            '/workspaces/' +
                                                                props.workspace
                                                                    .id +
                                                                '/payroll/corrections/' +
                                                                correction.id +
                                                                '/cancel',
                                                            {
                                                                preserveScroll: true,
                                                                onSuccess:
                                                                    () => {
                                                                        setCancellingId(
                                                                            null,
                                                                        );
                                                                        cancelForm.reset();
                                                                        setMessage(
                                                                            'پیش‌نویس لغو شد؛ خطوط و دلیل آن برای سابقه باقی ماند.',
                                                                        );
                                                                    },
                                                                onError: () =>
                                                                    setMessage(
                                                                        'لغو پیش‌نویس انجام نشد. فقط سازنده می‌تواند پیش‌نویس لغونشده را لغو کند.',
                                                                    ),
                                                            },
                                                        );
                                                    }}
                                                    className="space-y-2"
                                                >
                                                    <Label htmlFor="payroll-correction-cancel-reason">
                                                        دلیل لغو پیش‌نویس
                                                    </Label>
                                                    <textarea
                                                        id="payroll-correction-cancel-reason"
                                                        required
                                                        minLength={5}
                                                        maxLength={500}
                                                        rows={2}
                                                        value={
                                                            cancelForm.data
                                                                .reason
                                                        }
                                                        onChange={(event) =>
                                                            cancelForm.setData(
                                                                'reason',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                                        placeholder="چرا پیش‌نویس نباید برای بررسی ارسال شود؟"
                                                    />
                                                    <InputError
                                                        message={
                                                            cancelForm.errors
                                                                .reason
                                                        }
                                                    />
                                                    <div className="flex flex-wrap gap-2">
                                                        <Button
                                                            type="submit"
                                                            size="sm"
                                                            disabled={
                                                                cancelForm.processing
                                                            }
                                                        >
                                                            {cancelForm.processing
                                                                ? 'در حال لغو…'
                                                                : 'ثبت لغو و دلیل'}
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() => {
                                                                setCancellingId(
                                                                    null,
                                                                );
                                                                cancelForm.reset();
                                                                cancelForm.clearErrors();
                                                            }}
                                                        >
                                                            انصراف
                                                        </Button>
                                                    </div>
                                                </form>
                                            </TaskDisclosure>
                                        ) : null}

                                        {rejectingId === correction.id &&
                                        mayReview ? (
                                            <TaskDisclosure
                                                title="رد اصلاحیه حقوق"
                                                description="دلیل رد اصلاحیه را برای ثبت در تاریخچه وارد کنید."
                                                defaultOpen
                                            >
                                                <form
                                                    onSubmit={(event) => {
                                                        event.preventDefault();
                                                        rejectForm.post(
                                                            '/workspaces/' +
                                                                props.workspace
                                                                    .id +
                                                                '/payroll/corrections/' +
                                                                correction.id +
                                                                '/reject',
                                                            {
                                                                preserveScroll: true,
                                                                onSuccess:
                                                                    () => {
                                                                        setRejectingId(
                                                                            null,
                                                                        );
                                                                        rejectForm.reset();
                                                                        setMessage(
                                                                            'اصلاحیه رد شد و دلیل آن در تاریخچه ثبت شد.',
                                                                        );
                                                                    },
                                                            },
                                                        );
                                                    }}
                                                    className="space-y-2"
                                                >
                                                    <Label htmlFor="payroll-correction-reject-reason">
                                                        دلیل رد اصلاحیه
                                                    </Label>
                                                    <textarea
                                                        id="payroll-correction-reject-reason"
                                                        required
                                                        minLength={5}
                                                        maxLength={500}
                                                        rows={2}
                                                        value={
                                                            rejectForm.data
                                                                .reason
                                                        }
                                                        onChange={(event) =>
                                                            rejectForm.setData(
                                                                'reason',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                                    />
                                                    <InputError
                                                        message={
                                                            rejectForm.errors
                                                                .reason
                                                        }
                                                    />
                                                    <Button
                                                        type="submit"
                                                        size="sm"
                                                        variant="destructive"
                                                        disabled={
                                                            rejectForm.processing
                                                        }
                                                    >
                                                        ثبت رد و دلیل
                                                    </Button>
                                                </form>
                                            </TaskDisclosure>
                                        ) : null}

                                        <details className="rounded-lg border px-3 py-2">
                                            <summary className="cursor-pointer text-xs font-medium">
                                                تاریخچه گردش و تصمیم‌ها
                                            </summary>
                                            <ol className="mt-3 space-y-2">
                                                {events.map((event) => (
                                                    <li
                                                        key={event.id}
                                                        className="border-r-2 pr-3 text-xs"
                                                    >
                                                        <p className="font-medium">
                                                            {eventLabels[
                                                                event.eventKey
                                                            ] ?? event.eventKey}
                                                        </p>
                                                        <p className="mt-1 text-muted-foreground">
                                                            {event.summary} ·{' '}
                                                            {event.actorName ??
                                                                'کاربر حذف‌شده'}{' '}
                                                            ·{' '}
                                                            {formatDate(
                                                                event.occurredAt,
                                                            )}
                                                        </p>
                                                    </li>
                                                ))}
                                            </ol>
                                        </details>
                                    </article>
                                );
                            })}
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}
