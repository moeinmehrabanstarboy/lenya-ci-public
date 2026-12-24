import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, CreditCard, RefreshCw } from 'lucide-react';
import { useRef, useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { MoneyInput } from '@/components/ui/money-input';
import {
    formatPersianDate,
    formatPersianDateTime,
} from '@/lib/persian-calendar';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

type AgingBuckets = {
    notDue: string;
    days1To30: string;
    days31To60: string;
    days61To90: string;
    over90: string;
    outstanding: string;
};
type AgingSummary = {
    asOf: string;
    baseCurrency: string;
    totalsBase: AgingBuckets;
    missingBaseCount: number;
    byCurrency: Array<{
        currency: string;
        local: AgingBuckets;
        base: AgingBuckets;
        missingBaseCount: number;
    }>;
};
type Account = {
    id: number;
    name: string;
    currency: string;
    branch_id: number | null;
};
type Payment = {
    id: number;
    chequeLinked: boolean;
    amount: string;
    currency: string;
    paidAt: string;
    note: string | null;
    journalEntryId: number;
    reversedAt: string | null;
    reversalJournalEntryId: number | null;
    reversedBy: number | null;
    reversalReason: string | null;
};
type SupplierCreditNote = {
    id: number;
    number: string;
    purchaseReturnId: number;
    amount: string;
    baseAmount: string;
    inventoryCost: string;
    purchasePriceVariance: string;
    currency: string;
    exchangeRate: string;
    payableBalanceBefore: string;
    payableBalanceAfter: string;
    reason: string;
    createdAt: string;
    journalEntryId: number;
    reversalJournalEntryId: number | null;
    reversalReason: string | null;
    reversedAt: string | null;
};
type Payable = {
    id: number;
    number: string;
    sourceType: 'supplier' | 'payroll';
    supplier: string;
    payrollEmployeeCode: string | null;
    payrollPeriodCode: string | null;
    purchaseOrderId: number | null;
    receiptId: number | null;
    issueDate: string;
    dueDate: string;
    currency: string;
    exchangeRate: string | null;
    total: string;
    baseTotal: string;
    paid: string;
    remaining: string;
    status: string;
    journalEntryId: number | null;
    creditNotes: SupplierCreditNote[];
    payments: Payment[];
};
type PaymentAttemptMap = Record<number, Record<string, string>>;

type Props = {
    workspace: { id: number; name: string };
    canManage: boolean;
    policy: {
        currency: string;
        timezone: string;
        currencyPrecision: number;
        roundingMode: string;
    };
    payables: Payable[];
    agingSummary: AgingSummary;
    accounts: Account[];
    errors?: Record<string, string>;
    flash?: { success?: string };
};

const requestKey = () =>
    globalThis.crypto?.randomUUID?.() ??
    'payment-' + Date.now() + '-' + Math.random().toString(36).slice(2);
const money = (amount: string, currency: string) => amount + ' ' + currency;
const statusLabel: Record<string, string> = {
    draft: 'پیش‌نویس',
    open: 'بدهی باز',
    partially_paid: 'پرداخت جزئی',
    paid: 'تسویه‌شده',
    cancelled: 'بدون مانده قابل پرداخت',
};

export default function FinancialPayablesPage() {
    const props = usePage().props as unknown as Props;
    const [rates, setRates] = useState<Record<number, string>>({});
    const [amounts, setAmounts] = useState<Record<number, string>>({});
    const [accounts, setAccounts] = useState<Record<number, string>>({});
    const [paymentRates, setPaymentRates] = useState<Record<number, string>>(
        {},
    );
    const [notes, setNotes] = useState<Record<number, string>>({});
    const [busy, setBusy] = useState<number | null>(null);
    const paymentAttempts = useRef<PaymentAttemptMap>({});
    const reversalAttempts = useRef<Record<number, { reason: string; idempotencyKey: string }>>({});
    const [reversalReasons, setReversalReasons] = useState<Record<number, string>>({});
    const supplierCreditNoteReversalAttempts = useRef<Record<number, { reason: string; idempotencyKey: string }>>({});
    const [supplierCreditNoteReversalReasons, setSupplierCreditNoteReversalReasons] = useState<Record<number, string>>({});
    const [notice, setNotice] = useState(props.flash?.success ?? '');
    const errors = Object.values(props.errors ?? {}).filter(Boolean);

    function postDocument(item: Payable) {
        setBusy(item.id);
        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/financial-payables/' +
                item.id +
                '/post',
            {
                exchange_rate:
                    rates[item.id] ??
                    (item.currency === props.policy.currency ? '1' : ''),
            },
            {
                preserveScroll: true,
                onSuccess: () =>
                    setNotice('سند ' + item.number + ' در دفترکل ثبت شد.'),
                onError: () =>
                    setNotice(
                        'ثبت سند انجام نشد؛ نرخ ارز و مجوز مالی را بررسی کنید.',
                    ),
                onFinish: () => setBusy(null),
            },
        );
    }

    async function paymentPayloadFingerprint(
        payload: string,
    ): Promise<string | null> {
        try {
            if (!globalThis.crypto?.subtle) {
                return null;
            }

            const bytes = new TextEncoder().encode(payload);
            const digest = await globalThis.crypto.subtle.digest(
                'SHA-256',
                bytes,
            );
            return Array.from(new Uint8Array(digest), (byte) =>
                byte.toString(16).padStart(2, '0'),
            ).join('');
        } catch {
            return null;
        }
    }

    async function pay(item: Payable) {
        const accountId = accounts[item.id] ?? '';
        const amount = amounts[item.id] ?? item.remaining;
        const exchangeRate = paymentRates[item.id] ?? '';
        const note = notes[item.id] ?? '';
        if (!accountId || !amount || busy !== null) {
            setNotice('مبلغ و حساب پرداخت را انتخاب کنید.');
            return;
        }

        setBusy(item.id);

        const payloadSignature = JSON.stringify({
            amount,
            financialAccountId: Number(accountId),
            exchangeRate,
            note,
        });
        const signatureHash = await paymentPayloadFingerprint(payloadSignature);
        const attempts = paymentAttempts.current[item.id] ?? {};
        const sessionKey =
            'lenya:financial-payable-payment:' +
            props.workspace.id +
            ':' +
            item.id;

        let storedAttempt: {
            signatureHash: string;
            idempotencyKey: string;
        } | null = null;
        if (signatureHash !== null && typeof window !== 'undefined') {
            try {
                const rawAttempt = window.sessionStorage.getItem(sessionKey);
                if (rawAttempt) {
                    const parsed: unknown = JSON.parse(rawAttempt);
                    if (
                        typeof parsed === 'object' &&
                        parsed !== null &&
                        'signatureHash' in parsed &&
                        'idempotencyKey' in parsed &&
                        typeof parsed.signatureHash === 'string' &&
                        typeof parsed.idempotencyKey === 'string'
                    ) {
                        storedAttempt = {
                            signatureHash: parsed.signatureHash,
                            idempotencyKey: parsed.idempotencyKey,
                        };
                    }
                }
            } catch {
                storedAttempt = null;
            }
        }

        const idempotencyKey =
            signatureHash !== null &&
            storedAttempt?.signatureHash === signatureHash
                ? storedAttempt.idempotencyKey
                : (attempts[payloadSignature] ?? requestKey());

        paymentAttempts.current[item.id] = {
            ...attempts,
            [payloadSignature]: idempotencyKey,
        };

        if (signatureHash !== null && typeof window !== 'undefined') {
            try {
                window.sessionStorage.setItem(
                    sessionKey,
                    JSON.stringify({ signatureHash, idempotencyKey }),
                );
            } catch {
                // In-memory retry protection remains available when storage is blocked.
            }
        }

        router.post(
            '/workspaces/' +
                props.workspace.id +
                '/financial-payables/' +
                item.id +
                '/payments',
            {
                amount,
                financial_account_id: Number(accountId),
                exchange_rate: exchangeRate,
                note,
                idempotency_key: idempotencyKey,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    delete paymentAttempts.current[item.id];
                    if (typeof window !== 'undefined') {
                        try {
                            window.sessionStorage.removeItem(sessionKey);
                        } catch {
                            // The server accepted the payment; storage cleanup is best-effort.
                        }
                    }
                    setNotice('پرداخت بدهی ' + item.number + ' ثبت شد.');
                },
                onError: () =>
                    setNotice(
                        'پرداخت ثبت نشد؛ مانده، ارز حساب و نرخ تبدیل را بررسی کنید.',
                    ),
                onFinish: () => setBusy(null),
            },
        );
    }

    function reverseSupplierCreditNote(item: Payable, creditNote: SupplierCreditNote) {
        const reason = (supplierCreditNoteReversalReasons[creditNote.id] ?? '').trim();
        if (reason.length < 5 || reason.length > 500) {
            setNotice('برای برگشت اعتبار تأمین‌کننده، دلیل معتبر بین ۵ تا ۵۰۰ نویسه وارد کنید.');
            return;
        }
        if (busy !== null) return;

        const previous = supplierCreditNoteReversalAttempts.current[creditNote.id];
        const idempotencyKey = previous?.reason === reason
            ? previous.idempotencyKey
            : requestKey();
        supplierCreditNoteReversalAttempts.current[creditNote.id] = { reason, idempotencyKey };
        setBusy(item.id);

        router.post(
            '/workspaces/' + props.workspace.id +
                '/financial-payables/' + item.id +
                '/credit-notes/' + creditNote.id + '/reverse',
            { reason, idempotency_key: idempotencyKey },
            {
                preserveScroll: true,
                onSuccess: () => {
                    delete supplierCreditNoteReversalAttempts.current[creditNote.id];
                    setSupplierCreditNoteReversalReasons((current) => ({ ...current, [creditNote.id]: '' }));
                    setNotice('اعتبار تأمین‌کننده برگشت داده شد و مانده پرداختنی بازیابی شد.');
                },
                onError: () => setNotice('برگشت اعتبار انجام نشد؛ وضعیت سند، دوره حسابداری و مجوز مالی را بررسی کنید.'),
                onFinish: () => setBusy(null),
            },
        );
    }

    function reversePayment(item: Payable, payment: Payment) {
        const reason = (reversalReasons[payment.id] ?? '').trim();
        if (reason.length < 5 || reason.length > 500) {
            setNotice('برای برگشت پرداخت، دلیل معتبر بین ۵ تا ۵۰۰ نویسه وارد کنید.');
            return;
        }
        if (busy !== null) return;

        const previous = reversalAttempts.current[payment.id];
        const idempotencyKey =
            previous?.reason === reason ? previous.idempotencyKey : requestKey();
        reversalAttempts.current[payment.id] = { reason, idempotencyKey };
        setBusy(item.id);

        router.post(
            '/workspaces/' + props.workspace.id +
                '/financial-payables/' + item.id +
                '/payments/' + payment.id + '/reverse',
            { reason, idempotency_key: idempotencyKey },
            {
                preserveScroll: true,
                onSuccess: () => {
                    delete reversalAttempts.current[payment.id];
                    setReversalReasons((current) => ({ ...current, [payment.id]: '' }));
                    setNotice('برگشت پرداخت ' + item.number + ' در دفترکل ثبت شد.');
                },
                onError: () => setNotice('برگشت پرداخت انجام نشد؛ وضعیت سند و مجوز مالی را بررسی کنید.'),
                onFinish: () => setBusy(null),
            },
        );
    }

    return (
        <>
            <Head title={'حساب‌های پرداختنی | ' + props.workspace.name} />
            <div
                dir="rtl"
                className="financial-command-page financial-command-page--payables mx-auto max-w-7xl space-y-6 p-4 md:p-8"
            >
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-2">
                        <Link
                            href={
                                '/workspaces/' + props.workspace.id + '/ledger'
                            }
                            className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                        >
                            <ArrowRight className="size-4" /> بازگشت به دفترکل
                        </Link>
                        <h1 className="text-2xl font-bold">حساب‌های پرداختنی</h1>
                        <p className="text-sm text-muted-foreground">
                            بدهی تأمین‌کنندگان و حقوق پرسنل؛ پرداخت‌ها از مسیر
                            دفترکل، حساب بانکی و چک ثبت می‌شوند.
                        </p>
                        <nav className="flex flex-wrap gap-2 text-sm">
                            <Link
                                className="underline underline-offset-4"
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/financial-receivables'
                                }
                            >
                                دریافتنی‌ها
                            </Link>
                            <Link
                                className="underline underline-offset-4"
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/bank-reconciliation'
                                }
                            >
                                تطبیق بانکی
                            </Link>
                            <Link
                                className="underline underline-offset-4"
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/financial-analytics'
                                }
                            >
                                گزارش‌های تحلیلی
                            </Link>
                            <Link
                                className="underline underline-offset-4"
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/financial-balances'
                                }
                            >
                                دارایی و بدهی
                            </Link>
                        </nav>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => router.reload()}
                    >
                        <RefreshCw className="size-4" /> تازه‌سازی
                    </Button>
                </header>

                {!props.canManage ? (
                    <p className="finance-permission-notice" role="status">
                        مشاهده بدهی‌ها فعال است؛ برای ثبت سند پرداخت یا پرداخت
                        بدهی، مجوز مدیریت مالی و دسترسی نوشتن این فضای کاری لازم
                        است.
                    </p>
                ) : props.accounts.length === 0 ? (
                    <div className="finance-prerequisite-notice" role="status">
                        <div>
                            <p className="font-semibold">
                                حساب فعالی برای ثبت پرداخت وجود ندارد.
                            </p>
                            <p className="mt-1 text-sm">
                                ابتدا یک حساب بانکی یا صندوق فعال ایجاد کنید.
                            </p>
                        </div>
                        <Link
                            className="finance-prerequisite-link"
                            href={
                                '/workspaces/' +
                                props.workspace.id +
                                '/financial-accounts'
                            }
                        >
                            مدیریت حساب‌های مالی
                        </Link>
                    </div>
                ) : null}

                {notice && (
                    <p
                        role="status"
                        aria-live="polite"
                        className="rounded-lg border bg-muted/40 p-3 text-sm"
                    >
                        {notice}
                    </p>
                )}
                {errors.length > 0 && (
                    <div
                        role="alert"
                        className="rounded-lg border border-destructive/40 p-3 text-sm text-destructive"
                    >
                        {errors.map((error, index) => (
                            <p key={index}>{error}</p>
                        ))}
                    </div>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>گزارش سنی بدهی‌ها</CardTitle>
                        <CardDescription>
                            مانده‌های باز به تاریخ {formatPersianDate(props.agingSummary.asOf)}؛ ارزش مبنای هر مانده با نرخ تاریخی همان سند محاسبه می‌شود و اختلاف نرخ پرداخت از اصل بدهی جداست.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                            {[
                                { label: 'سررسیدنشده', value: props.agingSummary.totalsBase.notDue },
                                { label: '۱ تا ۳۰ روز', value: props.agingSummary.totalsBase.days1To30 },
                                { label: '۳۱ تا ۶۰ روز', value: props.agingSummary.totalsBase.days31To60 },
                                { label: '۶۱ تا ۹۰ روز', value: props.agingSummary.totalsBase.days61To90 },
                                { label: 'بیش از ۹۰ روز', value: props.agingSummary.totalsBase.over90 },
                            ].map((item) => (
                                <div key={item.label} className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-xs text-muted-foreground">{item.label}</p>
                                    <p className="mt-1 font-semibold tabular-nums">
                                        {money(item.value, props.agingSummary.baseCurrency)}
                                    </p>
                                </div>
                            ))}
                        </div>
                        {props.agingSummary.byCurrency.length > 0 && (
                            <div className="overflow-x-auto">
                                <table className="min-w-full text-right text-sm">
                                    <thead>
                                        <tr className="border-b text-muted-foreground">
                                            <th className="p-2">ارز سند</th>
                                            <th className="p-2">سررسیدنشده</th>
                                            <th className="p-2">۱–۳۰ روز</th>
                                            <th className="p-2">۳۱–۶۰ روز</th>
                                            <th className="p-2">۶۱–۹۰ روز</th>
                                            <th className="p-2">بیش از ۹۰ روز</th>
                                            <th className="p-2">مانده</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {props.agingSummary.byCurrency.map((row) => (
                                            <tr key={row.currency} className="border-b last:border-0">
                                                <td className="p-2 font-semibold">{row.currency}</td>
                                                <td className="p-2 tabular-nums">{money(row.local.notDue, row.currency)}</td>
                                                <td className="p-2 tabular-nums">{money(row.local.days1To30, row.currency)}</td>
                                                <td className="p-2 tabular-nums">{money(row.local.days31To60, row.currency)}</td>
                                                <td className="p-2 tabular-nums">{money(row.local.days61To90, row.currency)}</td>
                                                <td className="p-2 tabular-nums">{money(row.local.over90, row.currency)}</td>
                                                <td className="p-2 font-semibold tabular-nums">{money(row.local.outstanding, row.currency)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        {props.agingSummary.missingBaseCount > 0 && (
                            <p role="status" className="rounded-lg border border-amber-500/40 p-3 text-xs text-muted-foreground">
                                تبدیل مبنا برای {props.agingSummary.missingBaseCount} سند ارزی ثبت نشده است؛ این اسناد در جمع ارز مبنا صفر لحاظ شده‌اند و باید نرخ تاریخی آن‌ها تعیین شود.
                            </p>
                        )}
                    </CardContent>
                </Card>
                {props.payables.length === 0 ? (
                    <Card>
                        <CardContent className="p-8 text-center">
                            <p className="font-semibold">
                                سند پرداختنی برای این فضای کاری ثبت نشده است.
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                بدهی‌ها پس از ثبت رسید خرید یا اجرای فرایند حقوق
                                ایجاد می‌شوند.
                            </p>
                            <Link
                                className="mt-4 inline-flex h-10 items-center rounded-lg border px-4 text-sm font-semibold hover:bg-muted"
                                href={
                                    '/workspaces/' +
                                    props.workspace.id +
                                    '/operations/purchasing'
                                }
                            >
                                رفتن به بخش خرید
                            </Link>
                        </CardContent>
                    </Card>
                ) : (
                    props.payables.map((item) => {
                        const selectableAccounts = props.accounts.filter(
                            (account) =>
                                account.currency === item.currency ||
                                account.currency === props.policy.currency,
                        );
                        return (
                            <Card key={item.id}>
                                <CardHeader>
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <CardTitle className="flex flex-wrap items-center gap-2">
                                                {item.number}
                                                <Badge variant="outline">
                                                    {statusLabel[item.status] ??
                                                        item.status}
                                                </Badge>
                                            </CardTitle>
                                            <CardDescription className="mt-1">
                                                {item.sourceType === 'payroll'
                                                    ? 'حقوق و دستمزد · دوره ' +
                                                      (item.payrollPeriodCode ??
                                                          '—') +
                                                      ' · کد پرسنلی ' +
                                                      (item.payrollEmployeeCode ??
                                                          '—')
                                                    : item.supplier +
                                                      ' · سفارش #' +
                                                      (item.purchaseOrderId ??
                                                          '—') +
                                                      ' · رسید #' +
                                                      (item.receiptId ?? '—')}
                                            </CardDescription>
                                        </div>
                                        {item.journalEntryId && (
                                            <span className="text-xs text-muted-foreground">
                                                سند دفترکل #
                                                {item.journalEntryId}
                                            </span>
                                        )}
                                    </div>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                مبلغ سند
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {money(
                                                    item.total,
                                                    item.currency,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                پرداخت‌شده
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {money(
                                                    item.paid,
                                                    item.currency,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                مانده
                                            </p>
                                            <p className="mt-1 font-semibold tabular-nums">
                                                {money(
                                                    item.remaining,
                                                    item.currency,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-lg bg-muted/40 p-3">
                                            <p className="text-xs text-muted-foreground">
                                                سررسید
                                            </p>
                                            <p className="mt-1 font-semibold">
                                                {formatPersianDate(
                                                    item.dueDate,
                                                )}
                                            </p>
                                        </div>
                                    </div>

                                    {props.canManage &&
                                        item.status === 'draft' && (
                                            <div className="grid gap-3 rounded-xl border p-4 sm:grid-cols-[1fr_auto] sm:items-end">
                                                <label className="grid gap-1 text-sm">
                                                    <span>
                                                        نرخ تبدیل به{' '}
                                                        {props.policy.currency}{' '}
                                                        {item.currency ===
                                                        props.policy.currency
                                                            ? '(ارز مبنا)'
                                                            : '(هر واحد ارز سند)'}
                                                    </span>
                                                    <input
                                                        required={
                                                            item.currency !==
                                                            props.policy
                                                                .currency
                                                        }
                                                        disabled={
                                                            item.currency ===
                                                            props.policy
                                                                .currency
                                                        }
                                                        inputMode="decimal"
                                                        value={
                                                            rates[item.id] ??
                                                            (item.currency ===
                                                            props.policy
                                                                .currency
                                                                ? '1'
                                                                : '')
                                                        }
                                                        onChange={(event) =>
                                                            setRates(
                                                                (current) => ({
                                                                    ...current,
                                                                    [item.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        placeholder="مثلاً 1.0000"
                                                        className="h-10 rounded-md border bg-background px-3"
                                                    />
                                                </label>
                                                <Button
                                                    type="button"
                                                    disabled={busy !== null}
                                                    onClick={() =>
                                                        postDocument(item)
                                                    }
                                                >
                                                    <CheckCircle2 className="size-4" />{' '}
                                                    ثبت سند بدهی
                                                </Button>
                                            </div>
                                        )}

                                    {item.creditNotes.length > 0 && (
                                        <section className="space-y-2">
                                            <h3 className="text-sm font-semibold">
                                                سوابق اعتبار تأمین‌کننده
                                            </h3>
                                            {item.creditNotes.map((creditNote) => (
                                                <div
                                                    key={creditNote.id}
                                                    className="space-y-2 rounded-lg border p-3 text-sm"
                                                >
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <span className="text-muted-foreground">
                                                            {formatPersianDateTime(
                                                                creditNote.createdAt,
                                                                props.policy.timezone,
                                                            )}
                                                            {' · '}مرجوعی خرید #{creditNote.purchaseReturnId}
                                                            {' · '}{creditNote.number}
                                                        </span>
                                                        <span className="flex flex-wrap items-center gap-2 font-medium tabular-nums">
                                                            <Badge variant="outline">
                                                                {creditNote.reversedAt !== null ? 'اعتبار برگشت‌شده' : 'اعتبار ثبت‌شده'}
                                                            </Badge>
                                                            {money(creditNote.amount, creditNote.currency)}
                                                            {' · '}سند #{creditNote.journalEntryId}
                                                        </span>
                                                    </div>
                                                    <div className="grid gap-2 text-xs text-muted-foreground sm:grid-cols-2 xl:grid-cols-3">
                                                        <p>
                                                            مانده پیش از اعتبار: {money(creditNote.payableBalanceBefore, creditNote.currency)}
                                                        </p>
                                                        <p>
                                                            مانده پس از اعتبار: {money(creditNote.payableBalanceAfter, creditNote.currency)}
                                                        </p>
                                                        <p>
                                                            بهای موجودی برگشتی: {money(creditNote.inventoryCost, props.policy.currency)}
                                                        </p>
                                                        <p>
                                                            انحراف قیمت خرید: {money(creditNote.purchasePriceVariance, props.policy.currency)}
                                                        </p>
                                                        <p>
                                                            نرخ ثبت‌شده: {creditNote.exchangeRate}
                                                        </p>
                                                        <p>
                                                            ارزش مبنا: {money(creditNote.baseAmount, props.policy.currency)}
                                                        </p>
                                                    </div>
                                                    <p className="text-xs text-muted-foreground">
                                                        دلیل: {creditNote.reason}
                                                    </p>
                                                    {creditNote.reversedAt !== null ? (
                                                        <p className="text-xs text-amber-700 dark:text-amber-300">
                                                            برگشت‌شده در {formatPersianDateTime(creditNote.reversedAt, props.policy.timezone)}
                                                            {creditNote.reversalJournalEntryId !== null && ' · سند معکوس #' + creditNote.reversalJournalEntryId}
                                                            {creditNote.reversalReason !== null && ' · ' + creditNote.reversalReason}
                                                        </p>
                                                    ) : props.canManage ? (
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <input
                                                                maxLength={500}
                                                                minLength={5}
                                                                className="h-9 min-w-48 flex-1 rounded-md border bg-background px-3 text-xs"
                                                                value={supplierCreditNoteReversalReasons[creditNote.id] ?? ''}
                                                                onChange={(event) => setSupplierCreditNoteReversalReasons((current) => ({ ...current, [creditNote.id]: event.target.value }))}
                                                                placeholder="دلیل برگشت اعتبار تأمین‌کننده"
                                                            />
                                                            <Button
                                                                type="button"
                                                                variant="outline"
                                                                size="sm"
                                                                disabled={busy !== null}
                                                                onClick={() => reverseSupplierCreditNote(item, creditNote)}
                                                            >
                                                                {busy === item.id ? 'در حال ثبت…' : 'برگشت اعتبار'}
                                                            </Button>
                                                        </div>
                                                    ) : null}
                                                </div>
                                            ))}
                                        </section>
                                    )}

                                    {item.payments.length > 0 && (
                                        <section className="space-y-2">
                                            <h3 className="text-sm font-semibold">
                                                سوابق پرداخت
                                            </h3>
                                            {item.payments.map((payment) => (
                                                <div
                                                    key={payment.id}
                                                    className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3 text-sm"
                                                >
                                                    <span>
                                                        {formatPersianDateTime(
                                                            payment.paidAt,
                                                            props.policy
                                                                .timezone,
                                                        )}
                                                        {payment.note
                                                            ? ' · ' +
                                                              payment.note
                                                            : ''}
                                                        {payment.reversedAt
                                                            ? ' · تاریخ برگشت: ' +
                                                              formatPersianDateTime(
                                                                  payment.reversedAt,
                                                                  props.policy
                                                                      .timezone,
                                                              )
                                                            : ''}
                                                    </span>
                                                    <span className="flex flex-wrap items-center gap-2 font-medium tabular-nums">
                                                        <Badge
                                                            variant={
                                                                payment.reversedAt
                                                                    ? 'destructive'
                                                                    : 'outline'
                                                            }
                                                        >
                                                            {payment.reversedAt
                                                                ? 'پرداخت برگشت‌خورده'
                                                                : 'پرداخت ثبت‌شده'}
                                                        </Badge>
                                                        {money(
                                                            payment.amount,
                                                            payment.currency,
                                                        )}{' '}
                                                        · سند #
                                                        {payment.journalEntryId}
                                                        {payment.reversalJournalEntryId
                                                            ? ' · سند برگشت #' +
                                                              payment.reversalJournalEntryId
                                                            : ''}
                                                    </span>
                                                    {props.canManage && item.sourceType !== 'payroll' && payment.reversedAt === null && !payment.chequeLinked && (
                                                        <div className="flex w-full flex-wrap items-center gap-2">
                                                            <input
                                                                type="text"
                                                                maxLength={500}
                                                                value={reversalReasons[payment.id] ?? ''}
                                                                onChange={(event) => setReversalReasons((current) => ({
                                                                    ...current,
                                                                    [payment.id]: event.target.value,
                                                                }))}
                                                                placeholder="دلیل برگشت پرداخت"
                                                                aria-label={'دلیل برگشت پرداخت ' + payment.id}
                                                                className="min-w-0 flex-1 rounded-md border bg-background px-3 py-2 text-sm"
                                                            />
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                disabled={busy !== null}
                                                                onClick={() => reversePayment(item, payment)}
                                                            >
                                                                برگشت پرداخت
                                                            </Button>
                                                        </div>
                                                    )}
                                                    {props.canManage && payment.reversedAt === null && payment.chequeLinked && (
                                                        <p className="text-xs text-muted-foreground">
                                                            این پرداخت به چک متصل است؛ برگشت آن فقط از بخش مدیریت و برگشت تسویه چک انجام می‌شود.
                                                        </p>
                                                    )}
                                                </div>
                                            ))}
                                        </section>
                                    )}

                                    {props.canManage &&
                                        ['open', 'partially_paid'].includes(
                                            item.status,
                                        ) && (
                                            <form
                                                className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 xl:grid-cols-4"
                                                onSubmit={(event) => {
                                                    event.preventDefault();
                                                    void pay(item).catch(() => {
                                                        setNotice(
                                                            'پرداخت انجام نشد؛ وضعیت اتصال و اطلاعات پرداخت را بررسی کنید.',
                                                        );
                                                        setBusy(null);
                                                    });
                                                }}
                                            >
                                                <label className="grid gap-1 text-sm">
                                                    <span>
                                                        مبلغ پرداخت (
                                                        {item.currency})
                                                    </span>
                                                    <MoneyInput
                                                        required
                                                        value={
                                                            amounts[item.id] ??
                                                            item.remaining
                                                        }
                                                        onValueChange={(
                                                            value,
                                                        ) =>
                                                            setAmounts(
                                                                (current) => ({
                                                                    ...current,
                                                                    [item.id]:
                                                                        value,
                                                                }),
                                                            )
                                                        }
                                                        currency={item.currency}
                                                        min="0.0001"
                                                        max={item.remaining}
                                                    />
                                                </label>
                                                <label className="grid gap-1 text-sm">
                                                    <span>حساب پرداخت</span>
                                                    <select
                                                        required
                                                        value={
                                                            accounts[item.id] ??
                                                            ''
                                                        }
                                                        onChange={(event) =>
                                                            setAccounts(
                                                                (current) => ({
                                                                    ...current,
                                                                    [item.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        className="h-10 rounded-md border bg-background px-3"
                                                    >
                                                        <option value="">
                                                            انتخاب حساب
                                                        </option>
                                                        {selectableAccounts.map(
                                                            (account) => (
                                                                <option
                                                                    key={
                                                                        account.id
                                                                    }
                                                                    value={
                                                                        account.id
                                                                    }
                                                                >
                                                                    {
                                                                        account.name
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {
                                                                        account.currency
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </label>
                                                <label className="grid gap-1 text-sm">
                                                    <span>
                                                        نرخ تبدیل پرداخت به ارز
                                                        مبنا{' '}
                                                        {item.currency ===
                                                        props.policy.currency
                                                            ? '(ارز مبنا)'
                                                            : '(الزامی برای ارز خارجی)'}
                                                    </span>
                                                    <input
                                                        required={
                                                            item.currency !==
                                                            props.policy
                                                                .currency
                                                        }
                                                        inputMode="decimal"
                                                        value={
                                                            paymentRates[
                                                                item.id
                                                            ] ?? ''
                                                        }
                                                        onChange={(event) =>
                                                            setPaymentRates(
                                                                (current) => ({
                                                                    ...current,
                                                                    [item.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        placeholder="در صورت نیاز"
                                                        className="h-10 rounded-md border bg-background px-3"
                                                    />
                                                </label>
                                                <label className="grid gap-1 text-sm">
                                                    <span>یادداشت</span>
                                                    <input
                                                        maxLength={255}
                                                        value={
                                                            notes[item.id] ?? ''
                                                        }
                                                        onChange={(event) =>
                                                            setNotes(
                                                                (current) => ({
                                                                    ...current,
                                                                    [item.id]:
                                                                        event
                                                                            .target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        placeholder="اختیاری"
                                                        className="h-10 rounded-md border bg-background px-3"
                                                    />
                                                </label>
                                                <Button
                                                    type="submit"
                                                    disabled={
                                                        busy !== null ||
                                                        selectableAccounts.length ===
                                                            0
                                                    }
                                                    className="sm:col-span-2 xl:col-span-4"
                                                >
                                                    <CreditCard className="size-4" />{' '}
                                                    ثبت پرداخت و تسعیر احتمالی
                                                </Button>
                                            </form>
                                        )}
                                </CardContent>
                            </Card>
                        );
                    })
                )}
            </div>
        </>
    );
}
