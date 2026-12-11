import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, CreditCard, RefreshCw } from 'lucide-react';
import { useRef, useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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

type Account = {
    id: number;
    name: string;
    currency: string;
    branch_id: number | null;
};
type SupplierCreditAllocation = {
    creditNoteId: number;
    purchaseReturnId: number;
    amount: string;
    baseAmount: string;
    currency: string;
    journalEntryId: number | null;
    creditedAt: string;
};
type Payment = {
    id: number;
    amount: string;
    currency: string;
    paidAt: string;
    note: string | null;
    journalEntryId: number;
    reversedAt: string | null;
    reversalJournalEntryId: number | null;
};
type SupplierSettlement = {
    id: number;
    supplier: string;
    branchId: number | null;
    financialAccount: string;
    journalEntryId: number | null;
    currency: string;
    exchangeRate: string;
    total: string;
    baseTotal: string;
    note: string | null;
    paidAt: string;
    allocations: {
        payableId: number;
        documentNumber: string;
        amount: string;
        currency: string;
    }[];
};
type SupplierReturnCredit = {
    id: number;
    purchaseReturnId: number;
    purchaseOrderId: number;
    purchaseOrderNumber: string;
    supplier: string;
    branchId: number | null;
    currency: string;
    total: string;
    allocatedTotal: string;
    cashRefundAmount: string;
    cashRefundBaseAmount: string;
    baseTotal: string;
    financialAccount: string | null;
    journalEntryId: number | null;
    creditedAt: string;
    allocations: {
        payableId: number;
        documentNumber: string;
        amount: string;
        baseAmount: string;
    }[];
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
    credited: string;
    remaining: string;
    status: string;
    journalEntryId: number | null;
    supplierPartyId: number | null;
    branchId: number | null;
    payments: Payment[];
    creditAllocations: SupplierCreditAllocation[];
};
type PaymentAttemptMap = Record<number, Record<string, string>>;
type SettlementAttemptMap = Record<
    string,
    {
        payloadSignature: string;
        signatureHash: string | null;
        idempotencyKey: string;
    }
>;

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
    settlements?: SupplierSettlement[];
    supplierReturnCredits: SupplierReturnCredit[];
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
    settled: 'تسویه‌شده با اعتبار برگشت',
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
    const settlementAttempts = useRef<SettlementAttemptMap>({});
    const [batchSelection, setBatchSelection] = useState<number[]>([]);
    const [batchAmounts, setBatchAmounts] = useState<Record<number, string>>(
        {},
    );
    const [batchAccount, setBatchAccount] = useState('');
    const [batchRate, setBatchRate] = useState('');
    const [batchNote, setBatchNote] = useState('');
    const [batchBusy, setBatchBusy] = useState(false);
    const [notice, setNotice] = useState(props.flash?.success ?? '');
    const errors = Object.values(props.errors ?? {}).filter(Boolean);
    const selectedBatch = props.payables.filter((item) =>
        batchSelection.includes(item.id),
    );
    const firstBatchPayable = selectedBatch[0];
    const batchGroupCompatible =
        selectedBatch.length >= 2 &&
        selectedBatch.length === batchSelection.length &&
        selectedBatch.every(
            (item) =>
                item.sourceType === 'supplier' &&
                item.supplierPartyId !== null &&
                item.supplierPartyId === firstBatchPayable?.supplierPartyId &&
                item.branchId === firstBatchPayable?.branchId &&
                item.currency === firstBatchPayable?.currency &&
                ['open', 'partially_paid'].includes(item.status) &&
                item.journalEntryId !== null,
        );
    const batchAccounts = firstBatchPayable
        ? props.accounts.filter(
              (account) =>
                  (account.currency === firstBatchPayable.currency ||
                      account.currency === props.policy.currency) &&
                  (account.branch_id === null ||
                      account.branch_id === firstBatchPayable.branchId),
          )
        : [];
    const batchAmountsValid =
        batchGroupCompatible &&
        selectedBatch.every((item) => {
            const amount = Number(batchAmounts[item.id] ?? item.remaining);
            return (
                Number.isFinite(amount) &&
                amount > 0 &&
                amount <= Number(item.remaining)
            );
        });
    const batchRateRequired =
        firstBatchPayable !== undefined &&
        firstBatchPayable.currency !== props.policy.currency;
    const batchCanSubmit =
        batchAmountsValid &&
        Boolean(batchAccount) &&
        (!batchRateRequired || Number(batchRate) > 0);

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

    async function settleSelectedPayables() {
        if (
            !batchCanSubmit ||
            !firstBatchPayable ||
            batchBusy ||
            busy !== null
        ) {
            setNotice(
                'برای تسویه گروهی، حداقل دو سند مجاز از یک تأمین‌کننده، شعبه و ارز انتخاب کنید.',
            );
            return;
        }

        setBatchBusy(true);

        const allocations = selectedBatch
            .map((item) => ({
                payable_id: item.id,
                amount: batchAmounts[item.id] ?? item.remaining,
            }))
            .sort((left, right) => left.payable_id - right.payable_id);
        const accountId = Number(batchAccount);
        const payloadSignature = JSON.stringify({
            supplierPartyId: firstBatchPayable.supplierPartyId,
            branchId: firstBatchPayable.branchId,
            currency: firstBatchPayable.currency,
            allocations,
            financialAccountId: accountId,
            exchangeRate: batchRate,
            note: batchNote,
        });
        const signatureHash = await paymentPayloadFingerprint(payloadSignature);
        const sessionKey =
            'lenya:financial-supplier-settlement:' +
            props.workspace.id +
            ':' +
            firstBatchPayable.supplierPartyId +
            ':' +
            firstBatchPayable.currency +
            ':' +
            (firstBatchPayable.branchId ?? 'workspace');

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

        const memoryAttempt = settlementAttempts.current[sessionKey];
        const idempotencyKey =
            (signatureHash !== null &&
            storedAttempt?.signatureHash === signatureHash
                ? storedAttempt.idempotencyKey
                : null) ??
            (memoryAttempt?.payloadSignature === payloadSignature
                ? memoryAttempt.idempotencyKey
                : requestKey());

        settlementAttempts.current[sessionKey] = {
            payloadSignature,
            signatureHash,
            idempotencyKey,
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
                '/financial-payables/settlements',
            {
                allocations,
                financial_account_id: accountId,
                exchange_rate: batchRate,
                note: batchNote,
                idempotency_key: idempotencyKey,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    delete settlementAttempts.current[sessionKey];
                    if (typeof window !== 'undefined') {
                        try {
                            window.sessionStorage.removeItem(sessionKey);
                        } catch {
                            // The server accepted the settlement; cleanup is best-effort.
                        }
                    }
                    setBatchSelection([]);
                    setBatchAmounts({});
                    setBatchAccount('');
                    setBatchRate('');
                    setBatchNote('');
                    setNotice(
                        'تسویه ' +
                            selectedBatch.length +
                            ' سند تأمین‌کننده با یک سند دفترکل ثبت شد.',
                    );
                },
                onError: () =>
                    setNotice(
                        'تسویه گروهی ثبت نشد؛ مانده اسناد، یکسان‌بودن ارز و شعبه و حساب پرداخت را بررسی کنید.',
                    ),
                onFinish: () => setBatchBusy(false),
            },
        );
    }

    return (
        <>
            <Head title={'حساب‌های پرداختنی | ' + props.workspace.name} />
            <main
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
                        className="!bg-[#173c30] !text-[#f4fbf5] hover:!bg-[#24513f] hover:!text-[#f4fbf5]"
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
                    <>
                        {props.canManage && batchSelection.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        تسویه گروهی اسناد تأمین‌کننده
                                    </CardTitle>
                                    <CardDescription>
                                        هر تسویه فقط برای اسناد یک تأمین‌کننده،
                                        یک ارز و یک شعبه انجام می‌شود. تمام
                                        تخصیص‌ها یک سند دفترکل مشترک خواهند داشت.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    {!batchGroupCompatible ? (
                                        <p
                                            className="text-sm text-destructive"
                                            role="alert"
                                        >
                                            برای تسویه گروهی حداقل دو سند ثبت‌شده
                                            و پرداخت‌پذیر از یک تأمین‌کننده، ارز و
                                            شعبه انتخاب کنید. انتخاب‌های ناسازگار
                                            را بردارید.
                                        </p>
                                    ) : (
                                        <>
                                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                                {selectedBatch.map((item) => (
                                                    <label
                                                        key={item.id}
                                                        className="grid gap-1 rounded-lg border p-3 text-sm"
                                                    >
                                                        <span className="font-medium">
                                                            {item.number} ·
                                                            مانده{' '}
                                                            {money(
                                                                item.remaining,
                                                                item.currency,
                                                            )}
                                                        </span>
                                                        <span className="text-xs text-muted-foreground">
                                                            مبلغ تخصیص
                                                        </span>
                                                        <input
                                                            required
                                                            type="number"
                                                            min="0.0001"
                                                            max={item.remaining}
                                                            step="0.0001"
                                                            value={
                                                                batchAmounts[
                                                                    item.id
                                                                ] ??
                                                                item.remaining
                                                            }
                                                            onChange={(event) =>
                                                                setBatchAmounts(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [item.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                            className="h-10 rounded-md border bg-background px-3 tabular-nums"
                                                        />
                                                    </label>
                                                ))}
                                            </div>
                                            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                                <label className="grid gap-1 text-sm">
                                                    <span>حساب پرداخت</span>
                                                    <select
                                                        required
                                                        value={batchAccount}
                                                        onChange={(event) =>
                                                            setBatchAccount(
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        className="h-10 rounded-md border bg-background px-3"
                                                    >
                                                        <option value="">
                                                            انتخاب حساب بانکی یا
                                                            صندوق
                                                        </option>
                                                        {batchAccounts.map(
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
                                                        نرخ تبدیل به{' '}
                                                        {props.policy.currency}
                                                        {batchRateRequired
                                                            ? ' · الزامی'
                                                            : ' · ارز مبنا'}
                                                    </span>
                                                    <input
                                                        type="number"
                                                        min="0.0001"
                                                        step="0.0001"
                                                        required={
                                                            batchRateRequired
                                                        }
                                                        disabled={
                                                            !batchRateRequired
                                                        }
                                                        value={
                                                            batchRateRequired
                                                                ? batchRate
                                                                : '1'
                                                        }
                                                        onChange={(event) =>
                                                            setBatchRate(
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        placeholder="مثلاً 1.0000"
                                                        className="h-10 rounded-md border bg-background px-3 tabular-nums disabled:opacity-70"
                                                    />
                                                </label>
                                                <label className="grid gap-1 text-sm">
                                                    <span>
                                                        شرح تسویه (اختیاری)
                                                    </span>
                                                    <input
                                                        maxLength={255}
                                                        value={batchNote}
                                                        onChange={(event) =>
                                                            setBatchNote(
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        className="h-10 rounded-md border bg-background px-3"
                                                    />
                                                </label>
                                            </div>
                                            {batchAccounts.length === 0 && (
                                                <p
                                                    className="text-sm text-destructive"
                                                    role="status"
                                                >
                                                    حساب فعالی با ارز و محدوده
                                                    شعبه مناسب در دسترس نیست.
                                                </p>
                                            )}
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Button
                                                    type="button"
                                                    disabled={
                                                        !batchCanSubmit ||
                                                        batchBusy ||
                                                        busy !== null
                                                    }
                                                    onClick={() =>
                                                        void settleSelectedPayables()
                                                    }
                                                >
                                                    <CreditCard className="size-4" />
                                                    {batchBusy
                                                        ? 'در حال ثبت تسویه…'
                                                        : 'ثبت تسویه گروهی'}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    disabled={batchBusy}
                                                    onClick={() => {
                                                        setBatchSelection([]);
                                                        setBatchAmounts({});
                                                    }}
                                                >
                                                    پاک‌کردن انتخاب‌ها
                                                </Button>
                                            </div>
                                        </>
                                    )}
                                </CardContent>
                            </Card>
                        )}
                        {props.supplierReturnCredits.length > 0 && (
                            <section
                                className="space-y-3"
                                aria-labelledby="supplier-return-credit-history-title"
                            >
                                <div className="flex flex-wrap items-end justify-between gap-2">
                                    <div>
                                        <h2
                                            id="supplier-return-credit-history-title"
                                            className="text-base font-semibold"
                                        >
                                            تاریخچه برگشت خرید و اعتبار
                                            تأمین‌کننده
                                        </h2>
                                        <p className="text-sm text-muted-foreground">
                                            صد برگشت اخیر؛ شامل اعتبار بدهی،
                                            بازپرداخت نقدی و سند حسابداری
                                        </p>
                                    </div>
                                    <Badge variant="outline">
                                        {props.supplierReturnCredits.length}{' '}
                                        برگشت
                                    </Badge>
                                </div>
                                <div className="grid gap-3 xl:grid-cols-2">
                                    {props.supplierReturnCredits.map(
                                        (credit) => (
                                            <article
                                                key={credit.id}
                                                className="space-y-3 rounded-xl border p-4"
                                            >
                                                <div className="flex flex-wrap items-start justify-between gap-3">
                                                    <div>
                                                        <h3 className="font-semibold">
                                                            برگشت خرید #
                                                            {
                                                                credit.purchaseReturnId
                                                            }
                                                        </h3>
                                                        <p className="text-sm text-muted-foreground">
                                                            {credit.supplier} ·
                                                            سفارش{' '}
                                                            {
                                                                credit.purchaseOrderNumber
                                                            }
                                                        </p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {formatPersianDateTime(
                                                                credit.creditedAt,
                                                                props.policy
                                                                    .timezone,
                                                            )}
                                                        </p>
                                                    </div>
                                                    <Badge variant="secondary">
                                                        اعتبار ثبت‌شده
                                                    </Badge>
                                                </div>
                                                <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                                                    <div>
                                                        <dt className="text-muted-foreground">
                                                            ارزش برگشت
                                                        </dt>
                                                        <dd className="font-medium tabular-nums">
                                                            {money(
                                                                credit.total,
                                                                credit.currency,
                                                            )}
                                                        </dd>
                                                    </div>
                                                    <div>
                                                        <dt className="text-muted-foreground">
                                                            اعتبار تخصیص‌یافته
                                                        </dt>
                                                        <dd className="font-medium tabular-nums">
                                                            {money(
                                                                credit.allocatedTotal,
                                                                credit.currency,
                                                            )}
                                                        </dd>
                                                    </div>
                                                    <div>
                                                        <dt className="text-muted-foreground">
                                                            بازپرداخت نقدی
                                                        </dt>
                                                        <dd className="font-medium tabular-nums">
                                                            {money(
                                                                credit.cashRefundAmount,
                                                                credit.currency,
                                                            )}
                                                        </dd>
                                                    </div>
                                                    <div>
                                                        <dt className="text-muted-foreground">
                                                            معادل ارز مبنا
                                                        </dt>
                                                        <dd className="font-medium tabular-nums">
                                                            {money(
                                                                credit.baseTotal,
                                                                props.policy
                                                                    .currency,
                                                            )}
                                                        </dd>
                                                    </div>
                                                </dl>
                                                {Number(
                                                    credit.cashRefundAmount,
                                                ) > 0 && (
                                                    <p className="text-xs text-muted-foreground">
                                                        حساب بازپرداخت:{' '}
                                                        {credit.financialAccount ??
                                                            '—'}
                                                        {' · '}سهم نقدی در ارز
                                                        مبنا:{' '}
                                                        {money(
                                                            credit.cashRefundBaseAmount,
                                                            props.policy
                                                                .currency,
                                                        )}
                                                    </p>
                                                )}
                                                {credit.allocations.length >
                                                    0 && (
                                                    <div className="space-y-2 border-t pt-3">
                                                        <h4 className="text-sm font-medium">
                                                            تخصیص به فاکتورهای
                                                            پرداختنی
                                                        </h4>
                                                        <ul className="space-y-2">
                                                            {credit.allocations.map(
                                                                (
                                                                    allocation,
                                                                ) => (
                                                                    <li
                                                                        key={
                                                                            allocation.payableId
                                                                        }
                                                                        className="flex flex-wrap items-center justify-between gap-2 text-sm"
                                                                    >
                                                                        <span>
                                                                            {
                                                                                allocation.documentNumber
                                                                            }
                                                                        </span>
                                                                        <span className="font-medium tabular-nums">
                                                                            {money(
                                                                                allocation.amount,
                                                                                credit.currency,
                                                                            )}
                                                                        </span>
                                                                    </li>
                                                                ),
                                                            )}
                                                        </ul>
                                                    </div>
                                                )}
                                                <p className="border-t pt-2 text-xs text-muted-foreground">
                                                    سند دفترکل #
                                                    {credit.journalEntryId ??
                                                        '—'}
                                                </p>
                                            </article>
                                        ),
                                    )}
                                </div>
                            </section>
                        )}
                        {(props.settlements ?? []).length > 0 && (
                            <section
                                className="space-y-3"
                                aria-labelledby="supplier-settlements-title"
                            >
                                <div className="flex flex-wrap items-end justify-between gap-2">
                                    <div>
                                        <h2
                                            id="supplier-settlements-title"
                                            className="text-base font-semibold"
                                        >
                                            تاریخچه تسویه گروهی تأمین‌کنندگان
                                        </h2>
                                        <p className="text-sm text-muted-foreground">
                                            حداکثر ۱۰۰ تسویه اخیر و تخصیص هر
                                            پرداخت به اسناد مربوط
                                        </p>
                                    </div>
                                    <Badge variant="outline">
                                        {(props.settlements ?? []).length} تسویه
                                    </Badge>
                                </div>
                                <div className="grid gap-3 xl:grid-cols-2">
                                    {(props.settlements ?? []).map(
                                        (settlement) => (
                                            <article
                                                key={settlement.id}
                                                className="space-y-3 rounded-xl border p-4"
                                            >
                                                <div className="flex flex-wrap items-start justify-between gap-3">
                                                    <div>
                                                        <h3 className="font-semibold">
                                                            تسویه گروهی #
                                                            {settlement.id}
                                                        </h3>
                                                        <p className="text-sm text-muted-foreground">
                                                            {
                                                                settlement.supplier
                                                            }{' '}
                                                            ·{' '}
                                                            {
                                                                settlement.financialAccount
                                                            }
                                                        </p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {formatPersianDateTime(
                                                                settlement.paidAt,
                                                                props.policy
                                                                    .timezone,
                                                            )}
                                                        </p>
                                                    </div>
                                                    <Badge variant="secondary">
                                                        {
                                                            settlement
                                                                .allocations
                                                                .length
                                                        }{' '}
                                                        سند
                                                    </Badge>
                                                </div>
                                                <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                                                    <div>
                                                        <dt className="text-muted-foreground">
                                                            مبلغ تسویه
                                                        </dt>
                                                        <dd className="font-medium tabular-nums">
                                                            {money(
                                                                settlement.total,
                                                                settlement.currency,
                                                            )}
                                                        </dd>
                                                    </div>
                                                    <div>
                                                        <dt className="text-muted-foreground">
                                                            معادل ارز مبنا
                                                        </dt>
                                                        <dd className="font-medium tabular-nums">
                                                            {money(
                                                                settlement.baseTotal,
                                                                props.policy
                                                                    .currency,
                                                            )}
                                                        </dd>
                                                    </div>
                                                    <div>
                                                        <dt className="text-muted-foreground">
                                                            نرخ تبدیل
                                                        </dt>
                                                        <dd className="font-medium tabular-nums">
                                                            {
                                                                settlement.exchangeRate
                                                            }
                                                        </dd>
                                                    </div>
                                                    <div>
                                                        <dt className="text-muted-foreground">
                                                            سند دفترکل
                                                        </dt>
                                                        <dd className="font-medium tabular-nums">
                                                            {settlement.journalEntryId ===
                                                            null
                                                                ? '—'
                                                                : '#' +
                                                                  settlement.journalEntryId}
                                                        </dd>
                                                    </div>
                                                </dl>
                                                <div className="space-y-2 border-t pt-3">
                                                    <h4 className="text-sm font-medium">
                                                        تخصیص به فاکتورها
                                                    </h4>
                                                    <ul className="space-y-2">
                                                        {settlement.allocations.map(
                                                            (allocation) => (
                                                                <li
                                                                    key={
                                                                        allocation.payableId
                                                                    }
                                                                    className="flex flex-wrap items-center justify-between gap-2 text-sm"
                                                                >
                                                                    <span>
                                                                        {
                                                                            allocation.documentNumber
                                                                        }
                                                                    </span>
                                                                    <span className="font-medium tabular-nums">
                                                                        {money(
                                                                            allocation.amount,
                                                                            allocation.currency,
                                                                        )}
                                                                    </span>
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                </div>
                                                {settlement.note && (
                                                    <p className="text-xs text-muted-foreground">
                                                        توضیحات:{' '}
                                                        {settlement.note}
                                                    </p>
                                                )}
                                            </article>
                                        ),
                                    )}
                                </div>
                            </section>
                        )}
                        {props.payables.map((item) => {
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
                                                        {statusLabel[
                                                            item.status
                                                        ] ?? item.status}
                                                    </Badge>
                                                </CardTitle>
                                                <CardDescription className="mt-1">
                                                    {item.sourceType ===
                                                    'payroll'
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
                                                          (item.receiptId ??
                                                              '—')}
                                                </CardDescription>
                                            </div>
                                            {props.canManage &&
                                                item.sourceType ===
                                                    'supplier' &&
                                                item.supplierPartyId !== null &&
                                                item.journalEntryId !== null &&
                                                [
                                                    'open',
                                                    'partially_paid',
                                                ].includes(item.status) && (
                                                    <label className="inline-flex items-center gap-2 text-xs text-muted-foreground">
                                                        <input
                                                            type="checkbox"
                                                            checked={batchSelection.includes(
                                                                item.id,
                                                            )}
                                                            disabled={batchBusy}
                                                            onChange={(event) =>
                                                                setBatchSelection(
                                                                    (current) =>
                                                                        event
                                                                            .target
                                                                            .checked
                                                                            ? [
                                                                                  ...current,
                                                                                  item.id,
                                                                              ]
                                                                            : current.filter(
                                                                                  (
                                                                                      id,
                                                                                  ) =>
                                                                                      id !==
                                                                                      item.id,
                                                                              ),
                                                                )
                                                            }
                                                        />
                                                        انتخاب برای تسویه گروهی
                                                    </label>
                                                )}
                                            {item.journalEntryId && (
                                                <span className="text-xs text-muted-foreground">
                                                    سند دفترکل #
                                                    {item.journalEntryId}
                                                </span>
                                            )}
                                        </div>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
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
                                                    اعتبار برگشت
                                                </p>
                                                <p className="mt-1 font-semibold tabular-nums">
                                                    {money(
                                                        item.credited,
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
                                                            {
                                                                props.policy
                                                                    .currency
                                                            }{' '}
                                                            {item.currency ===
                                                            props.policy
                                                                .currency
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
                                                                rates[
                                                                    item.id
                                                                ] ??
                                                                (item.currency ===
                                                                props.policy
                                                                    .currency
                                                                    ? '1'
                                                                    : '')
                                                            }
                                                            onChange={(event) =>
                                                                setRates(
                                                                    (
                                                                        current,
                                                                    ) => ({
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

                                        {item.payments.length > 0 && (
                                            <section className="space-y-2">
                                                <h3 className="text-sm font-semibold">
                                                    سوابق پرداخت
                                                </h3>
                                                {item.payments.map(
                                                    (payment) => (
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
                                                                          props
                                                                              .policy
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
                                                                {
                                                                    payment.journalEntryId
                                                                }
                                                                {payment.reversalJournalEntryId
                                                                    ? ' · سند برگشت #' +
                                                                      payment.reversalJournalEntryId
                                                                    : ''}
                                                            </span>
                                                        </div>
                                                    ),
                                                )}
                                            </section>
                                        )}

                                        {item.creditAllocations.length > 0 && (
                                            <section className="space-y-2 rounded-xl border p-4">
                                                <h3 className="text-sm font-semibold">
                                                    سوابق اعتبار برگشت
                                                    تأمین‌کننده
                                                </h3>
                                                {item.creditAllocations.map(
                                                    (credit) => (
                                                        <div
                                                            key={
                                                                credit.creditNoteId
                                                            }
                                                            className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-muted/40 p-3 text-sm"
                                                        >
                                                            <span className="text-muted-foreground">
                                                                {formatPersianDateTime(
                                                                    credit.creditedAt,
                                                                    props.policy
                                                                        .timezone,
                                                                )}
                                                                {' · '}برگشت
                                                                خرید #
                                                                {
                                                                    credit.purchaseReturnId
                                                                }
                                                                {' · '}اعتبار #
                                                                {
                                                                    credit.creditNoteId
                                                                }
                                                            </span>
                                                            <span className="font-medium tabular-nums">
                                                                {money(
                                                                    credit.amount,
                                                                    credit.currency,
                                                                )}
                                                                {' · '}سند
                                                                دفترکل #
                                                                {credit.journalEntryId ??
                                                                    '—'}
                                                            </span>
                                                        </div>
                                                    ),
                                                )}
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
                                                        void pay(item).catch(
                                                            () => {
                                                                setNotice(
                                                                    'پرداخت انجام نشد؛ وضعیت اتصال و اطلاعات پرداخت را بررسی کنید.',
                                                                );
                                                                setBusy(null);
                                                            },
                                                        );
                                                    }}
                                                >
                                                    <label className="grid gap-1 text-sm">
                                                        <span>
                                                            مبلغ پرداخت (
                                                            {item.currency})
                                                        </span>
                                                        <input
                                                            required
                                                            type="number"
                                                            min="0.0001"
                                                            max={item.remaining}
                                                            step="0.0001"
                                                            value={
                                                                amounts[
                                                                    item.id
                                                                ] ??
                                                                item.remaining
                                                            }
                                                            onChange={(event) =>
                                                                setAmounts(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [item.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                            className="h-10 rounded-md border bg-background px-3"
                                                        />
                                                    </label>
                                                    <label className="grid gap-1 text-sm">
                                                        <span>حساب پرداخت</span>
                                                        <select
                                                            required
                                                            value={
                                                                accounts[
                                                                    item.id
                                                                ] ?? ''
                                                            }
                                                            onChange={(event) =>
                                                                setAccounts(
                                                                    (
                                                                        current,
                                                                    ) => ({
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
                                                            نرخ تبدیل پرداخت به
                                                            ارز مبنا{' '}
                                                            {item.currency ===
                                                            props.policy
                                                                .currency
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
                                                                    (
                                                                        current,
                                                                    ) => ({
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
                                                                notes[
                                                                    item.id
                                                                ] ?? ''
                                                            }
                                                            onChange={(event) =>
                                                                setNotes(
                                                                    (
                                                                        current,
                                                                    ) => ({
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
                                                            batchBusy ||
                                                            batchSelection.length >
                                                                0 ||
                                                            selectableAccounts.length ===
                                                                0
                                                        }
                                                        className="sm:col-span-2 xl:col-span-4"
                                                    >
                                                        <CreditCard className="size-4" />{' '}
                                                        ثبت پرداخت و تسعیر
                                                        احتمالی
                                                    </Button>
                                                </form>
                                            )}
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </>
                )}
            </main>
        </>
    );
}
