import { Head, Link, usePage } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import {
    formatPersianDate,
    formatPersianDateTime,
} from '@/lib/persian-calendar';

type ChequeEvent = {
    fromStatus: string | null;
    toStatus: string;
    event: string;
    note: string | null;
    occurredAt: string;
    actorName: string | null;
};

type ChequeTransfer = {
    type: 'endorsement' | 'custody';
    from: string;
    to: string;
    note: string | null;
    transferredAt: string;
    actorName: string | null;
};

type SettlementAllocation = {
    settlementSequence: number;
    documentType: 'payable' | 'receivable';
    documentNumber: string | null;
    amount: string;
    currency: string;
    paymentId: number;
    journalEntryId: number;
    settledAt: string;
};

type SettlementReversal = {
    id: number;
    settlementSequence: number;
    direction: 'incoming' | 'outgoing';
    paymentId: number;
    originalJournalEntryId: number;
    reversalJournalEntryId: number;
    reason: string;
    createdAt: string;
    createdBy: string | null;
};

type BankReconciliation = {
    id: number;
    settlementSequence: number;
    bankTransactionId: number;
    direction: 'incoming' | 'outgoing';
    allocationCount: number;
    chequeAmount: string;
    chequeCurrency: string;
    bankDate: string;
    bankReference: string | null;
    bankDescription: string | null;
    bankAmount: string;
    bankCurrency: string;
    matchedAt: string;
    reconciledBy: string | null;
};

type PrintLayout = {
    templateName: string;
    paperSize: 'A4' | 'A5' | 'LETTER';
    headerText: string | null;
    footerText: string | null;
    showBranch: boolean;
    showBankAccount: boolean;
    showReference: boolean;
    showNotes: boolean;
    showStatusHistory: boolean;
    showHolderHistory: boolean;
    showSettlementAllocations: boolean;
    showReversals: boolean;
    showBankReconciliation: boolean;
};

type PrintProps = {
    workspace: { id: number; name: string };
    printLayout: PrintLayout;
    cheque: {
        id: number;
        branchName: string | null;
        accountName: string | null;
        book: {
            bankName: string;
            series: string | null;
            firstNumber: number;
            lastNumber: number;
        } | null;
        payableId: number | null;
        receivableId: number | null;
        direction: 'incoming' | 'outgoing';
        number: string;
        bankName: string;
        partyName: string;
        amount: string;
        currency: string;
        exchangeRate: string | null;
        issueDate: string | null;
        dueDate: string;
        status: string;
        reference: string | null;
        note: string | null;
        currentHolder: string | null;
        createdAt: string;
    };
    events: ChequeEvent[];
    transfers: ChequeTransfer[];
    allocations: SettlementAllocation[];
    reversals: SettlementReversal[];
    bankReconciliations: BankReconciliation[];
};

const statusLabels: Record<string, string> = {
    registered: 'ثبت‌شده',
    deposited: 'واگذار به بانک',
    issued: 'صادرشده',
    cleared: 'تسویه‌شده',
    returned: 'برگشتی',
    voided: 'باطل‌شده',
};

const eventLabels: Record<string, string> = {
    registered: 'ثبت چک',
    deposited: 'واگذاری به بانک',
    issued: 'صدور چک',
    returned: 'ثبت برگشت',
    voided: 'ابطال چک',
    settled: 'تسویه حسابداری',
    settlement_reversed: 'برگشت حسابداری تسویه',
    endorsed: 'ظهرنویسی',
    custody_transferred: 'انتقال امانی',
};

function printableDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return /^\\d{4}-\\d{2}-\\d{2}$/.test(value)
        ? formatPersianDate(value)
        : formatPersianDateTime(value);
}

export default function ChequePrintPage() {
    const props = usePage().props as unknown as PrintProps;
    const cheque = props.cheque;
    const layout = props.printLayout;
    const paperWidth =
        layout.paperSize === 'A5'
            ? 'max-w-[148mm]'
            : layout.paperSize === 'LETTER'
              ? 'max-w-[8.5in]'
              : 'max-w-[210mm]';
    const pageSize =
        layout.paperSize === 'LETTER'
            ? 'letter'
            : layout.paperSize.toLowerCase();

    return (
        <>
            <Head
                title={
                    (layout.headerText || 'نسخه چاپی چک') + ' ' + cheque.number
                }
            />
            <style>{`@media print { @page { size: ${pageSize}; margin: 12mm; } }`}</style>
            <main
                dir="rtl"
                className={
                    'lenya-print-preview lenya-cheque-print-preview mx-auto ' +
                    paperWidth +
                    ' space-y-6 p-4 text-sm text-foreground md:p-8 print:max-w-none print:p-0'
                }
            >
                <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
                    <Link
                        href={'/workspaces/' + props.workspace.id + '/cheques'}
                        className="text-sm text-muted-foreground hover:underline"
                    >
                        بازگشت به دفتر چک‌ها
                    </Link>
                    <Button type="button" onClick={() => window.print()}>
                        چاپ برگه
                    </Button>
                </div>

                <article className="space-y-6 rounded-xl border p-6 print:rounded-none print:border-0 print:p-0">
                    <header className="flex flex-wrap items-start justify-between gap-4 border-b pb-5">
                        <div className="space-y-1">
                            <p className="text-xs font-semibold tracking-wide text-muted-foreground">
                                {layout.templateName ||
                                    'LENYA · FINANCIAL RECORD'}
                            </p>
                            <h1 className="text-2xl font-bold">
                                {layout.headerText || 'برگه اطلاعات چک'}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                {props.workspace.name}
                            </p>
                        </div>
                        <div className="min-w-40 space-y-1 text-left">
                            <p className="text-xs text-muted-foreground">
                                شماره ثبت داخلی
                            </p>
                            <p className="font-mono text-lg font-semibold">
                                #{cheque.id}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                تاریخ تهیه: {formatPersianDateTime(new Date())}
                            </p>
                        </div>
                    </header>

                    <section className="grid gap-3 sm:grid-cols-2">
                        <div className="rounded-lg border p-4">
                            <p className="text-xs text-muted-foreground">
                                نوع چک
                            </p>
                            <p className="mt-1 font-semibold">
                                {cheque.direction === 'incoming'
                                    ? 'چک دریافتی'
                                    : 'چک صادره'}
                            </p>
                        </div>
                        <div className="rounded-lg border p-4">
                            <p className="text-xs text-muted-foreground">
                                وضعیت فعلی
                            </p>
                            <p className="mt-1 font-semibold">
                                {statusLabels[cheque.status] ?? cheque.status}
                            </p>
                        </div>
                        <div className="rounded-lg border p-4 sm:col-span-2">
                            <p className="text-xs text-muted-foreground">
                                مبلغ چک
                            </p>
                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                {cheque.amount} {cheque.currency}
                            </p>
                            {cheque.exchangeRate ? (
                                <p className="mt-1 text-xs text-muted-foreground">
                                    نرخ تبدیل ثبت‌شده: {cheque.exchangeRate}
                                </p>
                            ) : null}
                        </div>
                    </section>

                    <section className="space-y-3">
                        <h2 className="font-semibold">مشخصات سند</h2>
                        <dl className="grid gap-x-6 gap-y-3 rounded-lg border p-4 sm:grid-cols-2">
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    شماره چک
                                </dt>
                                <dd className="mt-1 font-mono">
                                    {cheque.number}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    بانک
                                </dt>
                                <dd className="mt-1">{cheque.bankName}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    طرف حساب
                                </dt>
                                <dd className="mt-1">{cheque.partyName}</dd>
                            </div>
                            {layout.showBankAccount ? (
                                <div>
                                    <dt className="text-xs text-muted-foreground">
                                        حساب مالی مرتبط
                                    </dt>
                                    <dd className="mt-1">
                                        {cheque.accountName ?? '—'}
                                    </dd>
                                </div>
                            ) : null}
                            {layout.showBranch ? (
                                <div>
                                    <dt className="text-xs text-muted-foreground">
                                        شعبه
                                    </dt>
                                    <dd className="mt-1">
                                        {cheque.branchName ?? 'کل فضای کاری'}
                                    </dd>
                                </div>
                            ) : null}
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    دارنده فعلی
                                </dt>
                                <dd className="mt-1">
                                    {cheque.currentHolder ?? '—'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    تاریخ صدور
                                </dt>
                                <dd className="mt-1 tabular-nums">
                                    {cheque.issueDate
                                        ? formatPersianDate(cheque.issueDate)
                                        : '—'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    تاریخ سررسید
                                </dt>
                                <dd className="mt-1 tabular-nums">
                                    {formatPersianDate(cheque.dueDate)}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    سند پرداختنی
                                </dt>
                                <dd className="mt-1 tabular-nums">
                                    {cheque.payableId ?? '—'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    سند دریافتنی
                                </dt>
                                <dd className="mt-1 tabular-nums">
                                    {cheque.receivableId ?? '—'}
                                </dd>
                            </div>
                            {layout.showReference ? (
                                <div>
                                    <dt className="text-xs text-muted-foreground">
                                        مرجع
                                    </dt>
                                    <dd className="mt-1">
                                        {cheque.reference ?? '—'}
                                    </dd>
                                </div>
                            ) : null}
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    تاریخ ثبت در لنیا
                                </dt>
                                <dd className="mt-1 tabular-nums">
                                    {printableDate(cheque.createdAt)}
                                </dd>
                            </div>
                        </dl>
                        {cheque.book ? (
                            <p className="rounded-lg border p-3 text-xs text-muted-foreground">
                                دسته‌چک: {cheque.book.bankName} · سری{' '}
                                {cheque.book.series ?? '—'} · بازه شماره{' '}
                                {cheque.book.firstNumber} تا{' '}
                                {cheque.book.lastNumber}
                            </p>
                        ) : null}
                        {layout.showNotes && cheque.note ? (
                            <div className="rounded-lg border p-3">
                                <p className="text-xs text-muted-foreground">
                                    توضیحات
                                </p>
                                <p className="mt-1 whitespace-pre-wrap">
                                    {cheque.note}
                                </p>
                            </div>
                        ) : null}
                    </section>

                    {layout.showSettlementAllocations &&
                    props.allocations.length > 0 ? (
                        <section className="space-y-3">
                            <h2 className="font-semibold">
                                تخصیص‌های تسویه و اسناد دفترکل
                            </h2>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[36rem] text-xs">
                                    <thead>
                                        <tr className="border-b text-right">
                                            <th className="p-2">نسخه تسویه</th>
                                            <th className="p-2">نوع سند</th>
                                            <th className="p-2">شماره سند</th>
                                            <th className="p-2">مبلغ</th>
                                            <th className="p-2">
                                                شناسه پرداخت
                                            </th>
                                            <th className="p-2">سند دفترکل</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {props.allocations.map(
                                            (allocation, index) => (
                                                <tr
                                                    key={
                                                        allocation.paymentId +
                                                        ':' +
                                                        index
                                                    }
                                                    className="border-b last:border-0"
                                                >
                                                    <td className="p-2 tabular-nums">
                                                        {
                                                            allocation.settlementSequence
                                                        }
                                                    </td>
                                                    <td className="p-2">
                                                        {allocation.documentType ===
                                                        'payable'
                                                            ? 'پرداختنی'
                                                            : 'دریافتنی'}
                                                    </td>
                                                    <td className="p-2">
                                                        {allocation.documentNumber ??
                                                            '—'}
                                                    </td>
                                                    <td className="p-2 tabular-nums">
                                                        {allocation.amount}{' '}
                                                        {allocation.currency}
                                                    </td>
                                                    <td className="p-2 tabular-nums">
                                                        #{allocation.paymentId}
                                                    </td>
                                                    <td className="p-2 tabular-nums">
                                                        #
                                                        {
                                                            allocation.journalEntryId
                                                        }
                                                    </td>
                                                </tr>
                                            ),
                                        )}
                                    </tbody>
                                </table>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                هر تخصیص دارای ثبت پرداخت و سند دفترکل مستقل
                                است. برگشت تسویه، هر تخصیص را به‌صورت جداگانه و
                                با سند معکوس برمی‌گرداند.
                            </p>
                        </section>
                    ) : null}
                    {layout.showBankReconciliation &&
                    props.bankReconciliations.length > 0 ? (
                        <section className="space-y-3">
                            <h2 className="font-semibold">
                                تطبیق با گردش بانکی
                            </h2>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[42rem] text-xs">
                                    <thead>
                                        <tr className="border-b text-right">
                                            <th className="p-2">نسخه تسویه</th>
                                            <th className="p-2">
                                                شناسه تراکنش بانکی
                                            </th>
                                            <th className="p-2">تاریخ بانک</th>
                                            <th className="p-2">مرجع بانک</th>
                                            <th className="p-2">مبلغ بانک</th>
                                            <th className="p-2">تخصیص‌ها</th>
                                            <th className="p-2">تطبیق توسط</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {props.bankReconciliations.map(
                                            (match) => (
                                                <tr
                                                    key={match.id}
                                                    className="border-b last:border-0"
                                                >
                                                    <td className="p-2 tabular-nums">
                                                        {
                                                            match.settlementSequence
                                                        }
                                                    </td>
                                                    <td className="p-2 tabular-nums">
                                                        #
                                                        {
                                                            match.bankTransactionId
                                                        }
                                                    </td>
                                                    <td className="p-2 tabular-nums">
                                                        {printableDate(
                                                            match.bankDate,
                                                        )}
                                                    </td>
                                                    <td className="p-2">
                                                        {match.bankReference ??
                                                            match.bankDescription ??
                                                            '—'}
                                                    </td>
                                                    <td className="p-2 tabular-nums">
                                                        {match.bankAmount}{' '}
                                                        {match.bankCurrency}
                                                    </td>
                                                    <td className="p-2 tabular-nums">
                                                        {match.allocationCount}
                                                    </td>
                                                    <td className="p-2">
                                                        {match.reconciledBy ??
                                                            '—'}
                                                    </td>
                                                </tr>
                                            ),
                                        )}
                                    </tbody>
                                </table>
                            </div>
                            <p className="text-xs leading-6 text-muted-foreground">
                                رکورد تطبیق، تراکنش بانکی را به تمام تخصیص‌های
                                همان نسخه تسویه متصل می‌کند. مبلغ چک و مبلغ گردش
                                بانکی در Snapshot جداگانه نگهداری شده‌اند.
                            </p>
                        </section>
                    ) : null}

                    {layout.showReversals && props.reversals.length > 0 ? (
                        <section className="space-y-3">
                            <h2 className="font-semibold">
                                اسناد معکوس و برگشت‌های حسابداری
                            </h2>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[42rem] text-xs">
                                    <thead>
                                        <tr className="border-b text-right">
                                            <th className="p-2">نسخه تسویه</th>
                                            <th className="p-2">
                                                شناسه پرداخت
                                            </th>
                                            <th className="p-2">دفترکل اصلی</th>
                                            <th className="p-2">
                                                دفترکل معکوس
                                            </th>
                                            <th className="p-2">زمان برگشت</th>
                                            <th className="p-2">ثبت‌کننده</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {props.reversals.map((reversal) => (
                                            <tr
                                                key={reversal.id}
                                                className="border-b align-top last:border-0"
                                            >
                                                <td className="p-2 tabular-nums">
                                                    {
                                                        reversal.settlementSequence
                                                    }
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    #{reversal.paymentId}
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    #
                                                    {
                                                        reversal.originalJournalEntryId
                                                    }
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    #
                                                    {
                                                        reversal.reversalJournalEntryId
                                                    }
                                                </td>
                                                <td className="p-2 tabular-nums">
                                                    {printableDate(
                                                        reversal.createdAt,
                                                    )}
                                                </td>
                                                <td className="p-2">
                                                    {reversal.createdBy ?? '—'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            {props.reversals.map((reversal) => (
                                <div
                                    key={'reason-' + reversal.id}
                                    className="rounded-lg border p-3"
                                >
                                    <p className="text-xs font-semibold">
                                        دلیل برگشت · پرداخت #
                                        {reversal.paymentId}
                                    </p>
                                    <p className="mt-1 text-xs leading-6 whitespace-pre-wrap">
                                        {reversal.reason}
                                    </p>
                                </div>
                            ))}
                        </section>
                    ) : null}
                    {layout.showStatusHistory ? (
                        <section className="space-y-3">
                            <h2 className="font-semibold">گردش وضعیت</h2>
                            {props.events.length === 0 ? (
                                <p className="text-xs text-muted-foreground">
                                    رویدادی ثبت نشده است.
                                </p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[32rem] text-xs">
                                        <thead>
                                            <tr className="border-b text-right">
                                                <th className="p-2">رویداد</th>
                                                <th className="p-2">
                                                    وضعیت قبل
                                                </th>
                                                <th className="p-2">
                                                    وضعیت بعد
                                                </th>
                                                <th className="p-2">زمان</th>
                                                <th className="p-2">
                                                    ثبت‌کننده
                                                </th>
                                                <th className="p-2">توضیح</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {props.events.map(
                                                (event, index) => (
                                                    <tr
                                                        key={index}
                                                        className="border-b last:border-0"
                                                    >
                                                        <td className="p-2">
                                                            {eventLabels[
                                                                event.event
                                                            ] ?? event.event}
                                                        </td>
                                                        <td className="p-2">
                                                            {event.fromStatus
                                                                ? (statusLabels[
                                                                      event
                                                                          .fromStatus
                                                                  ] ??
                                                                  event.fromStatus)
                                                                : '—'}
                                                        </td>
                                                        <td className="p-2">
                                                            {statusLabels[
                                                                event.toStatus
                                                            ] ?? event.toStatus}
                                                        </td>
                                                        <td className="p-2 tabular-nums">
                                                            {printableDate(
                                                                event.occurredAt,
                                                            )}
                                                        </td>
                                                        <td className="p-2">
                                                            {event.actorName ??
                                                                '—'}
                                                        </td>
                                                        <td className="p-2">
                                                            {event.note ?? '—'}
                                                        </td>
                                                    </tr>
                                                ),
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </section>
                    ) : null}

                    {layout.showHolderHistory ? (
                        <section className="space-y-3">
                            <h2 className="font-semibold">
                                ظهرنویسی و انتقال دارنده
                            </h2>
                            {props.transfers.length === 0 ? (
                                <p className="text-xs text-muted-foreground">
                                    انتقالی ثبت نشده است.
                                </p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[28rem] text-xs">
                                        <thead>
                                            <tr className="border-b text-right">
                                                <th className="p-2">نوع</th>
                                                <th className="p-2">از</th>
                                                <th className="p-2">به</th>
                                                <th className="p-2">زمان</th>
                                                <th className="p-2">
                                                    ثبت‌کننده
                                                </th>
                                                <th className="p-2">توضیح</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {props.transfers.map(
                                                (transfer, index) => (
                                                    <tr
                                                        key={index}
                                                        className="border-b last:border-0"
                                                    >
                                                        <td className="p-2">
                                                            {transfer.type ===
                                                            'endorsement'
                                                                ? 'ظهرنویسی'
                                                                : 'امانی'}
                                                        </td>
                                                        <td className="p-2">
                                                            {transfer.from}
                                                        </td>
                                                        <td className="p-2">
                                                            {transfer.to}
                                                        </td>
                                                        <td className="p-2 tabular-nums">
                                                            {printableDate(
                                                                transfer.transferredAt,
                                                            )}
                                                        </td>
                                                        <td className="p-2">
                                                            {transfer.actorName ??
                                                                '—'}
                                                        </td>
                                                        <td className="p-2">
                                                            {transfer.note ??
                                                                '—'}
                                                        </td>
                                                    </tr>
                                                ),
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </section>
                    ) : null}

                    <footer className="border-t pt-4 text-center text-xs text-muted-foreground">
                        {layout.footerText ? (
                            <p className="mb-2 whitespace-pre-wrap">
                                {layout.footerText}
                            </p>
                        ) : null}
                        این برگه صرفاً نسخه چاپی اطلاعات ثبت‌شده در لنیاست و
                        به‌تنهایی جایگزین اصل چک یا تأییدیه بانک نیست.
                    </footer>
                </article>
            </main>
        </>
    );
}
